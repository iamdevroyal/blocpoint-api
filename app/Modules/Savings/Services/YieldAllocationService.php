<?php

namespace App\Modules\Savings\Services;

use App\Modules\Savings\Models\SavingsYieldLedger;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;

/**
 * Yield Allocation Service
 *
 * Records treasury yield allocations for admin tracking.
 * Tracks gross yield (treasury return), user yield (distributed interest),
 * and platform spread (Blocpoint revenue).
 *
 * Admin-facing only — called manually or via future treasury integration.
 */
class YieldAllocationService
{
    /**
     * @param  SavingsRepositoryInterface $repository
     */
    public function __construct(
        private readonly SavingsRepositoryInterface $repository,
    ) {}

    /**
     * Record a yield allocation entry in the savings_yield_ledger table.
     *
     * @param  string $productCode  e.g. 'blocflex'
     * @param  float  $gross        Total interest earned from treasury partner
     * @param  float  $userYield    Total interest distributed to agent vaults
     * @param  float  $spread       Platform revenue (gross - userYield)
     * @param  string $date         Allocation date in Y-m-d format
     * @param  string|null $providerRef  External treasury reference
     * @return SavingsYieldLedger
     */
    public function recordAllocation(
        string $productCode,
        float $gross,
        float $userYield,
        float $spread,
        string $date,
        ?string $providerRef = null
    ): SavingsYieldLedger {
        return SavingsYieldLedger::on('core')->create([
            'product_code'    => $productCode,
            'provider_ref'    => $providerRef,
            'allocation_date' => $date,
            'gross_yield'     => $gross,
            'user_yield'      => $userYield,
            'platform_spread' => $spread,
            'status'          => 'allocated',
        ]);
    }

    /**
     * Mark a yield ledger entry as reconciled.
     *
     * @param  string $ledgerId  UUID of the ledger entry
     * @return void
     */
    public function markReconciled(string $ledgerId): void
    {
        SavingsYieldLedger::on('core')
            ->where('id', $ledgerId)
            ->update(['status' => 'reconciled']);
    }
}
