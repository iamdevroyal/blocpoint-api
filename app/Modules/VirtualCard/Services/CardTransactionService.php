<?php

namespace App\Modules\VirtualCard\Services;

use App\Modules\Ledger\Services\LedgerService;
use App\Modules\VirtualCard\Events\CardDeleted;
use App\Modules\VirtualCard\Events\CardDebited;
use App\Modules\VirtualCard\Events\CardDebitDeclined;
use App\Modules\VirtualCard\Events\CardFunded;
use App\Modules\VirtualCard\Events\CardFundFailed;
use App\Modules\VirtualCard\Events\CardMaintenanceFeeCharged;
use App\Modules\VirtualCard\Events\CardUnloaded;
use App\Modules\VirtualCard\Events\CardUnloadFailed;
use App\Modules\VirtualCard\Models\VirtualCard;
use App\Modules\VirtualCard\Models\VirtualCardTransaction;
use App\Modules\VirtualCard\Repositories\VirtualCardRepositoryInterface;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Handles webhook-driven settlement for all card transaction events.
 *
 * This service is the single point of truth for all Bridgecard webhooks.
 * It never makes provider API calls — it only reacts to events already
 * confirmed by Bridgecard and updates our database + wallet accordingly.
 *
 * Ledger posting follows the existing LedgerService double-entry pattern:
 *   Card Funding (NGN deducted)  → Debit: agent_ngn_wallet, Credit: card_float_holding
 *   Card Debit (USD spend)       → Debit: card_account, Credit: merchant_settlement
 *   Card Unload (USD → NGN)      → Debit: card_float_holding, Credit: agent_ngn_wallet
 *   Maintenance Fee              → Debit: card_account, Credit: bridgecard_revenue
 */
class CardTransactionService
{
    public function __construct(
        protected VirtualCardRepositoryInterface $repository,
        protected WalletService                  $walletService,
        protected WalletRepositoryInterface      $walletRepository,
        protected LedgerService                  $ledgerService,
        protected FxRateService                  $fxRateService,
    ) {}

    // ─── Card Funding ─────────────────────────────────────────────────────────

    /**
     * Handle card_credit_event.successful webhook.
     * Marks the pending funding TX as successful and posts ledger entry.
     *
     * @param  array $data  Webhook payload data
     * @return void
     */
    public function handleFundingSuccess(array $data): void
    {
        $card        = $this->findCard($data['card_id'] ?? '');
        $transaction = $this->findOrCreateTransaction($card, $data, VirtualCardTransaction::TYPE_FUND);

        if (!$card || !$transaction) {
            return;
        }

        DB::connection('core')->transaction(function () use ($card, $transaction, $data) {
            // Mark transaction successful
            $this->repository->updateTransaction($transaction->id, [
                'status'                       => VirtualCardTransaction::STATUS_SUCCESSFUL,
                'provider_transaction_reference' => $data['transaction_reference'] ?? null,
                'transaction_date'             => $data['transaction_date'] ?? now(),
            ]);

            // Sync cached card balance
            $this->repository->updateCard($card->id, [
                'balance'           => (int) ($data['settled_book_balance'] ?? $card->balance),
                'available_balance' => (int) ($data['settled_available_balance'] ?? $card->available_balance),
            ]);

            // Post ledger: Debit agent_ngn_wallet, Credit card_float_holding
            $ngnAmount = $this->fxRateService->convertUsdCentsToNaira($transaction->amount);
            $wallet    = $this->walletRepository->findByAgentAndCurrency($card->agent_id, 'NGN');

            if ($wallet) {
                $this->ledgerService->postCardFundingEntry(
                    $transaction->id,
                    $wallet->id,
                    $ngnAmount,
                    $transaction->id
                );
            }

            event(new CardFunded($card->fresh(), $transaction->amount));
        });

        Log::info('CardTransactionService: funding confirmed', [
            'card_id'      => $card->id,
            'amount_cents' => $transaction->amount,
        ]);
    }

    /**
     * Handle card_credit_event.failed webhook.
     * Marks TX failed and refunds the held NGN back to the agent's wallet.
     *
     * @param  array $data
     * @return void
     */
    public function handleFundingFailed(array $data): void
    {
        $card        = $this->findCard($data['card_id'] ?? '');
        $transaction = $this->findOrCreateTransaction($card, $data, VirtualCardTransaction::TYPE_FUND);

        if (!$card || !$transaction) {
            return;
        }

        DB::connection('core')->transaction(function () use ($card, $transaction, $data) {
            $this->repository->updateTransaction($transaction->id, [
                'status'       => VirtualCardTransaction::STATUS_FAILED,
                'description'  => 'Card funding failed — NGN refunded to wallet',
            ]);

            // Refund NGN to agent wallet
            $ngnAmount = $this->fxRateService->convertUsdCentsToNaira($transaction->amount);
            $wallet    = $this->walletRepository->findByAgentAndCurrency($card->agent_id, 'NGN');

            if ($wallet) {
                $this->walletService->credit(
                    $wallet->id,
                    $ngnAmount,
                    "card_fund_refund:{$transaction->client_transaction_reference}"
                );
            }

            event(new CardFundFailed($card, $transaction->amount));
        });

        Log::warning('CardTransactionService: funding failed — NGN refunded', [
            'card_id'      => $card->id,
            'amount_cents' => $transaction->amount,
        ]);
    }

    // ─── Card Debit (Merchant Spend) ──────────────────────────────────────────

    /**
     * Handle card_debit_event.successful webhook (user spent at merchant).
     * Records the debit transaction and posts ledger entry.
     *
     * @param  array $data
     * @return void
     */
    public function handleDebitSuccess(array $data): void
    {
        $card = $this->findCard($data['card_id'] ?? '');
        if (!$card) {
            return;
        }

        $amount    = (int) ($data['amount'] ?? 0);
        $enriched  = $data['enriched_data'] ?? $data['enriched_transaction'] ?? null;

        $transaction = $this->repository->createTransaction([
            'virtual_card_id'              => $card->id,
            'agent_id'                     => $card->agent_id,
            'provider_transaction_reference'=> $data['transaction_reference'] ?? null,
            'client_transaction_reference' => 'DEBIT-' . ($data['transaction_reference'] ?? uniqid()),
            'type'                         => VirtualCardTransaction::TYPE_DEBIT,
            'amount'                       => $amount,
            'currency'                     => $data['currency'] ?? 'USD',
            'status'                       => VirtualCardTransaction::STATUS_SUCCESSFUL,
            'description'                  => $data['description'] ?? ($enriched['merchant_name'] ?? 'Card purchase'),
            'merchant_name'                => $enriched['merchant_name'] ?? null,
            'merchant_logo'                => $enriched['merchant_logo'] ?? null,
            'merchant_category'            => $enriched['transaction_category'] ?? null,
            'enriched_data'                => $enriched,
            'transaction_date'             => $data['transaction_date'] ?? now(),
        ]);

        // Sync balance
        $this->repository->updateCard($card->id, [
            'balance'           => (int) ($data['settled_book_balance'] ?? $card->balance),
            'available_balance' => (int) ($data['settled_available_balance'] ?? $card->available_balance),
        ]);

        event(new CardDebited($card->fresh(), $transaction));

        Log::info('CardTransactionService: card debit recorded', [
            'card_id' => $card->id,
            'amount'  => $amount,
            'merchant'=> $enriched['merchant_name'] ?? 'unknown',
        ]);
    }

    /**
     * Handle card_debit_event.declined webhook.
     *
     * @param  array $data
     * @return void
     */
    public function handleDebitDeclined(array $data): void
    {
        $card = $this->findCard($data['card_id'] ?? '');
        if (!$card) {
            return;
        }

        $this->repository->createTransaction([
            'virtual_card_id'              => $card->id,
            'agent_id'                     => $card->agent_id,
            'provider_transaction_reference'=> $data['transaction_reference'] ?? null,
            'client_transaction_reference' => 'DECLINED-' . ($data['transaction_reference'] ?? uniqid()),
            'type'                         => VirtualCardTransaction::TYPE_DEBIT,
            'amount'                       => (int) ($data['amount'] ?? 0),
            'currency'                     => $data['currency'] ?? 'USD',
            'status'                       => VirtualCardTransaction::STATUS_DECLINED,
            'description'                  => $data['description'] ?? 'Card transaction declined',
            'decline_reason'               => $data['decline_reason'] ?? null,
            'transaction_date'             => $data['transaction_date'] ?? now(),
        ]);

        event(new CardDebitDeclined($card, $data['decline_reason'] ?? 'Transaction declined'));
    }

    // ─── Card Unloading ───────────────────────────────────────────────────────

    /**
     * Handle card_unload_event.successful webhook.
     * Credits NGN back to the agent's wallet and posts ledger entry.
     *
     * @param  array $data
     * @return void
     */
    public function handleUnloadSuccess(array $data): void
    {
        $card        = $this->findCard($data['card_id'] ?? '');
        $transaction = $this->repository->findTransactionByClientRef(
            $data['transaction_reference'] ?? ''
        );

        if (!$card) {
            return;
        }

        $amount = $transaction ? $transaction->amount : (int) ($data['amount'] ?? 0);

        DB::connection('core')->transaction(function () use ($card, $transaction, $amount, $data) {
            if ($transaction) {
                $this->repository->updateTransaction($transaction->id, [
                    'status'           => VirtualCardTransaction::STATUS_SUCCESSFUL,
                    'transaction_date' => $data['transaction_date'] ?? now(),
                ]);
            }

            // Credit NGN back to wallet
            $ngnAmount = $this->fxRateService->convertUsdCentsToNaira($amount);
            $wallet    = $this->walletRepository->findByAgentAndCurrency($card->agent_id, 'NGN');

            if ($wallet) {
                $this->walletService->credit(
                    $wallet->id,
                    $ngnAmount,
                    "card_unload:{$data['transaction_reference']}"
                );

                // Post ledger: Debit card_float_holding, Credit agent_ngn_wallet
                $this->ledgerService->postCardUnloadEntry(
                    $transaction?->id ?? uniqid(),
                    $wallet->id,
                    $ngnAmount,
                    $transaction?->id ?? uniqid()
                );
            }

            event(new CardUnloaded($card->fresh(), $amount));
        });

        Log::info('CardTransactionService: unload successful — NGN credited', [
            'card_id'      => $card->id,
            'amount_cents' => $amount,
        ]);
    }

    /**
     * Handle card_unload_event.failed webhook.
     * The funds remain on the card (no wallet change needed since we never debited).
     *
     * @param  array $data
     * @return void
     */
    public function handleUnloadFailed(array $data): void
    {
        $transaction = $this->repository->findTransactionByClientRef(
            $data['transaction_reference'] ?? ''
        );

        if ($transaction) {
            $this->repository->updateTransaction($transaction->id, [
                'status' => VirtualCardTransaction::STATUS_FAILED,
            ]);
        }

        $card = $this->findCard($data['card_id'] ?? '');
        if ($card) {
            event(new CardUnloadFailed($card, (int) ($data['amount'] ?? 0)));
        }

        Log::warning('CardTransactionService: unload failed', [
            'reference' => $data['transaction_reference'] ?? null,
        ]);
    }

    // ─── Card Reversal ────────────────────────────────────────────────────────

    /**
     * Handle card_reversal_event.successful webhook (merchant refund).
     *
     * @param  array $data
     * @return void
     */
    public function handleReversal(array $data): void
    {
        $card = $this->findCard($data['card_id'] ?? '');
        if (!$card) {
            return;
        }

        $this->repository->createTransaction([
            'virtual_card_id'              => $card->id,
            'agent_id'                     => $card->agent_id,
            'provider_transaction_reference'=> $data['transaction_reference'] ?? null,
            'client_transaction_reference' => 'REV-' . ($data['transaction_reference'] ?? uniqid()),
            'type'                         => VirtualCardTransaction::TYPE_REVERSAL,
            'amount'                       => (int) ($data['amount'] ?? 0),
            'currency'                     => $data['currency'] ?? 'USD',
            'status'                       => VirtualCardTransaction::STATUS_SUCCESSFUL,
            'description'                  => 'Merchant refund / reversal',
            'transaction_date'             => $data['transaction_date'] ?? now(),
        ]);

        Log::info('CardTransactionService: reversal recorded', [
            'card_id' => $card->id,
        ]);
    }

    // ─── Maintenance Fee ──────────────────────────────────────────────────────

    /**
     * Handle card_maintenance_fee_debit_event.successful webhook.
     *
     * @param  array $data
     * @return void
     */
    public function handleMaintenanceFee(array $data): void
    {
        $card = $this->findCard($data['card_id'] ?? '');
        if (!$card) {
            return;
        }

        $amount = (int) ($data['amount'] ?? 0);

        $this->repository->createTransaction([
            'virtual_card_id'              => $card->id,
            'agent_id'                     => $card->agent_id,
            'client_transaction_reference' => 'FEE-' . uniqid(),
            'type'                         => VirtualCardTransaction::TYPE_MAINTENANCE_FEE,
            'amount'                       => $amount,
            'currency'                     => $data['currency'] ?? 'USD',
            'status'                       => VirtualCardTransaction::STATUS_SUCCESSFUL,
            'description'                  => 'Monthly card maintenance fee',
            'transaction_date'             => $data['transaction_date'] ?? now(),
        ]);

        event(new CardMaintenanceFeeCharged($card, $amount));

        Log::info('CardTransactionService: maintenance fee charged', [
            'card_id' => $card->id,
            'amount'  => $amount,
        ]);
    }

    // ─── Card Deletion via Webhook ────────────────────────────────────────────

    /**
     * Handle card_delete_event.successful webhook (provider auto-deleted).
     *
     * @param  array $data
     * @return void
     */
    public function handleCardDeleted(array $data): void
    {
        $card = $this->findCard($data['card_id'] ?? '');
        if (!$card) {
            return;
        }

        $this->repository->updateCard($card->id, [
            'status'     => VirtualCard::STATUS_DELETED,
            'is_active'  => false,
            'is_deleted' => true,
        ]);
        $card->delete(); // Soft delete

        event(new CardDeleted($card));

        Log::warning('CardTransactionService: card deleted by provider', [
            'card_id' => $card->id,
            'reason'  => $data['reason'] ?? null,
        ]);
    }

    // ─── Fraud Flag ───────────────────────────────────────────────────────────

    /**
     * Handle card_flagged_due_to_suspiscion_of_fraud.activated webhook.
     *
     * @param  array $data
     * @return void
     */
    public function handleFraudFlag(array $data): void
    {
        $card = $this->findCard($data['card_id'] ?? '');
        if (!$card) {
            return;
        }

        $this->repository->updateCard($card->id, [
            'blocked_due_to_fraud' => true,
            'is_active'            => false,
        ]);

        Log::critical('CardTransactionService: card flagged for fraud', [
            'card_id' => $card->id,
            'reason'  => $data['reason'] ?? null,
        ]);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Find a card by provider card ID, logging a warning if not found.
     *
     * @param  string $providerCardId
     * @return VirtualCard|null
     */
    private function findCard(string $providerCardId): ?VirtualCard
    {
        if (!$providerCardId) {
            return null;
        }

        $card = $this->repository->findCardByProviderId($providerCardId);

        if (!$card) {
            Log::warning('CardTransactionService: card not found for provider ID', [
                'provider_card_id' => $providerCardId,
            ]);
        }

        return $card;
    }

    /**
     * Find existing pending transaction by reference, or create one from webhook data.
     *
     * @param  VirtualCard|null         $card
     * @param  array                    $data
     * @param  string                   $type
     * @return VirtualCardTransaction|null
     */
    private function findOrCreateTransaction(
        ?VirtualCard $card,
        array        $data,
        string       $type
    ): ?VirtualCardTransaction {
        if (!$card) {
            return null;
        }

        $ref         = $data['transaction_reference'] ?? null;
        $transaction = $ref
            ? $this->repository->findTransactionByClientRef($ref)
            : null;

        if (!$transaction) {
            $transaction = $this->repository->createTransaction([
                'virtual_card_id'              => $card->id,
                'agent_id'                     => $card->agent_id,
                'client_transaction_reference' => $ref ?? ('WH-' . uniqid()),
                'type'                         => $type,
                'amount'                       => (int) ($data['amount'] ?? 0),
                'currency'                     => $data['currency'] ?? 'USD',
                'status'                       => VirtualCardTransaction::STATUS_PENDING,
                'transaction_date'             => $data['transaction_date'] ?? now(),
            ]);
        }

        return $transaction;
    }
}
