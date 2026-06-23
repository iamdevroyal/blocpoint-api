<?php

namespace App\Modules\Stablecoin\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Stablecoin\Models\RemittanceOrder;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Orchestrates cross-border remittance via Yellow Card Payments API.
 *
 * Two-step flow (forceAccept: false):
 *   Step 1: submit()  → YC locks rate → creates QUOTE_PENDING order, returns YC payment ID + quote
 *   Step 2: accept()  → user confirms PIN → debit USD wallet → YC accepts → order moves to ACCEPTED
 *
 * Webhook completes the flow:
 *   PAYMENT.COMPLETE → mark completed
 *   PAYMENT.FAILED   → release USD hold, mark failed
 */
class RemittanceService
{
    public const CACHE_KEY_COUNTRIES = 'remittance_countries_list';

    public function __construct(
        protected YellowCardClient          $ycClient,
        protected WalletService             $walletService,
        protected WalletRepositoryInterface $walletRepository,
        protected LedgerService             $ledgerService,
    ) {}

    // ─── Step 1: Submit ────────────────────────────────────────────────

    /**
     * Submit a remittance quote to Yellow Card (rate locked, awaiting accept).
     * Does NOT debit wallet yet — debit happens in accept().
     *
     * @param  Agent  $agent
     * @param  array  $data  [
     *     channel_id, destination_country, destination_currency,
     *     usd_amount, recipient (name, phone|account_number, bank_code?),
     *     reason (optional)
     * ]
     * @return array  ['order' => RemittanceOrder, 'expires_at' => ISO8601]
     *
     * @throws \Exception On insufficient USD balance, YC API error
     */
    public function submit(Agent $agent, array $data): array
    {
        $usdAmount  = (float) $data['usd_amount'];
        $sequenceId = 'REMIT-' . Str::uuid()->toString();

        // Pre-check: does the agent have a USD wallet with enough balance?
        $usdWallet = $this->walletService->getWallet($agent->id, 'USD');
        if ((float) $usdWallet->available_balance < $usdAmount) {
            throw new \Exception(
                "Insufficient USD balance. You have \${$usdWallet->available_balance} but need \${$usdAmount}."
            );
        }

        // Build YC payment request payload
        $payload = [
            'channelId'    => $data['channel_id'],
            'sequenceId'   => $sequenceId,
            'amount'       => $usdAmount,
            'reason'       => $data['reason'] ?? 'Cross-border remittance',
            'forceAccept'  => false,
            'customerType' => 'retail',
            'customerUID'  => $agent->id,
            'sender'       => $this->buildSenderKyc($agent),
            'destination'  => $this->buildDestination($data),
        ];

        // Submit to YC (rate is locked for 10 minutes)
        $ycPayment = $this->ycClient->createPayment($payload);

        // Persist as QUOTE_PENDING — no wallet movement yet
        $order = DB::connection('core')->transaction(function () use (
            $agent, $ycPayment, $sequenceId, $data, $usdAmount
        ) {
            $transaction = Transaction::on('core')->create([
                'agent_id'    => $agent->id,
                'wallet_id'   => $this->walletService->getWallet($agent->id, 'USD')->id,
                'reference'   => $sequenceId,
                'type'        => Transaction::TYPE_REMITTANCE,
                'direction'   => Transaction::DIRECTION_DEBIT,
                'amount'      => $usdAmount,
                'fee'         => 0,
                'total_amount'=> $usdAmount,
                'currency'    => 'USD',
                'status'      => Transaction::STATUS_PENDING,
                'metadata'    => [
                    'destination_country'  => $data['destination_country'],
                    'destination_currency' => $data['destination_currency'],
                    'local_amount'         => $ycPayment['localAmount'] ?? $ycPayment['convertedAmount'] ?? 0,
                    'exchange_rate'        => $ycPayment['exchangeRate'] ?? 0,
                    'channel_id'           => $data['channel_id'],
                    'yc_payment_id'        => $ycPayment['id'] ?? null,
                ],
            ]);

            return RemittanceOrder::create([
                'agent_id'             => $agent->id,
                'transaction_id'       => $transaction->id,
                'yc_payment_id'        => $ycPayment['id']              ?? null,
                'sequence_id'          => $sequenceId,
                'destination_country'  => $data['destination_country'],
                'destination_currency' => $data['destination_currency'],
                'usd_amount'           => $usdAmount,
                'local_amount'         => $ycPayment['localAmount']     ?? $ycPayment['convertedAmount'] ?? 0,
                'exchange_rate'        => $ycPayment['exchangeRate']    ?? 0,
                'channel_id'           => $data['channel_id'],
                'channel_type'         => $data['channel_type']         ?? 'bank_transfer',
                'recipient'            => $data['recipient'],
                'status'               => RemittanceOrder::STATUS_QUOTE_PENDING,
                'yc_response'          => $ycPayment,
            ]);
        });

        return [
            'order'      => $order,
            'expires_at' => $ycPayment['expiresAt'] ?? now()->addMinutes(10)->toIso8601String(),
        ];
    }

    // ─── Step 2: Accept ────────────────────────────────────────────────

    /**
     * Accept a pending remittance quote (called after user confirms PIN).
     * Debits USD wallet then fires the YC accept endpoint.
     *
     * @param  Agent  $agent
     * @param  string $remittanceOrderId  Internal RemittanceOrder UUID
     * @return RemittanceOrder
     *
     * @throws \Exception On expired quote, already accepted, or insufficient balance
     */
    public function accept(Agent $agent, string $remittanceOrderId): RemittanceOrder
    {
        $order = RemittanceOrder::where('id', $remittanceOrderId)
            ->where('agent_id', $agent->id)
            ->firstOrFail();

        if ($order->status !== RemittanceOrder::STATUS_QUOTE_PENDING) {
            throw new \Exception("Remittance order cannot be accepted in status: {$order->status}.");
        }

        return DB::connection('core')->transaction(function () use ($order) {
            // Debit USD wallet (will throw InsufficientBalanceException if balance dropped)
            $this->walletRepository->debit(
                $order->transaction->wallet_id,
                (float) $order->usd_amount,
                "remit:{$order->sequence_id}"
            );

            // Fire YC accept
            $this->ycClient->acceptPayment($order->yc_payment_id);

            // Update order + transaction status
            $order->update(['status' => RemittanceOrder::STATUS_ACCEPTED]);
            $order->transaction->update(['status' => Transaction::STATUS_PROCESSING]);

            // Ledger: DR Agent USD Wallet → CR USD Payable (funds held for disbursement)
            // Use transaction->id as correlationId (UUID) — matches established pattern
            $this->ledgerService->postRemittanceHold(
                $order->transaction->id,   // UUID correlationId
                $order->transaction->wallet_id,
                (float) $order->usd_amount,
                $order->transaction->id
            );

            Log::info('RemittanceService: order accepted', [
                'order_id'      => $order->id,
                'yc_payment_id' => $order->yc_payment_id,
                'usd_amount'    => $order->usd_amount,
            ]);

            return $order->fresh();
        });
    }

    // ─── Webhook Handlers ──────────────────────────────────────────────

    /**
     * Handle PAYMENT.COMPLETE — mark the order completed, confirm debit.
     *
     * @param  array $payload  YC webhook body
     * @return void
     */
    public function onPaymentComplete(array $payload): void
    {
        $order = $this->findOrderByYcId($payload);
        if (!$order) return;

        $order->update([
            'status'       => RemittanceOrder::STATUS_COMPLETED,
            'yc_response'  => $payload,
            'completed_at' => now(),
        ]);

        $order->transaction->update(['status' => Transaction::STATUS_COMPLETED]);

        // Ledger: DR USD Payable → CR YC Partner Balance (disbursement complete)
        // Use transaction->id as correlationId (UUID) — consistent with all other services
        $this->ledgerService->postRemittanceComplete(
            $order->transaction->id,   // UUID correlationId
            (float) $order->usd_amount,
            $order->transaction->id
        );

        Log::info('RemittanceService: PAYMENT.COMPLETE', ['order_id' => $order->id]);
    }

    /**
     * Handle PAYMENT.FAILED — release USD hold and mark order failed.
     *
     * @param  array $payload  YC webhook body
     * @return void
     */
    public function onPaymentFailed(array $payload): void
    {
        $order = $this->findOrderByYcId($payload);
        if (!$order) return;

        // If the wallet was already debited (status = accepted), refund it
        if ($order->status === RemittanceOrder::STATUS_ACCEPTED) {
            $this->walletRepository->credit(
                $order->transaction->wallet_id,
                (float) $order->usd_amount,
                "remit_refund:{$order->sequence_id}"
            );

            // Ledger: DR USD Payable → CR Agent USD Wallet (reversal on failure)
            // Use transaction->id as correlationId (UUID) — consistent with all other services
            $this->ledgerService->postRemittanceRefund(
                $order->transaction->id,   // UUID correlationId
                $order->transaction->wallet_id,
                (float) $order->usd_amount,
                $order->transaction->id
            );
        }

        $order->update([
            'status'      => RemittanceOrder::STATUS_FAILED,
            'yc_response' => $payload,
        ]);

        $order->transaction->update(['status' => Transaction::STATUS_FAILED]);

        Log::warning('RemittanceService: PAYMENT.FAILED', [
            'order_id'   => $order->id,
            'error_code' => $payload['errorCode'] ?? 'UNKNOWN',
        ]);
    }

    /**
     * Handle PAYMENT.SETTLEMENT_PROCESSING — log intermediate state.
     *
     * @param  array $payload
     * @return void
     */
    public function onPaymentProcessing(array $payload): void
    {
        $order = $this->findOrderByYcId($payload);
        if (!$order) return;

        $order->update(['status' => RemittanceOrder::STATUS_PROCESSING]);
        Log::info('RemittanceService: PAYMENT.SETTLEMENT_PROCESSING', ['order_id' => $order->id]);
    }

    // ─── Discovery (Channels & Rates) ─────────────────────────────────
    
    /**
     * Get list of supported countries for remittance.
     *
     * @return array
     */
    public function getCountries(): array
    {
        return \Illuminate\Support\Facades\Cache::rememberForever(self::CACHE_KEY_COUNTRIES, function () {
            return \App\Modules\Stablecoin\Models\Country::where('status', '!=', 'inactive')
                ->get()
                ->map(function ($country) {
                    return [
                        'name'       => $country->name,
                        'iso'        => $country->iso,
                        'currency'   => $country->currency,
                        'flag'       => $country->flag,
                        'comingSoon' => $country->status === 'coming_soon',
                    ];
                })
                ->toArray();
        });
    }

    /**
     * Get available payment channels for a destination country.
     * Filters out inactive channels (YC channels sometimes go down).
     *
     * @param  string $country  ISO 3166-2 code (e.g. 'KE')
     * @return array
     */
    public function getChannels(string $country): array
    {
        $response = $this->ycClient->getChannels(['country' => $country]);
        $channels = $response['channels'] ?? [];

        // Always filter — channel uptime is not guaranteed in Africa
        return array_values(array_filter($channels, fn ($c) => ($c['status'] ?? '') === 'active'));
    }

    /**
     * Get live exchange rates for supported corridor currencies.
     *
     * @param  string|null $currency  Optional: filter to a specific currency code
     * @return array
     */
    public function getRates(?string $currency = null): array
    {
        $response = $this->ycClient->getRates($currency ? ['currency' => $currency] : []);
        return $response['rates'] ?? $response;
    }

    // ─── History ───────────────────────────────────────────────────────

    /**
     * Get paginated remittance order history for an agent.
     *
     * @param  string $agentId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function getHistory(string $agentId, int $perPage = 15): LengthAwarePaginator
    {
        return RemittanceOrder::on('core')
            ->where('agent_id', $agentId)
            ->with('transaction')
            ->latest()
            ->paginate($perPage);
    }

    /**
     * Find a single remittance order by ID, scoped to the agent.
     *
     * @param  string $agentId
     * @param  string $orderId
     * @return RemittanceOrder
     */
    public function findForAgent(string $agentId, string $orderId): RemittanceOrder
    {
        return RemittanceOrder::on('core')
            ->where('id', $orderId)
            ->where('agent_id', $agentId)
            ->with('transaction')
            ->firstOrFail();
    }

    // ─── Private Helpers ───────────────────────────────────────────────

    /**
     * Build the KYC sender object for YC API from the agent's profile.
     */
    private function buildSenderKyc(Agent $agent): array
    {
        return [
            'name'     => $agent->full_name ?? ($agent->first_name . ' ' . $agent->last_name),
            'country'  => 'NG',
            'phone'    => $agent->phone ?? '',
            'email'    => $agent->email ?? '',
            'address'  => $agent->address ?? 'Lagos, Nigeria',
            'dob'      => $agent->date_of_birth?->format('Y-m-d') ?? '1990-01-01',
            'idNumber' => $agent->bvn ?? $agent->nin ?? '',
            'idType'   => $agent->bvn ? 'BVN' : 'NIN',
        ];
    }

    /**
     * Build the destination object for YC payment request.
     * Handles both bank transfer and mobile money formats.
     */
    private function buildDestination(array $data): array
    {
        $channelType = $data['channel_type'] ?? 'bank_transfer';
        $recipient   = $data['recipient'] ?? [];

        if ($channelType === 'mobile_money') {
            return [
                'phoneNumber' => $recipient['phone'] ?? '',
                'networkId'   => $recipient['network_id'] ?? '',
                'country'     => $data['destination_country'],
            ];
        }

        // Bank transfer
        return [
            'accountNumber' => $recipient['account_number'] ?? '',
            'bankCode'      => $recipient['bank_code']      ?? '',
            'country'       => $data['destination_country'],
        ];
    }

    /**
     * Find a remittance order by YC payment ID from a webhook payload.
     */
    private function findOrderByYcId(array $payload): ?RemittanceOrder
    {
        $ycId = $payload['id'] ?? $payload['paymentId'] ?? null;

        if (!$ycId) {
            Log::warning('RemittanceService: webhook missing payment ID', $payload);
            return null;
        }

        $order = RemittanceOrder::on('core')
            ->where('yc_payment_id', $ycId)
            ->with('transaction')
            ->first();

        if (!$order) {
            Log::warning('RemittanceService: no order found for YC ID', ['yc_payment_id' => $ycId]);
        }

        return $order;
    }
}
