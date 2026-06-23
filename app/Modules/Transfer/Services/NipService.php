<?php

namespace App\Modules\Transfer\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * NIP (Nigeria Inter-bank Payment) API client.
 *
 * Wraps name enquiry, transfer submission, and status polling.
 * Falls back to mock responses when the NIP URL is not configured.
 */
class NipService
{
    private string $baseUrl;
    private string $apiKey;
    private string $institutionCode;

    public function __construct()
    {
        $config = config('services.nip', []);
        $this->baseUrl         = $config['url'] ?? '';
        $this->apiKey          = $config['api_key'] ?? '';
        $this->institutionCode = $config['institution_code'] ?? '';
    }

    /**
     * Perform a name enquiry to validate a bank account.
     *
     * @param  string $bankCode       3-digit bank code (e.g. '058')
     * @param  string $accountNumber  10-digit account number
     * @return array  ['account_name' => string, 'bank_name' => string, 'account_number' => string]
     *
     * @throws \Exception If the NIP gateway returns a failure
     */
    public function nameEnquiry(string $bankCode, string $accountNumber): array
    {
        if (empty($this->baseUrl)) {
            Log::info('NIP URL not configured. Mocking name enquiry.');
            return [
                'account_name'   => 'MOCK ACCOUNT ' . substr($accountNumber, -4),
                'bank_name'      => 'Mock Bank',
                'account_number' => $accountNumber,
            ];
        }

        try {
            $response = Http::withHeaders(['X-Api-Key' => $this->apiKey])
                ->retry(3, 100)
                ->post("{$this->baseUrl}/name-enquiry", [
                    'bank_code'        => $bankCode,
                    'account_number'   => $accountNumber,
                    'institution_code' => $this->institutionCode,
                ]);

            if (!$response->successful()) {
                throw new \Exception("NIP name enquiry failed: " . $response->body());
            }

            return [
                'account_name'   => $response->json('account_name'),
                'bank_name'      => $response->json('bank_name'),
                'account_number' => $accountNumber,
            ];
        } catch (\Exception $e) {
            Log::error('NIP name enquiry error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Submit a transfer to the NIP gateway.
     *
     * @param  array  $payload  ['account_number', 'bank_code', 'amount', 'reference', 'narration']
     * @return array  ['session_id' => string, 'status' => string, 'raw_response' => array]
     *
     * @throws \Exception If the NIP gateway returns a failure
     */
    public function submitTransfer(array $payload): array
    {
        if (empty($this->baseUrl)) {
            Log::info('NIP URL not configured. Mocking transfer submission.');
            return [
                'session_id'   => 'NIP-' . uniqid(),
                'status'       => 'success',
                'raw_response' => ['mock' => true],
            ];
        }

        try {
            $response = Http::withHeaders(['X-Api-Key' => $this->apiKey])
                ->retry(3, 100)
                ->post("{$this->baseUrl}/transfer", [
                    'account_number'   => $payload['account_number'],
                    'bank_code'        => $payload['bank_code'],
                    'amount'           => $payload['amount'],
                    'reference'        => $payload['reference'],
                    'narration'        => $payload['narration'] ?? 'BlocPoint Transfer',
                    'institution_code' => $this->institutionCode,
                ]);

            if (!$response->successful()) {
                throw new \Exception("NIP transfer failed: " . $response->body());
            }

            return [
                'session_id'   => $response->json('session_id'),
                'status'       => 'success',
                'raw_response' => $response->json(),
            ];
        } catch (\Exception $e) {
            Log::error('NIP transfer error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Poll the NIP gateway for a transfer's current status.
     *
     * @param  string $sessionId  NIP session ID
     * @return string             'success' | 'pending' | 'failed'
     */
    public function getTransferStatus(string $sessionId): string
    {
        if (empty($this->baseUrl)) {
            return 'success';
        }

        try {
            $response = Http::withHeaders(['X-Api-Key' => $this->apiKey])
                ->retry(3, 100)
                ->get("{$this->baseUrl}/transfer/status/{$sessionId}");

            if (!$response->successful()) {
                return 'pending';
            }

            return $response->json('status', 'pending');
        } catch (\Exception $e) {
            Log::error('NIP status check error', ['session_id' => $sessionId, 'error' => $e->getMessage()]);
            return 'pending';
        }
    }
}
