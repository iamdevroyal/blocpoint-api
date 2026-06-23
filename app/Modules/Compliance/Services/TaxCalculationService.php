<?php

namespace App\Modules\Compliance\Services;

use InvalidArgumentException;

/**
 * TaxCalculationService — Calculates tax amounts based on Nigerian tax law.
 *
 * Tax rates are defined as constants and applied per income type.
 * All rates are expressed as decimal fractions (0.05 = 5%).
 */
class TaxCalculationService
{
    /**
     * Valid income types.
     *
     * @var array<string>
     */
    public const INCOME_TYPES = [
        'commission',
        'gift_card_margin',
        'stablecoin_profit',
        'other_income',
    ];

    /**
     * Tax rates based on Nigerian tax law (2026).
     * Key: income type | Value: decimal rate
     *
     * @var array<string, float>
     */
    protected const RATES = [
        'commission'         => 0.05,  // 5% Business Income Tax
        'gift_card_margin'   => 0.05,  // 5% Business Income Tax
        'stablecoin_profit'  => 0.10,  // 10% Capital Gains Tax
        'other_income'       => 0.00,
    ];

    /**
     * Calculate the tax amount for a given income type and amount.
     *
     * Returns both the effective rate (as a percentage) and the computed tax amount.
     *
     * @param  string  $incomeType  One of self::INCOME_TYPES
     * @param  float   $amount      Gross income amount in NGN
     * @return array{tax_rate: float, tax_amount: float}
     */
    public function calculate(string $incomeType, float $amount): array
    {
        if (!in_array($incomeType, self::INCOME_TYPES, true)) {
            throw new InvalidArgumentException("Invalid income type: {$incomeType}");
        }

        $rate      = self::RATES[$incomeType] ?? 0.00;
        $taxAmount = round($amount * $rate, 4);

        return [
            'tax_rate'   => round($rate * 100, 2), // stored as percentage (e.g., 5.00)
            'tax_amount' => $taxAmount,
        ];
    }

    /**
     * Get the tax rate (as a percentage) for a given income type.
     *
     * @param  string  $incomeType
     * @return float  e.g. 5.00 for 5%
     */
    public function getRate(string $incomeType): float
    {
        if (!in_array($incomeType, self::INCOME_TYPES, true)) {
            throw new InvalidArgumentException("Invalid income type: {$incomeType}");
        }

        return round((self::RATES[$incomeType] ?? 0.00) * 100, 2);
    }

    /**
     * Get all configured rates as a named array.
     *
     * @return array<string, float>  ['commission' => 5.00, ...]
     */
    public function getRates(): array
    {
        return array_map(fn (float $r) => round($r * 100, 2), self::RATES);
    }

    /**
     * Determine if an income type is taxable (rate > 0).
     *
     * @param  string  $incomeType
     * @return bool
     */
    public function isTaxable(string $incomeType): bool
    {
        return (self::RATES[$incomeType] ?? 0) > 0;
    }
}
