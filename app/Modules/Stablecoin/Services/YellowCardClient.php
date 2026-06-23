<?php

namespace App\Modules\Stablecoin\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Yellow Card API v2 client.
 *
 * Wraps all 7 endpoint groups:
 * 1. Discovery   2. RFQ   3. Collections   4. Payments
 * 5. Settlement  6. Custody/Vault  7. Webhooks
 *
 * All requests are signed with X-YC-Timestamp + X-YC-Signature (HMAC-SHA256).
 * Falls back to mock responses when the base URL is not configured.
 */
class YellowCardClient
{
    private string $baseUrl;
    private string $apiKey;
    private string $secret;

    public function __construct()
    {
        $config = config('services.yellowcard', []);
        $this->baseUrl = rtrim($config['base_url'] ?? $config['url'] ?? '', '/');
        $this->apiKey  = $config['api_key'] ?? '';
        $this->secret  = $config['secret_key']  ?? '';

        // Force mock mode if explicitly requested or true by default in dev
        if (filter_var($config['mock'] ?? env('YELLOWCARD_MOCK', true), FILTER_VALIDATE_BOOLEAN)) {
            $this->baseUrl = '';
            Log::info("YellowCardClient initialized in MOCK mode.");
        }
    }

    // ─── 1. Discovery ──────────────────────────────────────

    /** GET /business/channels — available payout & collection rails. Optionally filter by country. */
    public function getChannels(array $params = []): array
    {
        return $this->get('/business/channels', $params);
    }

    /** GET /business/channels/crypto — supported crypto rails. */
    public function getCryptoChannels(): array
    {
        return $this->get('/business/channels/crypto');
    }

    /** GET /business/networks — supported blockchain networks. */
    public function getNetworks(): array
    {
        return $this->get('/business/networks');
    }

    /** GET /business/rates — FX + crypto price data. Cache ≤30s. Optionally filter by currency. */
    public function getRates(array $params = []): array
    {
        return $this->get('/business/rates', $params);
    }

    /** POST /business/details/bank — resolve & validate bank account. */
    public function resolveBankAccount(string $bankCode, string $accountNumber, string $country = 'NG'): array
    {
        return $this->post('/business/details/bank', [
            'bankCode'      => $bankCode,
            'accountNumber' => $accountNumber,
            'country'       => $country,
        ]);
    }

    // ─── 2. RFQ (Quote Engine) ─────────────────────────────

    /** POST /custody/rfq — create conversion quote. */
    public function createRfq(array $payload): array
    {
        return $this->post('/custody/rfq', $payload);
    }

    /** GET /custody/rfq/{id} — retrieve quote. */
    public function getRfq(string $rfqId): array
    {
        return $this->get("/custody/rfq/{$rfqId}");
    }

    /** POST /custody/rfq/{id}/accept — lock and execute quote. */
    public function acceptRfq(string $rfqId): array
    {
        return $this->post("/custody/rfq/{$rfqId}/accept");
    }

    // ─── 3. Collections (Pay-in) ───────────────────────────

    /** POST /business/collections — create collection request. */
    public function createCollection(array $payload): array
    {
        return $this->post('/business/collections', $payload);
    }

    /** POST /business/collections/{id}/accept */
    public function acceptCollection(string $id): void
    {
        $this->post("/business/collections/{$id}/accept");
    }

    /** POST /business/collections/{id}/deny */
    public function denyCollection(string $id, string $reason): void
    {
        $this->post("/business/collections/{$id}/deny", ['reason' => $reason]);
    }

    /** POST /business/collections/{id}/cancel */
    public function cancelCollection(string $id): void
    {
        $this->post("/business/collections/{$id}/cancel");
    }

    /** POST /business/collections/{id}/refund */
    public function refundCollection(string $id): void
    {
        $this->post("/business/collections/{$id}/refund");
    }

    /** GET /business/collections/{id} */
    public function getCollection(string $id): array
    {
        return $this->get("/business/collections/{$id}");
    }

    /** GET /business/collections */
    public function listCollections(array $filters = []): array
    {
        return $this->get('/business/collections', $filters);
    }

    // ─── 4. Payments (Payout) ──────────────────────────────

    /** POST /business/payments — create payout request. */
    public function createPayment(array $payload): array
    {
        return $this->post('/business/payments', $payload);
    }

    /** POST /business/payments/{id}/accept */
    public function acceptPayment(string $id): void
    {
        $this->post("/business/payments/{$id}/accept");
    }

    /** POST /business/payments/{id}/deny */
    public function denyPayment(string $id, string $reason): void
    {
        $this->post("/business/payments/{$id}/deny", ['reason' => $reason]);
    }

    /** GET /business/payments/{id} */
    public function getPayment(string $id): array
    {
        return $this->get("/business/payments/{$id}");
    }

    /** GET /business/payments */
    public function listPayments(array $filters = []): array
    {
        return $this->get('/business/payments', $filters);
    }

    // ─── 5. Settlement (Treasury) ──────────────────────────

    /** POST /business/settlement — withdraw treasury balance. */
    public function createSettlement(array $payload): array
    {
        return $this->post('/business/settlement', $payload);
    }

    /** GET /business/settlement/{id} */
    public function getSettlement(string $id): array
    {
        return $this->get("/business/settlement/{$id}");
    }

    /** GET /business/settlement */
    public function listSettlements(array $filters = []): array
    {
        return $this->get('/business/settlement', $filters);
    }

    // ─── 6. Custody / Vault ────────────────────────────────

    /** POST /custody/vaults — create wallet container. */
    public function createVault(array $payload): array
    {
        return $this->post('/custody/vaults', $payload);
    }

    /** GET /custody/vaults/{id} */
    public function getVault(string $id): array
    {
        return $this->get("/custody/vaults/{$id}");
    }

    /** GET /custody/vaults */
    public function listVaults(): array
    {
        return $this->get('/custody/vaults');
    }

    /** GET /custody/assets/config — asset configuration. */
    public function getAssetConfig(): array
    {
        return $this->get('/custody/assets/config');
    }

    /** POST /custody/addresses — generate deposit address for a vault. */
    public function generateAddress(string $vaultId, string $network): array
    {
        return $this->post('/custody/addresses', [
            'vaultId' => $vaultId,
            'network' => $network,
        ]);
    }

    /** POST /custody/sends/fee — estimate send fee. */
    public function estimateSendFee(array $payload): array
    {
        return $this->post('/custody/sends/fee', $payload);
    }

    /** POST /custody/sends — send crypto. */
    public function sendCrypto(array $payload): array
    {
        return $this->post('/custody/sends', $payload);
    }

    /** GET /custody/sends/{id} */
    public function getSend(string $id): array
    {
        return $this->get("/custody/sends/{$id}");
    }

    /** POST /custody/sub-wallets — create fiat sub-wallet. */
    public function createSubWallet(array $payload): array
    {
        return $this->post('/custody/sub-wallets', $payload);
    }

    /** GET /custody/sub-wallets/{id} */
    public function getSubWallet(string $id): array
    {
        return $this->get("/custody/sub-wallets/{$id}");
    }

    // ─── 7. Webhook Management ─────────────────────────────

    /** POST /business/webhooks — register a webhook URL. */
    public function registerWebhook(string $url, array $events): array
    {
        return $this->post('/business/webhooks', [
            'url'    => $url,
            'events' => $events,
        ]);
    }

    /** PUT /business/webhooks/{id} */
    public function updateWebhook(string $id, array $data): array
    {
        return $this->put("/business/webhooks/{$id}", $data);
    }

    /** DELETE /business/webhooks/{id} */
    public function deleteWebhook(string $id): void
    {
        $this->delete("/business/webhooks/{$id}");
    }

    /** GET /business/webhooks */
    public function listWebhooks(): array
    {
        return $this->get('/business/webhooks');
    }

    // ─── HTTP Transport ────────────────────────────────────

    /**
     * Build signed headers for a Yellow Card v2 request.
     * Auth format: YcHmacV1 {apiKey}:{signature}
     * Signature:   base64(hmac-sha256(timestamp + METHOD + path + bodyHash, secret))
     *
     * @param  string $method  HTTP verb (GET, POST, PUT, DELETE)
     * @param  string $path    URL path (e.g. '/business/channels')
     * @param  string $body    Request body JSON (empty string for GET)
     * @return array
     */
    private function signedHeaders(string $method = 'GET', string $path = '', string $body = ''): array
    {
        $timestamp = now()->toIso8601String();
        $bodyHash  = $body ? base64_encode(hash('sha256', $body, true)) : '';
        $message   = $timestamp . strtoupper($method) . $path . $bodyHash;
        $signature = base64_encode(hash_hmac('sha256', $message, $this->secret, true));

        return [
            'X-YC-Timestamp' => $timestamp,
            'X-YC-Signature' => $signature,
            'Authorization'  => "YcHmacV1 {$this->apiKey}:{$signature}",
            'Content-Type'   => 'application/json',
        ];
    }

    /**
     * Perform a GET request.
     */
    private function get(string $endpoint, array $query = []): array
    {
        if (empty($this->baseUrl)) {
            Log::info("YellowCard URL not configured. Mocking GET {$endpoint}");
            return $this->mock('get', $endpoint, $query);
        }

        $response = Http::withHeaders($this->signedHeaders('GET', $endpoint))
            ->retry(2, 200)
            ->get("{$this->baseUrl}{$endpoint}", $query);

        return $response->json() ?? [];
    }

    /**
     * Perform a POST request.
     */
    private function post(string $endpoint, array $data = []): array
    {
        if (empty($this->baseUrl)) {
            Log::info("YellowCard URL not configured. Mocking POST {$endpoint}");
            return $this->mock('post', $endpoint, $data);
        }

        $body = json_encode($data);

        $response = Http::withHeaders($this->signedHeaders('POST', $endpoint, $body))
            ->retry(2, 200)
            ->post("{$this->baseUrl}{$endpoint}", $data);

        return $response->json() ?? [];
    }

    /**
     * Perform a PUT request.
     */
    private function put(string $endpoint, array $data = []): array
    {
        if (empty($this->baseUrl)) {
            return $this->mock('put', $endpoint, $data);
        }

        $body = json_encode($data);

        return Http::withHeaders($this->signedHeaders('PUT', $endpoint, $body))
            ->retry(2, 200)
            ->put("{$this->baseUrl}{$endpoint}", $data)
            ->json() ?? [];
    }

    /**
     * Perform a DELETE request.
     */
    private function delete(string $endpoint): void
    {
        if (empty($this->baseUrl)) {
            return;
        }

        Http::withHeaders($this->signedHeaders('DELETE', $endpoint))
            ->delete("{$this->baseUrl}{$endpoint}");
    }

    /**
     * Comprehensive mock responses for development/testing when YC URL is not configured.
     *
     * Covers all flows:
     * - Channels (bank + mobile money per country)
     * - Rates (NGN, KES, UGX, TZS, ZAR, XAF, XOF, ZMW, BWP, MWK, CDF)
     * - Collections (submit, accept, deny, cancel, refund, lookup, list)
     * - Payments (submit, accept, deny, lookup, list)
     * - RFQ (create, get, accept)
     * - Custody: vaults, addresses, sends, sub-wallets, asset config
     * - Settlement (create, get, list)
     * - Webhooks (create, update, delete, list)
     */
    private function mock(string $method, string $endpoint, array $data = []): array
    {
        $mockId    = 'YC-MOCK-' . uniqid();
        $now       = now()->toIso8601String();
        $expires   = now()->addMinutes(10)->toIso8601String();

        // ── 1. Channels ────────────────────────────────────────────────
        // GET /business/channels or /business/channels/crypto
        if (str_contains($endpoint, '/business/channels/crypto')) {
            return [
                'channels' => [
                    ['id' => 'crypto-usdc-eth', 'type' => 'crypto', 'currency' => 'USDC', 'network' => 'ethereum', 'status' => 'active'],
                    ['id' => 'crypto-usdc-sol', 'type' => 'crypto', 'currency' => 'USDC', 'network' => 'solana',   'status' => 'active'],
                    ['id' => 'crypto-usdt-trc', 'type' => 'crypto', 'currency' => 'USDT', 'network' => 'tron',     'status' => 'active'],
                ],
            ];
        }

        if (str_contains($endpoint, '/business/channels')) {
            $country  = $data['country'] ?? 'NG';
            $channels = $this->mockChannelsForCountry($country, $mockId);
            return ['channels' => $channels];
        }

        // ── 2. Networks ────────────────────────────────────────────────
        if (str_contains($endpoint, '/business/networks')) {
            return [
                'networks' => [
                    ['id' => 'ethereum', 'name' => 'Ethereum',    'status' => 'active'],
                    ['id' => 'solana',   'name' => 'Solana',      'status' => 'active'],
                    ['id' => 'tron',     'name' => 'Tron (TRC20)','status' => 'active'],
                    ['id' => 'polygon',  'name' => 'Polygon',     'status' => 'active'],
                ],
            ];
        }

        // ── 3. Rates ───────────────────────────────────────────────────
        // GET /business/rates
        if (str_contains($endpoint, '/business/rates')) {
            return [
                'rates' => [
                    ['currency' => 'NGN', 'buy' => 1.00,    'sell' => 1.00,    'usdRate' => 1640.00],
                    ['currency' => 'KES', 'buy' => 133.50,  'sell' => 131.00,  'usdRate' => 132.00],
                    ['currency' => 'UGX', 'buy' => 3720.00, 'sell' => 3680.00, 'usdRate' => 3700.00],
                    ['currency' => 'TZS', 'buy' => 2700.00, 'sell' => 2660.00, 'usdRate' => 2680.00],
                    ['currency' => 'ZAR', 'buy' => 18.60,   'sell' => 18.20,   'usdRate' => 18.40],
                    ['currency' => 'ZMW', 'buy' => 27.80,   'sell' => 27.40,   'usdRate' => 27.60],
                    ['currency' => 'XAF', 'buy' => 620.00,  'sell' => 610.00,  'usdRate' => 615.00],
                    ['currency' => 'XOF', 'buy' => 620.00,  'sell' => 610.00,  'usdRate' => 615.00],
                    ['currency' => 'BWP', 'buy' => 13.70,   'sell' => 13.50,   'usdRate' => 13.60],
                    ['currency' => 'MWK', 'buy' => 1720.00, 'sell' => 1700.00, 'usdRate' => 1710.00],
                    ['currency' => 'CDF', 'buy' => 2820.00, 'sell' => 2780.00, 'usdRate' => 2800.00],
                ],
            ];
        }

        // ── 4. Bank Account Resolve ────────────────────────────────────
        if (str_contains($endpoint, '/business/details/bank')) {
            return [
                'accountName'   => 'MOCK ACCOUNT HOLDER',
                'accountNumber' => $data['accountNumber'] ?? '0000000000',
                'bankCode'      => $data['bankCode']      ?? '999',
                'bankName'      => 'Mock Bank Nigeria',
                'country'       => $data['country']       ?? 'NG',
                'status'        => 'verified',
            ];
        }

        // ── 5. Collections ─────────────────────────────────────────────
        // /accept
        if (str_contains($endpoint, '/business/collections') && str_ends_with($endpoint, '/accept')) {
            return ['id' => $mockId, 'status' => 'processing', 'message' => 'Collection accepted', 'acceptedAt' => $now];
        }

        // /deny
        if (str_contains($endpoint, '/business/collections') && str_ends_with($endpoint, '/deny')) {
            return ['id' => $mockId, 'status' => 'denied', 'reason' => $data['reason'] ?? 'Denied', 'deniedAt' => $now];
        }

        // /cancel
        if (str_contains($endpoint, '/business/collections') && str_ends_with($endpoint, '/cancel')) {
            return ['id' => $mockId, 'status' => 'cancelled', 'cancelledAt' => $now];
        }

        // /refund
        if (str_contains($endpoint, '/business/collections') && str_ends_with($endpoint, '/refund')) {
            return ['id' => $mockId, 'status' => 'refunded', 'refundedAt' => $now];
        }

        // GET /business/collections (list)
        if ($method === 'get' && str_contains($endpoint, '/business/collections') && !str_contains($endpoint, 'YC-')) {
            return [
                'data'       => [
                    $this->mockCollectionObject($mockId . '-A', 'complete', $now),
                    $this->mockCollectionObject($mockId . '-B', 'pending',  $now),
                ],
                'pagination' => ['total' => 2, 'page' => 1, 'perPage' => 10],
            ];
        }

        // GET /business/collections/{id} or POST /business/collections (submit)
        if (str_contains($endpoint, '/business/collections')) {
            $channelId = $data['channelId'] ?? 'mock-ng-bank';
            $localAmt  = $data['localAmount'] ?? ($data['amount'] ?? 10000) * 1640;
            return $this->mockCollectionObject($mockId, 'pending', $now, $localAmt, $channelId, $expires);
        }

        // ── 6. Payments ────────────────────────────────────────────────
        // /accept
        if (str_contains($endpoint, '/business/payments') && str_ends_with($endpoint, '/accept')) {
            return ['id' => $mockId, 'status' => 'processing', 'message' => 'Payment accepted and processing', 'acceptedAt' => $now];
        }

        // /deny
        if (str_contains($endpoint, '/business/payments') && str_ends_with($endpoint, '/deny')) {
            return ['id' => $mockId, 'status' => 'denied', 'reason' => $data['reason'] ?? 'Denied by partner', 'deniedAt' => $now];
        }

        // GET /business/payments (list)
        if ($method === 'get' && str_contains($endpoint, '/business/payments') && !str_contains($endpoint, 'YC-')) {
            return [
                'data'       => [
                    $this->mockPaymentObject($mockId . '-A', 'complete', $now),
                    $this->mockPaymentObject($mockId . '-B', 'pending',  $now),
                ],
                'pagination' => ['total' => 2, 'page' => 1, 'perPage' => 10],
            ];
        }

        // GET /business/payments/{id} or POST /business/payments (submit)
        if (str_contains($endpoint, '/business/payments')) {
            $localAmt = $data['localAmount'] ?? (($data['amount'] ?? 10) * 132.00); // default KES rate
            return $this->mockPaymentObject($mockId, 'pending', $now, $localAmt, $expires);
        }

        // ── 7. Settlement ──────────────────────────────────────────────
        if (str_contains($endpoint, '/business/settlement')) {
            return [
                'id'          => $mockId,
                'status'      => 'complete',
                'amount'      => $data['amount'] ?? 100.00,
                'currency'    => 'USDC',
                'walletAddress' => $data['walletAddress'] ?? '0xMOCK_SETTLE_' . substr(md5($mockId), 0, 10),
                'createdAt'   => $now,
                'settledAt'   => now()->addMinutes(5)->toIso8601String(),
            ];
        }

        // ── 8. Webhooks ────────────────────────────────────────────────
        if (str_contains($endpoint, '/business/webhooks')) {
            return [
                'id'        => $mockId,
                'url'       => $data['url'] ?? 'https://blocpoint.test/webhooks/yellowcard',
                'state'     => $data['state'] ?? 'ALL',
                'active'    => true,
                'createdAt' => $now,
            ];
        }

        // ── 9. RFQ ────────────────────────────────────────────────────
        if (str_contains($endpoint, '/custody/rfq') && str_ends_with($endpoint, '/accept')) {
            return ['id' => $mockId, 'status' => 'accepted', 'rate' => 1640.00, 'acceptedAt' => $now];
        }
        if (str_contains($endpoint, '/custody/rfq')) {
            return [
                'id'         => $mockId,
                'status'     => 'active',
                'rate'       => 1640.00,
                'crypto'     => $data['crypto'] ?? 'USDC',
                'fiat'       => $data['fiat']   ?? 'NGN',
                'fiatAmount' => $data['amount'] ?? 10000,
                'cryptoAmount' => round(($data['amount'] ?? 10000) / 1640, 6),
                'expires_at' => $expires,
            ];
        }

        // ── 10. Custody: Vaults ────────────────────────────────────────
        if (str_contains($endpoint, '/custody/vaults') && $method === 'post') {
            return [
                'id'        => $mockId,
                'name'      => $data['name'] ?? 'Mock Vault',
                'type'      => $data['type'] ?? 'multi-asset',
                'status'    => 'active',
                'createdAt' => $now,
            ];
        }
        if (str_contains($endpoint, '/custody/vaults')) {
            return [
                'id'     => $mockId,
                'name'   => 'BlocPoint Primary Vault',
                'type'   => 'multi-asset',
                'status' => 'active',
                'assets' => [
                    ['currency' => 'USDC', 'balance' => 500.00, 'network' => 'ethereum'],
                    ['currency' => 'USDT', 'balance' => 250.00, 'network' => 'tron'],
                ],
                'createdAt' => $now,
            ];
        }

        // ── 11. Custody: Addresses ────────────────────────────────────
        if (str_contains($endpoint, '/custody/addresses')) {
            return [
                'address'   => '0xMOCK' . strtoupper(substr(md5($mockId), 0, 20)),
                'network'   => $data['network'] ?? 'ethereum',
                'currency'  => 'USDC',
                'vaultId'   => $data['vaultId'] ?? 'mock-vault-001',
                'createdAt' => $now,
            ];
        }

        // ── 12. Custody: Asset Config ──────────────────────────────────
        if (str_contains($endpoint, '/custody/assets/config')) {
            return [
                'assets' => [
                    ['currency' => 'USDC', 'networks' => ['ethereum', 'solana', 'polygon'], 'minDeposit' => 1.00],
                    ['currency' => 'USDT', 'networks' => ['ethereum', 'tron'],              'minDeposit' => 1.00],
                    ['currency' => 'BTC',  'networks' => ['bitcoin'],                       'minDeposit' => 0.00005],
                    ['currency' => 'ETH',  'networks' => ['ethereum'],                      'minDeposit' => 0.001],
                ],
            ];
        }

        // ── 13. Custody: Sends ─────────────────────────────────────────
        if (str_contains($endpoint, '/custody/sends/fee')) {
            return ['fee' => 0.5, 'currency' => 'USDC', 'network' => $data['network'] ?? 'ethereum'];
        }
        if (str_contains($endpoint, '/custody/sends')) {
            return [
                'id'         => $mockId,
                'status'     => 'processing',
                'txHash'     => '0xMOCKTXHASH' . strtoupper(substr(md5($mockId), 0, 16)),
                'amount'     => $data['amount'] ?? 10.00,
                'currency'   => $data['currency'] ?? 'USDC',
                'network'    => $data['network']  ?? 'ethereum',
                'toAddress'  => $data['toAddress'] ?? '0xRECIPIENT',
                'createdAt'  => $now,
            ];
        }

        // ── 14. Custody: Sub-Wallets ───────────────────────────────────
        if (str_contains($endpoint, '/custody/sub-wallets') && $method === 'post') {
            return [
                'id'        => $mockId,
                'currency'  => $data['currency'] ?? 'NGN',
                'country'   => $data['country']  ?? 'NG',
                'balance'   => 0.00,
                'status'    => 'active',
                'createdAt' => $now,
            ];
        }
        if (str_contains($endpoint, '/custody/sub-wallets')) {
            return [
                'id'       => $mockId,
                'currency' => 'NGN',
                'country'  => 'NG',
                'balance'  => 50000.00,
                'status'   => 'active',
            ];
        }

        // ── Fallback ───────────────────────────────────────────────────
        return ['id' => $mockId, 'status' => 'success', 'message' => "Mock response for {$method} {$endpoint}"];
    }

    /**
     * Build mock channel objects for a given destination country.
     * Returns both bank transfer and mobile money channels where applicable.
     */
    private function mockChannelsForCountry(string $country, string $mockId): array
    {
        $channelMap = [
            'NG' => [
                ['id' => 'ng-bank-001', 'name' => 'Nigeria Bank Transfer', 'type' => 'bank_transfer',  'currency' => 'NGN', 'country' => 'NG', 'status' => 'active', 'widgetStatus' => 'active'],
            ],
            'KE' => [
                ['id' => 'ke-bank-001', 'name' => 'Kenya Bank Transfer',   'type' => 'bank_transfer',  'currency' => 'KES', 'country' => 'KE', 'status' => 'active', 'widgetStatus' => 'active'],
                ['id' => 'ke-momo-001', 'name' => 'M-Pesa Kenya',          'type' => 'mobile_money',   'currency' => 'KES', 'country' => 'KE', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'MPESA'],
            ],
            'UG' => [
                ['id' => 'ug-bank-001', 'name' => 'Uganda Bank Transfer',  'type' => 'bank_transfer',  'currency' => 'UGX', 'country' => 'UG', 'status' => 'active', 'widgetStatus' => 'active'],
                ['id' => 'ug-momo-001', 'name' => 'MTN Uganda MoMo',       'type' => 'mobile_money',   'currency' => 'UGX', 'country' => 'UG', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'MTN'],
            ],
            'TZ' => [
                ['id' => 'tz-bank-001', 'name' => 'Tanzania Bank Transfer','type' => 'bank_transfer',  'currency' => 'TZS', 'country' => 'TZ', 'status' => 'active', 'widgetStatus' => 'active'],
                ['id' => 'tz-momo-001', 'name' => 'Vodacom M-Pesa TZ',     'type' => 'mobile_money',   'currency' => 'TZS', 'country' => 'TZ', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'MPESA'],
            ],
            'ZA' => [
                ['id' => 'za-bank-001', 'name' => 'South Africa Bank EFT', 'type' => 'bank_transfer',  'currency' => 'ZAR', 'country' => 'ZA', 'status' => 'active', 'widgetStatus' => 'active'],
            ],
            'ZM' => [
                ['id' => 'zm-bank-001', 'name' => 'Zambia Bank Transfer',  'type' => 'bank_transfer',  'currency' => 'ZMW', 'country' => 'ZM', 'status' => 'active', 'widgetStatus' => 'active'],
                ['id' => 'zm-momo-001', 'name' => 'MTN Zambia MoMo',       'type' => 'mobile_money',   'currency' => 'ZMW', 'country' => 'ZM', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'MTN'],
            ],
            'CM' => [
                ['id' => 'cm-momo-001', 'name' => 'MTN Cameroon MoMo',     'type' => 'mobile_money',   'currency' => 'XAF', 'country' => 'CM', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'MTN'],
                ['id' => 'cm-momo-002', 'name' => 'Orange Cameroon MoMo',  'type' => 'mobile_money',   'currency' => 'XAF', 'country' => 'CM', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'ORANGE'],
            ],
            'CI' => [
                ['id' => 'ci-momo-001', 'name' => 'MTN Ivory Coast MoMo',  'type' => 'mobile_money',   'currency' => 'XOF', 'country' => 'CI', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'MTN'],
                ['id' => 'ci-momo-002', 'name' => 'Orange CI MoMo',        'type' => 'mobile_money',   'currency' => 'XOF', 'country' => 'CI', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'ORANGE'],
            ],
            'SN' => [
                ['id' => 'sn-bank-001', 'name' => 'Senegal Bank Transfer', 'type' => 'bank_transfer',  'currency' => 'XOF', 'country' => 'SN', 'status' => 'active', 'widgetStatus' => 'active'],
                ['id' => 'sn-momo-001', 'name' => 'Orange Money Senegal',  'type' => 'mobile_money',   'currency' => 'XOF', 'country' => 'SN', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'ORANGE'],
            ],
            'ML' => [
                ['id' => 'ml-momo-001', 'name' => 'Orange Money Mali',     'type' => 'mobile_money',   'currency' => 'XOF', 'country' => 'ML', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'ORANGE'],
            ],
            'BJ' => [
                ['id' => 'bj-momo-001', 'name' => 'MTN Benin MoMo',        'type' => 'mobile_money',   'currency' => 'XOF', 'country' => 'BJ', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'MTN'],
            ],
            'TG' => [
                ['id' => 'tg-momo-001', 'name' => 'Togocel T-Money',       'type' => 'mobile_money',   'currency' => 'XOF', 'country' => 'TG', 'status' => 'active', 'widgetStatus' => 'inactive', 'network' => 'TMONEY'],
            ],
            'BF' => [
                ['id' => 'bf-momo-001', 'name' => 'Orange Money BF',       'type' => 'mobile_money',   'currency' => 'XOF', 'country' => 'BF', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'ORANGE'],
            ],
            'GA' => [
                ['id' => 'ga-bank-001', 'name' => 'Gabon Bank Transfer',   'type' => 'bank_transfer',  'currency' => 'XAF', 'country' => 'GA', 'status' => 'active', 'widgetStatus' => 'active'],
            ],
            'BW' => [
                ['id' => 'bw-bank-001', 'name' => 'Botswana Bank Transfer','type' => 'bank_transfer',  'currency' => 'BWP', 'country' => 'BW', 'status' => 'active', 'widgetStatus' => 'active'],
            ],
            'MW' => [
                ['id' => 'mw-momo-001', 'name' => 'Airtel Malawi MoMo',    'type' => 'mobile_money',   'currency' => 'MWK', 'country' => 'MW', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'AIRTEL'],
            ],
            'CD' => [
                ['id' => 'cd-momo-001', 'name' => 'Airtel Congo MoMo',     'type' => 'mobile_money',   'currency' => 'CDF', 'country' => 'CD', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'AIRTEL'],
            ],
            'CG' => [
                ['id' => 'cg-momo-001', 'name' => 'MTN Congo MoMo',        'type' => 'mobile_money',   'currency' => 'XAF', 'country' => 'CG', 'status' => 'active', 'widgetStatus' => 'active', 'network' => 'MTN'],
            ],
        ];

        return $channelMap[$country] ?? [
            ['id' => "mock-{$country}-bank-001", 'name' => "{$country} Bank Transfer", 'type' => 'bank_transfer', 'currency' => 'USD', 'country' => $country, 'status' => 'active', 'widgetStatus' => 'active'],
        ];
    }

    /**
     * Build a realistic mock collection object.
     */
    private function mockCollectionObject(
        string $id,
        string $status,
        string $now,
        float $localAmount = 10000.00,
        string $channelId  = 'ng-bank-001',
        string $expiresAt  = ''
    ): array {
        return [
            'id'             => $id,
            'sequenceId'     => 'SEQ-' . $id,
            'status'         => $status,
            'channelId'      => $channelId,
            'amount'         => round($localAmount / 1640, 2), // USD equiv
            'localAmount'    => $localAmount,
            'convertedAmount'=> $localAmount,
            'currency'       => 'NGN',
            'createdAt'      => $now,
            'expiresAt'      => $expiresAt ?: now()->addMinutes(10)->toIso8601String(),
            'bankInfo'       => [
                'bankName'      => 'Mock Settlement Bank',
                'accountName'   => 'YellowCard Nigeria Limited',
                'accountNumber' => '0' . random_int(100000000, 999999999),
                'bankCode'      => '999',
                'reference'     => strtoupper('BP-' . substr($id, -8)),
                'expiresAt'     => now()->addHours(2)->toIso8601String(),
            ],
        ];
    }

    /**
     * Build a realistic mock payment (disbursement) object.
     */
    private function mockPaymentObject(
        string $id,
        string $status,
        string $now,
        float $localAmount = 1320.00,
        string $expiresAt  = ''
    ): array {
        return [
            'id'             => $id,
            'sequenceId'     => 'SEQ-' . $id,
            'status'         => $status,
            'amount'         => round($localAmount / 132, 2), // USD equiv (KES default)
            'localAmount'    => $localAmount,
            'convertedAmount'=> $localAmount,
            'currency'       => 'KES',
            'reason'         => 'Family support',
            'createdAt'      => $now,
            'expiresAt'      => $expiresAt ?: now()->addMinutes(10)->toIso8601String(),
            'destination'    => [
                'accountNumber' => '0123456789',
                'bankCode'      => '087',
                'country'       => 'KE',
            ],
        ];
    }
}
