<?php

namespace App\Modules\Compliance\Services;

/**
 * EmtlCalculator — Applies the EMTL (Electronic Money Transfer Levy).
 *
 * Per CBN/FIRS regulation, an EMTL of ₦50 applies to any electronic
 * transfer of ₦10,000 or more. It is a flat fee, applied once per
 * qualifying transfer event — NOT a percentage of the amount.
 *
 * References:
 *   - CBN EMTL Circular March 2022
 *   - Finance Act 2020 §36
 */
class EmtlCalculator
{
    /** @var float Flat EMTL levy in NGN */
    public const LEVY = 50.00;

    /** @var float Minimum transfer principal that triggers EMTL */
    public const THRESHOLD = 10_000.00;

    /**
     * Product types eligible for EMTL.
     *
     * EMTL applies to electronic fund transfers only — not to purchases,
     * top-ups, or bill payments.
     *
     * @var array<string>
     */
    protected const ELIGIBLE_PRODUCT_TYPES = [
        'wallet_transfer',
        'remittance',
    ];

    /**
     * Determine if EMTL applies to this transaction.
     *
     * Conditions:
     *  1. Product type must be an eligible electronic transfer
     *  2. Transfer principal must be >= ₦10,000
     *
     * @param  string  $productType
     * @param  float   $principal   Transfer amount in NGN (not fee)
     * @return bool
     */
    public function applies(string $productType, float $principal): bool
    {
        return in_array($productType, self::ELIGIBLE_PRODUCT_TYPES, true)
            && $principal >= self::THRESHOLD;
    }

    /**
     * Return the flat EMTL levy amount.
     *
     * Always returns ₦50 — this is a flat fee, not a percentage.
     *
     * @return float
     */
    public function calculate(): float
    {
        return self::LEVY;
    }
}
