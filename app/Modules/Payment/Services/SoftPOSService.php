<?php

namespace App\Modules\Payment\Services;

use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Services\TransactionService;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Orchestrates SoftPOS (card) payments.
 *
 * The Kotlin SoftPOS service handles PCI MPoC compliant card processing.
 * This service manages the transaction lifecycle around it.
 */
class SoftPOSService
{
    public function __construct(
        protected TransactionService $transactionService,
        protected WalletService      $walletService
    ) {}

    /**
     * Process a SoftPOS card payment.
     * Creates a credit transaction — money flows INTO the agent's wallet.
     *
     * @param  string $agentId
     * @param  string $walletId
     * @param  array  $data  ['amount', 'fee', 'card_token', 'metadata']
     * @return Transaction
     */
    public function process(string $agentId, string $walletId, array $data): Transaction
    {
        return $this->transactionService->orchestrate(
            agentId:   $agentId,
            walletId:  $walletId,
            type:      Transaction::TYPE_PAYMENT,
            direction: Transaction::DIRECTION_CREDIT,
            amount:    (float) $data['amount'],
            fee:       (float) ($data['fee'] ?? 0),
            metadata:  array_merge($data['metadata'] ?? [], ['source' => 'softpos']),
            processor: function (Transaction $txn) use ($data) {
                return $this->callKotlinSoftPOS($txn, $data);
            }
        );
    }

    /**
     * Call the Kotlin SoftPOS Microservice.
     * If not configured, mocks a successful response.
     *
     * @param  Transaction $txn
     * @param  array       $data
     * @return array
     */
    protected function callKotlinSoftPOS(Transaction $txn, array $data): array
    {
        $config = config('services.softpos');

        if (empty($config['url'])) {
            Log::info('SoftPOS URL not configured. Mocking success.');
            return ['reference' => 'POS-' . uniqid(), 'status' => 'success'];
        }

        try {
            $response = Http::withHeaders(['X-Api-Key' => $config['api_key']])
                ->post($config['url'] . '/api/v1/payments/process', [
                    'amount'                => $data['amount'],
                    'currency'              => 'NGN',
                    'transaction_reference' => $txn->reference,
                    'card_data_token'       => $data['card_token'],
                ]);

            if (!$response->successful()) {
                throw new \Exception("SoftPOS Error: " . $response->body());
            }

            return ['reference' => $response->json('payment_id'), 'status' => 'success'];
        } catch (\Exception $e) {
            Log::error('SoftPOS Integration failure', ['error' => $e->getMessage()]);
            throw $e;
        }
    }
}
