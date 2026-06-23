<?php

namespace App\Modules\Conversion\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Fetches live exchange rates from ExchangeRate-API.
 *
 * Rates are cached in Redis for 1 hour to minimise API usage.
 * Falls back to hardcoded approximate rates if the API is unreachable.
 */
class ExchangeRateService
{
    /** Cache TTL in seconds (1 hour) */
    private const CACHE_TTL = 3600;

    /**
     * Fallback rates used when the API is unreachable.
     * Keyed as "{FROM}_{TO}".
     */
    private array $fallbackRates = [
        'NGN_KES'  => 0.085,
        'NGN_GHC'  => 0.0094,
        'NGN_USDT' => 0.00065,
        'NGN_USDC' => 0.00065,
        'NGN_USD'  => 0.00061,   // ~1640 NGN per USD
        'KES_NGN'  => 11.76,
        'GHC_NGN'  => 106.38,
        'USDT_NGN' => 1538.46,
        'USDC_NGN' => 1538.46,
        'USD_NGN'  => 1640.00,
        'KES_GHC'  => 0.11,
        'GHC_KES'  => 9.0,
    ];

    /**
     * Get the exchange rate between two currencies.
     * Results are cached in Redis for 1 hour.
     *
     * @param  string $from  Source currency code (e.g. 'NGN')
     * @param  string $to    Target currency code (e.g. 'KES')
     * @return float         Units of $to for 1 unit of $from
     */
    public function getRate(string $from, string $to): float
    {
        $from = strtoupper($from);
        $to   = strtoupper($to);

        if ($from === $to) {
            return 1.0;
        }

        $cacheKey = "conversion_rates:{$from}_{$to}";

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($from, $to) {
            return $this->fetchFromApi($from, $to);
        });
    }

    /**
     * Fetch rate from ExchangeRate-API.
     * Falls back to hardcoded rate on failure.
     *
     * @param  string $from
     * @param  string $to
     * @return float
     */
    private function fetchFromApi(string $from, string $to): float
    {
        $apiKey  = config('services.exchangerate.api_key');
        $baseUrl = config('services.exchangerate.base_url', 'https://v6.exchangerate-api.com/v6');

        try {
            $response = Http::timeout(5)->get("{$baseUrl}/{$apiKey}/pair/{$from}/{$to}");

            if ($response->successful()) {
                $rate = $response->json('conversion_rate');
                if ($rate && $rate > 0) {
                    return (float) $rate;
                }
            }

            Log::warning("ExchangeRate-API returned non-successful response for {$from}/{$to}", [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
        } catch (\Throwable $e) {
            Log::error("ExchangeRate-API request failed for {$from}/{$to}: " . $e->getMessage());
        }

        // Graceful fallback
        return $this->fallbackRates["{$from}_{$to}"] ?? 1.0;
    }

    /**
     * Bust the cached rate for a currency pair.
     * Useful after rate anomalies are detected.
     *
     * @param  string $from
     * @param  string $to
     * @return void
     */
    public function bustCache(string $from, string $to): void
    {
        Cache::forget("conversion_rates:{$from}_{$to}");
    }
}
