<?php

namespace App\Modules\Compliance\Services;

/**
 * VatCalculator — Computes VAT (7.5%) on service fees.
 *
 * VAT applies only to the service fee component of a transaction,
 * never to the principal/transfer amount. This matches how Nigerian
 * fintechs handle fee-level taxation.
 *
 * Example:
 *   transfer amount = ₦3,500 → NOT taxable
 *   service fee     = ₦20    → VAT = ₦20 × 0.075 = ₦1.50
 */
class VatCalculator
{
    /** @var float Nigerian VAT rate (2026) */
    public const RATE = 0.075;

    /**
     * Product types for which VAT on fees is applicable.
     *
     * @var array<string>
     */
    protected const TAXABLE_PRODUCT_TYPES = [
        'wallet_transfer',
        'card_creation',
        'card_funding',
        'gift_card_purchase',
        'stablecoin_buy',
        'stablecoin_sell',
        'airtime_purchase',
        'data_purchase',
        'tv_subscription',
        'remittance',
        'bill_payment',
    ];

    /**
     * Determine if VAT applies to the given product type and fee.
     *
     * VAT does not apply if the fee is zero or the product is not
     * in the taxable product-type list.
     *
     * @param  string  $productType
     * @param  float   $fee
     * @return bool
     */
    public function applies(string $productType, float $fee): bool
    {
        return $fee > 0 && in_array($productType, self::TAXABLE_PRODUCT_TYPES, true);
    }

    /**
     * Calculate VAT on a service fee.
     *
     * Returns the VAT amount in NGN, rounded to 2 decimal places.
     *
     * @param  float  $fee  The service fee in NGN
     * @return float  e.g. 1.50 for a ₦20 fee
     */
    public function calculate(float $fee): float
    {
        return round($fee * self::RATE, 2);
    }

    /**
     * Get the effective VAT rate as a decimal (e.g. 0.075).
     *
     * @return float
     */
    public function getRate(): float
    {
        return self::RATE;
    }
}
