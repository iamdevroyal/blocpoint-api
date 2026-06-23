<?php

namespace App\Modules\VirtualCard\Services;

use App\Modules\VirtualCard\Contracts\VirtualCardProviderInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Manages FX rate fetching and caching for virtual card funding calculations.
 *
 * Bridgecard rate is in coins/kobo — i.e. 74100 means ₦741.00 per $1.00 USD.
 * Rate is cached in Redis for configurable TTL (default 60 seconds) to respect
 * provider rate limits (once per minute max).
 */
class FxRateService
{
    private const CACHE_KEY = 'bridgecard_fx_rate_ngn_usd';

    public function __construct(
        protected VirtualCardProviderInterface $provider
    ) {}

    /**
     * Get the current NGN/USD FX rate in kobo per dollar.
     * Cached to avoid hitting provider rate limits (1 req/min max).
     *
     * @return int  Kobo per USD (e.g. 74100 = ₦741.00 per $1)
     */
    public function getNgnToUsdRate(): int
    {
        $ttl = config('virtualcard.fx_rate_cache_ttl', 60);

        return (int) Cache::remember(self::CACHE_KEY, $ttl, function () {
            Log::info('FxRateService: fetching fresh rate from provider');
            $data = $this->provider->getFxRate();
            return $data['NGN-USD'] ?? 154000; // fallback ₦1,540 per $1
        });
    }

    /**
     * Convert NGN amount (kobo) to USD cents.
     *
     * @param  int $ngnKobo   Amount in kobo (₦ × 100)
     * @return int            Amount in USD cents
     */
    public function convertNgnKoboToUsdCents(int $ngnKobo): int
    {
        $rate = $this->getNgnToUsdRate(); // kobo per dollar
        // rate is in kobo per 1 USD → 1 USD = $rate kobo
        // ngnKobo / rate = USD (dollars) → × 100 = cents
        return (int) round(($ngnKobo / $rate) * 100);
    }

    /**
     * Convert an NGN naira amount to USD cents.
     *
     * @param  float $ngnNaira  Amount in naira (e.g. 15500.00)
     * @return int              Amount in USD cents
     */
    public function convertNairaToUsdCents(float $ngnNaira): int
    {
        $ngnKobo = (int) round($ngnNaira * 100);
        return $this->convertNgnKoboToUsdCents($ngnKobo);
    }

    /**
     * Convert USD cents to NGN naira equivalent.
     *
     * @param  int $usdCents
     * @return float  Amount in NGN naira
     */
    public function convertUsdCentsToNaira(int $usdCents): float
    {
        $rate    = $this->getNgnToUsdRate(); // kobo per dollar
        $dollars = $usdCents / 100;
        return round($dollars * ($rate / 100), 2); // result in naira
    }

    /**
     * Get a display-friendly rate string.
     *
     * @return string  e.g. "₦1,541.00 per $1"
     */
    public function getDisplayRate(): string
    {
        $rate = $this->getNgnToUsdRate() / 100; // convert kobo to naira
        return '₦' . number_format($rate, 2) . ' per $1';
    }
}
