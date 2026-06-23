<?php

namespace App\Modules\GiftCard\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\GiftCard\Events\GiftCardOrdered;
use App\Modules\GiftCard\Models\GiftCardOrder;
use App\Modules\GiftCard\Repositories\GiftCardRepositoryInterface;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Services\TransactionService;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class GiftCardService
{
    public function __construct(
        protected GiftCardRepositoryInterface $giftCardRepository,
        protected TransactionService          $transactionService,
        protected WalletRepositoryInterface   $walletRepository
    ) {}

    /**
     * Return the active gift card catalog with available inventory counts.
     *
     * @return Collection
     */
    public function getActiveCatalog(): Collection
    {
        return $this->giftCardRepository->getActiveCatalog();
    }

    /**
     * Return paginated order history for the authenticated agent.
     *
     * @param  string $agentId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function getUserOrders(string $agentId, int $perPage = 15): LengthAwarePaginator
    {
        return $this->giftCardRepository->getUserOrders($agentId, $perPage);
    }

    /**
     * Process a gift card purchase for an agent.
     *
     * Flow:
     *  1. Validate card + quantity
     *  2. Check pre-flight inventory availability
     *  3. Locate the agent wallet (NGN)
     *  4. Run TransactionService.orchestrate() — debits wallet, calls processor
     *  5. Processor creates the order + allocates inventory codes atomically
     *  6. Fire GiftCardOrdered event
     *
     * @param  Agent       $agent
     * @param  string      $giftCardId  UUID of the GiftCard product
     * @param  int         $quantity
     * @param  float|null  $customAmount  Only used when the card has no fixed amount
     * @return array{transaction: Transaction, order: GiftCardOrder, codes: array}
     *
     * @throws Exception
     */
    public function order(Agent $agent, string $giftCardId, int $quantity, ?float $customAmount = null): array
    {
        // ── 1. Validate gift card ────────────────────────────────────────────
        $giftCard = $this->giftCardRepository->findCardById($giftCardId);

        if (!$giftCard) {
            throw new Exception("Gift card not found or is no longer available.");
        }

        if ($quantity <= 0) {
            throw new Exception("Quantity must be at least 1.");
        }

        $baseAmount = $giftCard->fixed_amount ?? $customAmount;

        if (!$baseAmount || (float) $baseAmount <= 0) {
            throw new Exception("No valid amount provided for this gift card.");
        }

        $totalCost = round((float) $baseAmount * (float) $giftCard->rate_multiplier * $quantity, 4);

        // ── 2. Pre-flight inventory check ────────────────────────────────────
        $availableCount = $this->giftCardRepository->getAvailableInventoryCount($giftCardId);
        if ($availableCount < $quantity) {
            throw new Exception("Not enough inventory available for this gift card.");
        }

        // ── 3. Locate agent wallet ───────────────────────────────────────────
        $wallet = $this->walletRepository->findForUpdate($agent->id, 'NGN');

        if (!$wallet) {
            throw new Exception("No NGN wallet found for this agent.");
        }

        // ── 4 & 5. Orchestrate transaction (debits wallet, runs processor) ───
        $order = null;
        $codes = [];

        $transaction = $this->transactionService->orchestrate(
            $agent->id,
            $wallet->id,
            'gift_card',  // transaction type
            Transaction::DIRECTION_DEBIT,
            $totalCost,
            0, // no extra fee
            [
                'gift_card_id' => $giftCard->id,
                'gift_card'    => $giftCard->name,
                'quantity'     => $quantity,
            ],
            function (Transaction $txn) use ($agent, $giftCard, $quantity, $totalCost, &$order, &$codes) {
                // Create order record
                $order = $this->giftCardRepository->createOrder([
                    'transaction_id' => $txn->id,
                    'agent_id'       => $agent->id,
                    'gift_card_id'   => $giftCard->id,
                    'amount'         => $totalCost,
                    'quantity'       => $quantity,
                    'status'         => 'completed',
                ]);

                // Allocate inventory (locked to prevent race conditions)
                $codes = $this->giftCardRepository->allocateInventory(
                    $giftCard->id,
                    $quantity,
                    $order->id
                );

                return ['reference' => $txn->reference];
            }
        );

        // ── 6. Fire event ────────────────────────────────────────────────────
        event(new GiftCardOrdered($order, $codes));

        return [
            'transaction' => $transaction,
            'order'       => $order,
            'codes'       => $codes,
        ];
    }
}
