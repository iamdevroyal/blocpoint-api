<?php

namespace App\Modules\VirtualCard\Services;

use App\Modules\VirtualCard\Contracts\VirtualCardProviderInterface;
use App\Modules\VirtualCard\Events\CardCreated;
use App\Modules\VirtualCard\Events\CardDeleted;
use App\Modules\VirtualCard\Events\CardFrozen;
use App\Modules\VirtualCard\Events\CardFundFailed;
use App\Modules\VirtualCard\Events\CardFundRequested;
use App\Modules\VirtualCard\Events\CardUnfrozen;
use App\Modules\VirtualCard\Events\CardUnloadRequested;
use App\Modules\VirtualCard\Models\VirtualCard;
use App\Modules\VirtualCard\Models\VirtualCardholder;
use App\Modules\VirtualCard\Models\VirtualCardTransaction;
use App\Modules\VirtualCard\Repositories\VirtualCardRepositoryInterface;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Manages the full virtual card lifecycle:
 * - Card creation (with initial funding from NGN wallet)
 * - Card funding from NGN wallet (async — settled via webhook)
 * - Card unloading back to NGN wallet (async — settled via webhook)
 * - Freeze / unfreeze
 * - Secure PAN/CVV token generation for frontend Evervault relay
 * - Card deletion (requires zero balance first)
 *
 * All funded amounts are debited from the agent's NGN wallet first.
 * Refunds happen only after webhook confirmation of failure.
 */
class VirtualCardService
{
    public function __construct(
        protected VirtualCardProviderInterface   $provider,
        protected VirtualCardRepositoryInterface $repository,
        protected CardEncryptionService          $encryptionService,
        protected FxRateService                  $fxRateService,
        protected WalletService                  $walletService,
    ) {}

    // ─── Card Creation ────────────────────────────────────────────────────────

    /**
     * Create a virtual USD Mastercard for a verified cardholder.
     *
     * Flow:
     *  1. Encrypt PIN using AES-256
     *  2. Debit agent NGN wallet for creation funding (min $3 or $4)
     *  3. Call provider to create card
     *  4. Persist card record
     *  5. Record creation transaction
     *  6. Emit CardCreated event
     *
     * @param  VirtualCardholder $cardholder
     * @param  string            $agentId
     * @param  string            $walletId        Agent's NGN wallet ID to debit
     * @param  int               $cardLimit       500000 ($5k) or 1000000 ($10k)
     * @param  string            $pin             4-digit PIN (will be encrypted)
     * @param  float             $fundingAmountNgn Amount in NGN to fund the card at creation
     * @return VirtualCard
     * @throws RuntimeException
     */
    public function createCard(
        VirtualCardholder $cardholder,
        string            $agentId,
        string            $walletId,
        int               $cardLimit,
        string            $pin,
        float             $fundingAmountNgn,
    ): VirtualCard {
        // Validate limit
        if (!in_array($cardLimit, [VirtualCard::LIMIT_5K, VirtualCard::LIMIT_10K], true)) {
            throw new RuntimeException('Invalid card limit. Choose 500000 ($5,000) or 1000000 ($10,000).');
        }

        $minFundingCents = config("virtualcard.min_funding.{$cardLimit}", 300);
        $fundingCents    = $this->fxRateService->convertNairaToUsdCents($fundingAmountNgn);

        if ($fundingCents < $minFundingCents) {
            $minNgn    = $this->fxRateService->convertUsdCentsToNaira($minFundingCents);
            $minDollar = round($minFundingCents / 100, 2);
            throw new RuntimeException(
                "Minimum funding for this card is \${$minDollar}. "
                . 'Please fund at least ₦' . number_format($minNgn, 2) . '.'
            );
        }

        // Encrypt PIN
        $encryptedPin = $this->encryptionService->encryptPin($pin);

        // Generate unique reference for this creation transaction
        $reference = 'CARD-CREATE-' . Str::uuid()->toString();

        return DB::connection('core')->transaction(function () use (
            $cardholder, $agentId, $walletId, $cardLimit, $encryptedPin,
            $fundingAmountNgn, $fundingCents, $reference
        ) {
            // Debit NGN wallet for initial card funding
            $this->walletService->debit(
                $walletId,
                $fundingAmountNgn,
                "card_creation_fund:{$reference}"
            );

            // Call provider
            $providerResponse = $this->provider->createCard([
                'cardholder_id'         => $cardholder->provider_cardholder_id,
                'card_type'             => 'virtual',
                'card_brand'            => 'Mastercard',
                'card_currency'         => 'USD',
                'card_limit'            => (string) $cardLimit,
                'funding_amount'        => (string) $fundingCents,
                'transaction_reference' => $reference,
                'pin'                   => $encryptedPin,
                'meta_data'             => ['agent_id' => $agentId],
            ]);

            // Persist card record
            $card = $this->repository->createCard([
                'agent_id'        => $agentId,
                'cardholder_id'   => $cardholder->id,
                'provider'        => config('virtualcard.provider', 'bridgecard'),
                'provider_card_id'=> $providerResponse['card_id'],
                'card_brand'      => 'Mastercard',
                'card_type'       => 'virtual',
                'card_currency'   => 'USD',
                'card_limit'      => $cardLimit,
                'status'          => VirtualCard::STATUS_ACTIVE,
                'is_active'       => true,
                'balance'         => $fundingCents,
                'available_balance' => $fundingCents,
            ]);

            // Record creation funding transaction
            $this->repository->createTransaction([
                'virtual_card_id'             => $card->id,
                'agent_id'                    => $agentId,
                'client_transaction_reference'=> $reference,
                'type'                        => VirtualCardTransaction::TYPE_FUND,
                'amount'                      => $fundingCents,
                'currency'                    => 'USD',
                'status'                      => VirtualCardTransaction::STATUS_SUCCESSFUL,
                'description'                 => 'Initial card funding at creation',
                'transaction_date'            => now(),
            ]);

            event(new CardCreated($card));

            Log::info('VirtualCardService: card created', [
                'agent_id'     => $agentId,
                'card_id'      => $card->id,
                'provider_id'  => $card->provider_card_id,
                'limit'        => $cardLimit,
                'funded_usd_cents' => $fundingCents,
            ]);

            return $card;
        });
    }

    // ─── Card Funding ─────────────────────────────────────────────────────────

    /**
     * Fund a card from the agent's NGN wallet.
     *
     * Flow:
     *  1. Convert NGN to USD cents via FX rate
     *  2. Debit NGN wallet (holds funds until webhook confirms)
     *  3. Call provider fund_card_asynchronously (202 response)
     *  4. Record pending transaction
     *  5. Emit CardFundRequested event
     *
     * On webhook success: CardTransactionService marks TX successful + posts ledger.
     * On webhook failure: CardTransactionService refunds NGN wallet.
     *
     * @param  VirtualCard $card
     * @param  string      $walletId         Agent's NGN wallet ID
     * @param  float       $amountNgn        Amount in NGN to deduct
     * @return VirtualCardTransaction  The pending transaction record
     * @throws RuntimeException
     */
    public function fundCard(VirtualCard $card, string $walletId, float $amountNgn): VirtualCardTransaction
    {
        if (!$card->is_active || $card->is_deleted) {
            throw new RuntimeException('Cannot fund an inactive or deleted card.');
        }

        $usdCents  = $this->fxRateService->convertNairaToUsdCents($amountNgn);
        $reference = 'FUND-' . Str::uuid()->toString();

        return DB::connection('core')->transaction(function () use (
            $card, $walletId, $amountNgn, $usdCents, $reference
        ) {
            // Debit NGN wallet — held until webhook confirms
            $this->walletService->debit($walletId, $amountNgn, "card_fund:{$reference}");

            // Call provider async
            $this->provider->fundCard([
                'card_id'               => $card->provider_card_id,
                'amount'                => (string) $usdCents,
                'transaction_reference' => $reference,
                'currency'              => 'USD',
            ]);

            // Record pending transaction
            $transaction = $this->repository->createTransaction([
                'virtual_card_id'             => $card->id,
                'agent_id'                    => $card->agent_id,
                'client_transaction_reference'=> $reference,
                'type'                        => VirtualCardTransaction::TYPE_FUND,
                'amount'                      => $usdCents,
                'currency'                    => 'USD',
                'status'                      => VirtualCardTransaction::STATUS_PENDING,
                'description'                 => 'Card top-up from NGN wallet',
                'transaction_date'            => now(),
            ]);

            event(new CardFundRequested($card, $usdCents, $reference));

            return $transaction;
        });
    }

    // ─── Card Unloading ───────────────────────────────────────────────────────

    /**
     * Unload (withdraw) funds from a card back to the agent's NGN wallet.
     *
     * Async — settlement confirmed via webhook.
     * NGN is credited back to wallet only on webhook success.
     *
     * @param  VirtualCard $card
     * @param  int         $amountCents  Amount in USD cents to unload
     * @return VirtualCardTransaction
     * @throws RuntimeException
     */
    public function unloadCard(VirtualCard $card, int $amountCents): VirtualCardTransaction
    {
        if (!$card->is_active || $card->is_deleted) {
            throw new RuntimeException('Cannot unload from an inactive or deleted card.');
        }

        if ($amountCents > $card->available_balance) {
            throw new RuntimeException('Insufficient card balance to unload this amount.');
        }

        $reference = 'UNLOAD-' . Str::uuid()->toString();

        // Call provider async
        $this->provider->unloadCard([
            'card_id'               => $card->provider_card_id,
            'amount'                => (string) $amountCents,
            'transaction_reference' => $reference,
            'currency'              => 'USD',
        ]);

        // Record pending unload transaction
        $transaction = $this->repository->createTransaction([
            'virtual_card_id'             => $card->id,
            'agent_id'                    => $card->agent_id,
            'client_transaction_reference'=> $reference,
            'type'                        => VirtualCardTransaction::TYPE_UNLOAD,
            'amount'                      => $amountCents,
            'currency'                    => 'USD',
            'status'                      => VirtualCardTransaction::STATUS_PENDING,
            'description'                 => 'Card funds withdrawn to NGN wallet',
            'transaction_date'            => now(),
        ]);

        event(new CardUnloadRequested($card, $amountCents, $reference));

        return $transaction;
    }

    // ─── Freeze / Unfreeze ────────────────────────────────────────────────────

    /**
     * Freeze a card, blocking all transactions on it.
     *
     * @param  VirtualCard $card
     * @return VirtualCard
     * @throws RuntimeException
     */
    public function freezeCard(VirtualCard $card): VirtualCard
    {
        if ($card->status === VirtualCard::STATUS_FROZEN) {
            throw new RuntimeException('Card is already frozen.');
        }

        $this->provider->freezeCard($card->provider_card_id);

        $updated = $this->repository->updateCard($card->id, [
            'status'    => VirtualCard::STATUS_FROZEN,
            'is_active' => false,
        ]);

        event(new CardFrozen($updated));
        return $updated;
    }

    /**
     * Unfreeze a previously frozen card.
     *
     * @param  VirtualCard $card
     * @return VirtualCard
     * @throws RuntimeException
     */
    public function unfreezeCard(VirtualCard $card): VirtualCard
    {
        if ($card->status !== VirtualCard::STATUS_FROZEN) {
            throw new RuntimeException('Card is not frozen.');
        }

        $this->provider->unfreezeCard($card->provider_card_id);

        $updated = $this->repository->updateCard($card->id, [
            'status'    => VirtualCard::STATUS_ACTIVE,
            'is_active' => true,
        ]);

        event(new CardUnfrozen($updated));
        return $updated;
    }

    // ─── Card Deletion ────────────────────────────────────────────────────────

    /**
     * Permanently delete a card.
     * Caller must ensure card balance is zero before calling (via unloadCard).
     *
     * @param  VirtualCard $card
     * @return void
     * @throws RuntimeException If card has remaining balance
     */
    public function deleteCard(VirtualCard $card): void
    {
        if ($card->available_balance > 0) {
            throw new RuntimeException(
                'Card has a remaining balance. Please unload all funds before deleting the card.'
            );
        }

        $this->provider->deleteCard($card->provider_card_id);

        $this->repository->updateCard($card->id, [
            'status'     => VirtualCard::STATUS_DELETED,
            'is_active'  => false,
            'is_deleted' => true,
        ]);

        $card->delete(); // Soft delete

        event(new CardDeleted($card));

        Log::info('VirtualCardService: card terminated', [
            'card_id'      => $card->id,
            'provider_id'  => $card->provider_card_id,
            'agent_id'     => $card->agent_id,
        ]);
    }

    // ─── Card Details & Token ─────────────────────────────────────────────────

    /**
     * Get masked card details and sync balance from provider.
     *
     * @param  VirtualCard $card
     * @return array  Merged local + provider data (no PAN/CVV)
     */
    public function getCardDetails(VirtualCard $card): array
    {
        $providerData = $this->provider->getCardDetails($card->provider_card_id);

        // Sync cached balance from provider
        $this->repository->updateCard($card->id, [
            'balance'           => (int) ($providerData['balance'] ?? $card->balance),
            'available_balance' => (int) ($providerData['available_balance'] ?? $card->available_balance),
            'is_active'         => $providerData['is_active'] ?? $card->is_active,
            'is_deleted'        => $providerData['is_deleted'] ?? $card->is_deleted,
            'last_4'            => $providerData['last_4'] ?? $card->last_4,
        ]);

        return $providerData;
    }

    /**
     * Generate a one-time 5-minute token for the frontend to reveal
     * PAN, CVV, and expiry via the Evervault relay. Backend never sees those fields.
     *
     * @param  VirtualCard $card
     * @return string  One-time token
     */
    public function generateCardToken(VirtualCard $card): string
    {
        $data = $this->provider->generateCardToken($card->provider_card_id);
        return $data['token'];
    }

    // ─── Transactions ─────────────────────────────────────────────────────────

    /**
     * Get paginated local transaction history for a card.
     *
     * @param  VirtualCard $card
     * @param  int         $perPage
     * @return LengthAwarePaginator
     */
    public function getTransactions(VirtualCard $card, int $perPage = 20): LengthAwarePaginator
    {
        return $this->repository->getCardTransactions($card->id, $perPage);
    }

    /**
     * Get FX rate display info.
     *
     * @return array  ['rate' => 74100, 'display' => '₦741.00 per $1']
     */
    public function getFxRateInfo(): array
    {
        return [
            'rate'    => $this->fxRateService->getNgnToUsdRate(),
            'display' => $this->fxRateService->getDisplayRate(),
        ];
    }
}
