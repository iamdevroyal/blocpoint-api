<?php

namespace App\Modules\Payment\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client for the Kotlin SoftPOS microservice.
 *
 * Wraps intent creation, status polling, and cancellation.
 * Gracefully returns 'unavailable' when the SoftPOS service is down.
 */
class SoftPosClient
{
    private string $baseUrl;
    private string $apiKey;

    public function __construct()
    {
        $config = config('services.softpos', []);
        $this->baseUrl = $config['url'] ?? '';
        $this->apiKey  = $config['api_key'] ?? '';
    }

    /**
     * Create a payment intent on the SoftPOS service.
     *
     * @param  array  $data  ['amount', 'currency', 'reference', 'agent_id']
     * @return string Intent ID
     *
     * @throws \Exception If the SoftPOS service rejects the request
     */
    public function createIntent(array $data): string
    {
        if (empty($this->baseUrl)) {
            Log::info('SoftPOS URL not configured. Mocking intent creation.');
            return 'INTENT-' . uniqid();
        }

        try {
            $response = Http::withHeaders(['X-Api-Key' => $this->apiKey])
                ->retry(2, 200)
                ->post("{$this->baseUrl}/intents", $data);

            if (!$response->successful()) {
                throw new \Exception("SoftPOS create intent failed: " . $response->body());
            }

            return $response->json('intent_id');
        } catch (\Exception $e) {
            Log::error('SoftPOS createIntent error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Get the status of a payment intent.
     *
     * @param  string $intentId
     * @return array  ['status', 'card_scheme', 'last_four', 'auth_code', 'rrn', 'stan']
     */
    public function getIntentStatus(string $intentId): array
    {
        if (empty($this->baseUrl)) {
            return [
                'status'      => 'confirmed',
                'card_scheme' => 'visa',
                'last_four'   => '4242',
                'auth_code'   => 'AUTH' . rand(100, 999),
                'rrn'         => 'RRN' . rand(100000, 999999),
                'stan'        => (string) rand(100000, 999999),
            ];
        }

        try {
            $response = Http::withHeaders(['X-Api-Key' => $this->apiKey])
                ->get("{$this->baseUrl}/intents/{$intentId}");

            if (!$response->successful()) {
                return ['status' => 'unavailable'];
            }

            return $response->json();
        } catch (\Exception $e) {
            Log::error('SoftPOS getIntentStatus error', ['intent_id' => $intentId, 'error' => $e->getMessage()]);
            return ['status' => 'unavailable'];
        }
    }

    /**
     * Cancel a payment intent.
     *
     * @param  string $intentId
     * @return bool
     */
    public function cancelIntent(string $intentId): bool
    {
        if (empty($this->baseUrl)) {
            return true;
        }

        try {
            $response = Http::withHeaders(['X-Api-Key' => $this->apiKey])
                ->delete("{$this->baseUrl}/intents/{$intentId}");

            return $response->successful();
        } catch (\Exception $e) {
            Log::error('SoftPOS cancelIntent error', ['intent_id' => $intentId, 'error' => $e->getMessage()]);
            return false;
        }
    }
}
