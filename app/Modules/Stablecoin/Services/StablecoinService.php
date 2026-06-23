<?php

namespace App\Modules\Stablecoin\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Compliance\Services\DigitalAssetGainService;
use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Stablecoin\Events\StablecoinOrderCompleted;
use App\Modules\Stablecoin\Events\StablecoinOrderCreated;
use App\Modules\Stablecoin\Events\StablecoinOrderFailed;
use App\Modules\Stablecoin\Models\StablecoinOrder;
use App\Modules\Stablecoin\Repositories\StablecoinRepositoryInterface;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Services\TransactionService;
use App\Modules\Transfer\Services\NipService;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Orchestrates stablecoin buy/sell operations via Yellow Card API.
 *
 * Buy Flow:  Tier check → getQuote → RFQ accept → Collection → debit NGN → save order
 * Sell Flow: Tier check → generate deposit address → await webhook → RFQ → Payment → credit NGN
 *
 * Tier Limits:
 *   Tier 1: Buy ≤₦10,000/order, daily ≤₦20,000, sell NOT allowed
 *   Tier 2: Buy ≤₦100,000/order, daily ≤₦500,000, sell ≤₦50,000
 *   Tier 3: Buy ≤₦1,000,000/order, daily ≤₦5,000,000, sell ≤₦1,000,000
 */
class StablecoinService
{
    /** Per-tier limits: [tier_level => [buy_limit, daily_buy_cap, sell_limit]] */
    private const TIER_LIMITS = [
        1 => ['buy_limit' => 10000,    'daily_buy_cap' => 20000,    'sell_limit' => 0],
        2 => ['buy_limit' => 100000,   'daily_buy_cap' => 500000,   'sell_limit' => 50000],
        3 => ['buy_limit' => 1000000,  'daily_buy_cap' => 5000000,  'sell_limit' => 1000000],
    ];

    public function __construct(
        protected YellowCardClient               $ycClient,
        protected WalletService                  $walletService,
        protected LedgerService                  $ledgerService,
        protected NipService                     $nipService,
        protected StablecoinRepositoryInterface  $orderRepository,
        protected TransactionService             $transactionService,
        protected DigitalAssetGainService        $gainService
    ) {}

    // ─── USD Wallet Funding (NGN → USD via YC Collection) ─────────────

    /**
     * Fund a user's USD wallet by converting NGN via Yellow Card Collection.
     *
     * This is Step 1 of the NGN→USD flow:
     *   1. Get active NG bank collection channel from YC.
     *   2. Get current NGN/USD rate.
     *   3. Submit YC Collection request (forceAccept: true).
     *   4. Create USD_FUNDING transaction (PENDING).
     *   5. Increment USD pending_balance.
     *   6. Return bankInfo so the user knows which account to pay into.
     *
     * Webhook COLLECTION.COMPLETE → handleUsdFundingComplete() credits available_balance.
     * Webhook COLLECTION.FAILED   → handleUsdFundingFailed() releases pending_balance.
     *
     * @param  Agent $agent
     * @param  array $data  ['ngn_amount', 'pin' (already verified by controller)]
     * @return array  ['transaction_id', 'bank_info', 'usd_amount', 'rate', 'expires_at']
     *
     * @throws \Exception On YC API failure or insufficient NGN balance
     */
    public function fundUsdWallet(Agent $agent, array $data): array
    {
        $ngnAmount  = (float) $data['ngn_amount'];
        $reference  = 'USD-FUND-' . \Illuminate\Support\Str::uuid()->toString();

        // 1. Get active NG bank channel
        $channels   = $this->ycClient->getChannels(['country' => 'NG']);
        $channel    = collect($channels['channels'] ?? $channels)
            ->firstWhere('status', 'active');

        if (!$channel) {
            throw new \Exception('No active collection channel available right now. Please try again later.');
        }

        // 2. Get the current NGN/USD rate
        $ratesResponse = $this->ycClient->getRates(['currency' => 'NGN']);
        $rates         = $ratesResponse['rates'] ?? $ratesResponse;
        $ngnRate       = collect($rates)->firstWhere('currency', 'NGN');
        $usdRate       = (float) ($ngnRate['usdRate'] ?? $ngnRate['sell'] ?? 1640.00);

        // 3. Submit YC Collection (forceAccept: true — instant initiation)
        $collection = $this->ycClient->createCollection([
            'channelId'    => $channel['id'],
            'sequenceId'   => $reference,
            'localAmount'  => $ngnAmount,
            'forceAccept'  => true,
            'customerType' => 'retail',
            'customerUID'  => $agent->id,
            'recipient'    => [
                'name'    => $agent->full_name ?? ($agent->first_name . ' ' . $agent->last_name),
                'country' => 'NG',
                'phone'   => $agent->phone ?? '',
            ],
        ]);

        $expectedUsd  = round($ngnAmount / max($usdRate, 1), 6);
        $ycCollectId  = $collection['id'] ?? null;
        $bankInfo     = $collection['bankInfo'] ?? null;

        // 4. Create PENDING USD_FUNDING transaction + increment USD pending balance
        return DB::connection('core')->transaction(function () use (
            $agent, $ngnAmount, $expectedUsd, $usdRate, $reference,
            $ycCollectId, $bankInfo, $collection
        ) {
            $usdWallet = $this->walletService->getOrCreateWallet($agent->id, 'USD');

            $transaction = Transaction::create([
                'agent_id'     => $agent->id,
                'wallet_id'    => $usdWallet->id,
                'reference'    => $reference,
                'type'         => Transaction::TYPE_USD_FUNDING,
                'direction'    => Transaction::DIRECTION_CREDIT,
                'amount'       => $expectedUsd,
                'fee'          => 0,
                'total_amount' => $expectedUsd,
                'currency'     => 'USD',
                'status'       => Transaction::STATUS_PENDING,
                'metadata'     => [
                    'ngn_amount'      => $ngnAmount,
                    'exchange_rate'   => $usdRate,
                    'yc_collection_id'=> $ycCollectId,
                    'channel_id'      => $collection['channelId'] ?? null,
                    'bank_info'       => $bankInfo,
                ],
            ]);

            // Reflect expected USD as pending_balance
            $this->walletService->incrementPendingBalance($usdWallet->id, $expectedUsd);

            // 5. Auto-NIP: Send NGN from user's NGN wallet to YC's collection account
            // This automates the payment. We debit the NGN wallet and submit the NIP transfer.
            $ngnWallet = $this->walletService->getOrCreateWallet($agent->id, 'NGN');

            // Debit user NGN wallet immediately
            $this->walletService->debit(
                $ngnWallet->id,
                $ngnAmount,
                "usd_funding_p2p:{$reference}"
            );

            // Create debit transaction record for NGN side (for history visibility)
            Transaction::create([
                'agent_id'     => $agent->id,
                'wallet_id'    => $ngnWallet->id,
                'reference'    => $reference . '-DR',
                'type'         => Transaction::TYPE_USD_FUNDING,
                'direction'    => Transaction::DIRECTION_DEBIT,
                'amount'       => $ngnAmount,
                'fee'          => 0,
                'total_amount' => $ngnAmount,
                'currency'     => 'NGN',
                'status'       => Transaction::STATUS_COMPLETED,
                'metadata'     => [
                    'usd_amount'    => $expectedUsd,
                    'exchange_rate' => $usdRate,
                    'funding_ref'   => $reference,
                ],
            ]);

            // Submit NIP transfer to YC's provided bank account
            $nipResult = $this->nipService->submitTransfer([
                'account_number' => $bankInfo['accountNumber'],
                'bank_code'      => $bankInfo['bankCode'],
                'amount'         => $ngnAmount,
                'reference'      => $reference,
                'narration'      => "USD Funding: {$reference}",
            ]);

            // Update transaction with YC details + NIP session ID
            $transaction->update([
                'metadata' => array_merge($transaction->metadata, [
                    'nip_session_id' => $nipResult['session_id'],
                    'nip_response'   => $nipResult['raw_response'] ?? null,
                ])
            ]);

            // Ledger: DR Agent NGN Wallet → CR YC Collection Asset (NGN in transit)
            // Pass transaction->id as correlationId (UUID) — matches all other service patterns
            $this->ledgerService->postUsdFundingInitiated(
                $transaction->id,   // UUID — same as txnId, matches the established pattern
                $ngnWallet->id,
                $ngnAmount,
                $transaction->id
            );

            Log::info('StablecoinService: USD funding initiated', [
                'agent_id'    => $agent->id,
                'ngn_amount'  => $ngnAmount,
                'expected_usd'=> $expectedUsd,
                'yc_id'       => $ycCollectId,
            ]);

            return [
                'transaction_id' => $transaction->id,
                'yc_collection_id'=> $ycCollectId,
                'bank_info'      => $bankInfo,
                'usd_amount'     => $expectedUsd,
                'ngn_amount'     => $ngnAmount,
                'rate'           => $usdRate,
                'expires_at'     => $collection['expiresAt'] ?? now()->addHours(2)->toIso8601String(),
            ];
        });
    }

    /**
     * Handle COLLECTION.COMPLETE for USD funding orders.
     * Credits the USD wallet available_balance and marks the transaction completed.
     *
     * @param  string $ycCollectionId
     * @param  array  $payload  YC webhook body
     * @return void
     */
    public function handleUsdFundingComplete(string $ycCollectionId, array $payload): void
    {
        $transaction = Transaction::on('core')
            ->where('type', Transaction::TYPE_USD_FUNDING)
            ->whereJsonContains('metadata->yc_collection_id', $ycCollectionId)
            ->first();

        if (!$transaction) {
            Log::warning('StablecoinService: USD funding transaction not found for YC ID', ['yc_id' => $ycCollectionId]);
            return;
        }

        // Credit available_balance, decrement pending_balance
        $this->walletService->settlePendingCredit($transaction->wallet_id, (float) $transaction->amount);
        $transaction->update(['status' => Transaction::STATUS_COMPLETED]);

        // Ledger: DR YC Collection Asset → CR Agent USD Wallet (settlement complete)
        // transaction->id is the UUID correlationId — same pattern used by TransferService, ConversionService
        $this->ledgerService->postUsdFundingComplete(
            $transaction->id,   // UUID correlationId (not $transaction->reference which is a business string)
            $transaction->wallet_id,
            (float) $transaction->amount,
            $transaction->id
        );

        Log::info('StablecoinService: USD funding complete', [
            'transaction_id' => $transaction->id,
            'usd_amount'     => $transaction->amount,
        ]);
    }

    /**
     * Handle COLLECTION.FAILED for USD funding orders.
     * Releases the pending_balance and marks the transaction failed.
     *
     * @param  string $ycCollectionId
     * @param  array  $payload  YC webhook body
     * @return void
     */
    public function handleUsdFundingFailed(string $ycCollectionId, array $payload): void
    {
        $transaction = Transaction::on('core')
            ->where('type', Transaction::TYPE_USD_FUNDING)
            ->whereJsonContains('metadata->yc_collection_id', $ycCollectionId)
            ->first();

        if (!$transaction) return;

        $this->walletService->decrementPendingBalance($transaction->wallet_id, (float) $transaction->amount);
        $transaction->update(['status' => Transaction::STATUS_FAILED]);

        Log::warning('StablecoinService: USD funding failed', [
            'transaction_id' => $transaction->id,
            'yc_id'          => $ycCollectionId,
        ]);
    }


    /**
     * Determine if a Yellow Card collection ID belongs to a USD funding order.
     * Used by WebhookController to correctly route COLLECTION.COMPLETE/FAILED events.
     *
     * @param  string $ycCollectionId
     * @return bool
     */
    public function isUsdFundingCollection(string $ycCollectionId): bool
    {
        return Transaction::on('core')
            ->where('type', Transaction::TYPE_USD_FUNDING)
            ->whereJsonContains('metadata->yc_collection_id', $ycCollectionId)
            ->exists();
    }

    /**
     * Get the current NGN/USD exchange rate from Yellow Card.
     * Used by ConversionController to quote the NGN→USD funding flow.
     *
     * @return array ['rate' => float]
     */
    public function getYcNgnUsdRate(): array
    {
        $response = $this->ycClient->getRates(['currency' => 'NGN']);
        $rates    = $response['rates'] ?? $response;
        $ngnEntry = collect($rates)->firstWhere('currency', 'NGN');
        $rate     = (float) ($ngnEntry['usdRate'] ?? $ngnEntry['sell'] ?? 1640.00);

        return ['rate' => $rate];
    }

    // ─── Quote ─────────────────────────────────────────────

    /**
     * Get a rate quote for a crypto buy/sell operation.
     *
     * @param  string $crypto     USDT | USDC
     * @param  float  $fiatAmount Amount in NGN
     * @param  string $orderType  'buy' | 'sell'
     * @return array  ['rate', 'crypto_amount', 'fiat_amount', 'rfq_id', 'expires_at']
     */
    public function getQuote(string $crypto, float $fiatAmount, string $orderType = 'buy'): array
    {
        $rfq = $this->ycClient->createRfq([
            'crypto'    => $crypto,
            'fiat'      => 'NGN',
            'amount'    => $fiatAmount,
            'direction' => $orderType,
        ]);

        return [
            'rate'          => $rfq['rate'] ?? 0,
            'crypto_amount' => $fiatAmount / max($rfq['rate'] ?? 1, 1),
            'fiat_amount'   => $fiatAmount,
            'rfq_id'        => $rfq['id'] ?? null,
            'expires_at'    => $rfq['expires_at'] ?? null,
        ];
    }

    // ─── Buy Crypto ────────────────────────────────────────

    /**
     * Place a buy order: debit NGN wallet, submit to Yellow Card.
     *
     * @param  Agent $agent
     * @param  array $data  ['fiat_amount', 'crypto_currency', 'rfq_id', 'wallet_address']
     * @return StablecoinOrder
     *
     * @throws \Exception On tier limit violation or YC API failure
     */
    public function placeBuyOrder(Agent $agent, array $data): StablecoinOrder
    {
        $fiatAmount = (float) $data['fiat_amount'];
        $this->checkTierLimits($agent, $fiatAmount, 'buy');

        $wallet    = $this->walletService->getOrCreateWallet($agent->id, 'NGN');
        $reference = 'SC-BUY-' . Str::uuid()->toString();

        return DB::connection('core')->transaction(function () use (
            $agent, $wallet, $data, $fiatAmount, $reference
        ) {
            // Accept the RFQ to lock the rate
            $rfqResult = $this->ycClient->acceptRfq($data['rfq_id'] ?? 'mock');
            $rate      = (float) ($rfqResult['rate'] ?? 1650.00);
            $cryptoAmt = $fiatAmount / max($rate, 1);

            // Debit NGN wallet
            $this->walletService->debit($wallet->id, $fiatAmount, "sc_buy:{$reference}");

            // Create transaction
            $transaction = Transaction::create([
                'agent_id'     => $agent->id,
                'wallet_id'    => $wallet->id,
                'reference'    => $reference,
                'type'         => Transaction::TYPE_STABLECOIN_BUY,
                'direction'    => Transaction::DIRECTION_DEBIT,
                'amount'       => $fiatAmount,
                'fee'          => 0,
                'total_amount' => $fiatAmount,
                'status'       => Transaction::STATUS_COMPLETED,
                'metadata'     => [
                    'crypto_currency'  => $data['crypto_currency'],
                    'crypto_amount'    => $cryptoAmt,
                    'exchange_rate'    => $rate,
                    'wallet_address'   => $data['wallet_address'] ?? null,
                ],
            ]);

            // Submit collection to YC
            $collection = $this->ycClient->createCollection([
                'amount'       => $fiatAmount,
                'currency'     => 'NGN',
                'reference'    => $reference,
                'description'  => "BlocPoint crypto buy",
            ]);

            // Save order
            $order = $this->orderRepository->create([
                'transaction_id'       => $transaction->id,
                'order_type'           => StablecoinOrder::ORDER_TYPE_BUY,
                'crypto_currency'      => $data['crypto_currency'],
                'crypto_amount'        => $cryptoAmt,
                'fiat_amount'          => $fiatAmount,
                'exchange_rate'        => $rate,
                'wallet_address'       => $data['wallet_address'] ?? null,
                'yellow_card_order_id' => $collection['id'] ?? null,
                'yellow_card_response' => $collection,
                'status'               => StablecoinOrder::STATUS_PENDING,
            ]);

            event(new StablecoinOrderCreated($order));

            // Track asset acquisition for FIFO gain tracking (PRD §5.3)
            try {
                $this->gainService->recordAcquisition(
                    agentId:   $agent->id,
                    asset:     $data['crypto_currency'],
                    quantity:  $cryptoAmt,
                    unitCost:  $fiatAmount / max($cryptoAmt, PHP_FLOAT_EPSILON),
                );
            } catch (\Exception $e) {
                Log::warning('StablecoinService: failed to record asset acquisition lot', [
                    'agent_id' => $agent->id,
                    'error'    => $e->getMessage(),
                ]);
            }

            return $order;
        });
    }

    // ─── Sell Crypto ───────────────────────────────────────

    /**
     * Place a sell order: generate deposit address, await crypto deposit via webhook.
     *
     * @param  Agent $agent
     * @param  array $data  ['fiat_amount', 'crypto_currency', 'crypto_amount']
     * @return StablecoinOrder
     *
     * @throws \Exception On tier limit violation
     */
    public function placeSellOrder(Agent $agent, array $data): StablecoinOrder
    {
        $fiatAmount = (float) $data['fiat_amount'];
        $this->checkTierLimits($agent, $fiatAmount, 'sell');

        $wallet    = $this->walletService->getOrCreateWallet($agent->id, 'NGN');
        $reference = 'SC-SELL-' . Str::uuid()->toString();

        // Generate deposit address for crypto
        $addressResult = $this->ycClient->generateAddress(
            $data['vault_id'] ?? 'default',
            $data['network'] ?? 'ethereum'
        );

        // Create pending transaction
        $transaction = Transaction::create([
            'agent_id'     => $agent->id,
            'wallet_id'    => $wallet->id,
            'reference'    => $reference,
            'type'         => Transaction::TYPE_STABLECOIN_SELL,
            'direction'    => Transaction::DIRECTION_CREDIT,
            'amount'       => $fiatAmount,
            'fee'          => 0,
            'total_amount' => $fiatAmount,
            'status'       => Transaction::STATUS_PENDING,
            'metadata'     => [
                'crypto_currency' => $data['crypto_currency'],
                'crypto_amount'   => $data['crypto_amount'],
                'deposit_address' => $addressResult['address'] ?? null,
            ],
        ]);

        $rate = $fiatAmount / max((float) ($data['crypto_amount'] ?? 1), 0.00000001);

        $order = $this->orderRepository->create([
            'transaction_id'       => $transaction->id,
            'order_type'           => StablecoinOrder::ORDER_TYPE_SELL,
            'crypto_currency'      => $data['crypto_currency'],
            'crypto_amount'        => $data['crypto_amount'],
            'fiat_amount'          => $fiatAmount,
            'exchange_rate'        => $rate,
            'wallet_address'       => $addressResult['address'] ?? null,
            'yellow_card_order_id' => null,
            'yellow_card_response' => $addressResult,
            'status'               => StablecoinOrder::STATUS_AWAITING_DEPOSIT,
        ]);

        event(new StablecoinOrderCreated($order));

        return $order;
    }

    // ─── Webhook Processing ────────────────────────────────

    /**
     * Process a Yellow Card webhook event.
     *
     * @param  string $eventType  e.g. 'COLLECTION.COMPLETE', 'PAYMENT.COMPLETE'
     * @param  array  $payload    Webhook body
     * @return void
     */
    public function processWebhook(string $eventType, array $payload): void
    {
        $ycOrderId = $payload['id'] ?? $payload['collectionId'] ?? $payload['paymentId'] ?? null;

        if (!$ycOrderId) {
            Log::warning('YC webhook missing order ID', ['event' => $eventType]);
            return;
        }

        $order = $this->orderRepository->findByYcOrderId($ycOrderId);

        if (!$order) {
            Log::warning('YC webhook no matching order', ['yc_order_id' => $ycOrderId, 'event' => $eventType]);
            return;
        }

        match ($eventType) {
            'COLLECTION.COMPLETE' => $this->handleCollectionComplete($order, $payload),
            'COLLECTION.FAILED'  => $this->handleOrderFailed($order, 'Collection failed'),
            'PAYMENT.COMPLETE'   => $this->handlePaymentComplete($order, $payload),
            'PAYMENT.FAILED'     => $this->handleOrderFailed($order, 'Payment failed'),
            'SETTLEMENT.COMPLETE' => $this->handleSettlementComplete($order, $payload),
            default              => Log::info("YC webhook unhandled event: {$eventType}"),
        };
    }

    /**
     * Handle COLLECTION.COMPLETE — buy flow: NGN collected, crypto purchased.
     */
    private function handleCollectionComplete(StablecoinOrder $order, array $payload): void
    {
        $order->update([
            'status'               => StablecoinOrder::STATUS_COMPLETED,
            'yellow_card_response' => $payload,
            'completed_at'         => now(),
        ]);

        $order->transaction->update(['status' => Transaction::STATUS_COMPLETED]);

        event(new StablecoinOrderCompleted($order));
    }

    /**
     * Handle PAYMENT.COMPLETE — sell flow: crypto sold, NGN credited.
     */
    private function handlePaymentComplete(StablecoinOrder $order, array $payload): void
    {
        // Credit the agent's NGN wallet
        $this->walletService->credit(
            $order->transaction->wallet_id,
            (float) $order->fiat_amount,
            "sc_sell:{$order->transaction->reference}"
        );

        $order->update([
            'status'               => StablecoinOrder::STATUS_COMPLETED,
            'yellow_card_response' => $payload,
            'completed_at'         => now(),
        ]);

        $order->transaction->update(['status' => Transaction::STATUS_COMPLETED]);

        // Track asset realization (disposal) for FIFO gain reporting (PRD §5.3)
        try {
            $this->gainService->recordRealization(
                agentId:       $order->transaction->agent_id,
                asset:         $order->crypto_currency,
                quantity:      (float) $order->crypto_amount,
                proceeds:      (float) $order->fiat_amount,
                transactionId: $order->transaction_id,
            );
        } catch (\Exception $e) {
            Log::warning('StablecoinService: failed to record asset realization', [
                'order_id' => $order->id,
                'error'    => $e->getMessage(),
            ]);
        }

        event(new StablecoinOrderCompleted($order));
    }


    /**
     * Handle SETTLEMENT.COMPLETE — treasury reconciliation.
     */
    private function handleSettlementComplete(StablecoinOrder $order, array $payload): void
    {
        Log::info('YC settlement complete', ['order_id' => $order->id, 'payload' => $payload]);
    }

    /**
     * Handle failed order — release hold if applicable.
     */
    private function handleOrderFailed(StablecoinOrder $order, string $reason): void
    {
        // If it was a buy and wallet was debited, refund
        if ($order->order_type === StablecoinOrder::ORDER_TYPE_BUY
            && $order->transaction->status === Transaction::STATUS_COMPLETED
        ) {
            $this->walletService->credit(
                $order->transaction->wallet_id,
                (float) $order->fiat_amount,
                "sc_refund:{$order->transaction->reference}"
            );
        }

        $order->update(['status' => StablecoinOrder::STATUS_FAILED]);
        $order->transaction->update(['status' => Transaction::STATUS_FAILED]);

        event(new StablecoinOrderFailed($order, $reason));
    }

    // ─── Tier Limits ───────────────────────────────────────

    /**
     * Check whether an agent's tier allows the requested order.
     *
     * @param  Agent  $agent
     * @param  float  $amount     NGN amount
     * @param  string $orderType  'buy' | 'sell'
     * @return void
     *
     * @throws \Exception If the agent exceeds their tier limits
     */
    public function checkTierLimits(Agent $agent, float $amount, string $orderType): void
    {
        $tierLevel = $agent->tier?->level ?? 1;
        $limits    = self::TIER_LIMITS[$tierLevel] ?? self::TIER_LIMITS[1];

        if ($orderType === 'sell') {
            if ($limits['sell_limit'] <= 0) {
                throw new \Exception(
                    "Tier {$tierLevel} agents cannot sell stablecoins. Upgrade to Tier 2 or higher."
                );
            }
            if ($amount > $limits['sell_limit']) {
                throw new \Exception(
                    "Sell amount ₦" . number_format($amount) .
                    " exceeds your Tier {$tierLevel} limit of ₦" . number_format($limits['sell_limit']) .
                    ". Upgrade your tier to increase limits."
                );
            }
        }

        if ($orderType === 'buy') {
            if ($amount > $limits['buy_limit']) {
                throw new \Exception(
                    "Buy amount ₦" . number_format($amount) .
                    " exceeds your Tier {$tierLevel} per-order limit of ₦" . number_format($limits['buy_limit']) .
                    ". Upgrade your tier to increase limits."
                );
            }

            // Check daily cap
            $dailyTotal = $this->getDailyBuyTotal($agent->id);
            if (($dailyTotal + $amount) > $limits['daily_buy_cap']) {
                throw new \Exception(
                    "This order would exceed your daily buy cap of ₦" . number_format($limits['daily_buy_cap']) .
                    ". You have already used ₦" . number_format($dailyTotal) . " today."
                );
            }
        }
    }

    /**
     * Get the total NGN amount of buy orders placed by this agent today.
     */
    private function getDailyBuyTotal(string $agentId): float
    {
        return (float) StablecoinOrder::whereHas('transaction', fn ($q) => $q->where('agent_id', $agentId))
            ->where('order_type', StablecoinOrder::ORDER_TYPE_BUY)
            ->whereDate('created_at', today())
            ->sum('fiat_amount');
    }
}
