<?php

namespace App\Modules\Savings\Services;

use App\Modules\Savings\Models\SavingsVault;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use Illuminate\Support\Facades\Log;

/**
 * Interest Engine
 *
 * Handles daily interest accrual for all savings products.
 * Formula: daily_interest = (balance * annual_rate / 365)
 *
 * Safe to re-run on the same day (idempotent via updateOrCreate on vault_id + accrual_date).
 */
class InterestEngine
{
    /**
     * @param  SavingsRepositoryInterface $repository
     */
    public function __construct(
        private readonly SavingsRepositoryInterface $repository,
    ) {}

    /**
     * Calculate and record a daily interest accrual for a single vault.
     *
     * For products with 'daily' payout_frequency, immediately credits the interest
     * to the vault's available_balance.
     * For 'maturity' payout products (BlocLock), records only — payout happens at maturity.
     *
     * @param  SavingsVault $vault
     * @param  string       $productCode
     * @param  float        $annualRate   Annual rate from config (e.g. 0.05 for 5%)
     * @param  string       $payoutFrequency  'daily' | 'maturity'
     * @return float  The interest amount accrued
     */
    public function accrueForVault(
        SavingsVault $vault,
        string $productCode,
        float $annualRate,
        string $payoutFrequency = 'daily'
    ): float {
        $today         = now()->toDateString();
        $principal     = $vault->available_balance;
        $dailyRate     = $annualRate / 365;
        $interestAmount = round($principal * $dailyRate, 2);

        if ($interestAmount <= 0) {
            return 0.0;
        }

        // Record the accrual (idempotent via updateOrCreate)
        $accrual = $this->repository->recordInterestAccrual([
            'agent_id'        => $vault->agent_id,
            'vault_id'        => $vault->id,
            'product_code'    => $productCode,
            'accrual_date'    => $today,
            'principal_basis' => $principal,
            'rate_applied'    => $dailyRate,
            'interest_amount' => $interestAmount,
            'status'          => 'pending',
        ]);

        // For daily payout products — credit directly to vault
        if ($payoutFrequency === 'daily') {
            $this->repository->creditVault($vault->id, $interestAmount);
            $this->repository->incrementPaidInterest($vault->id, $interestAmount);

            $transaction = $this->repository->recordTransaction([
                'agent_id'        => $vault->agent_id,
                'vault_id'        => $vault->id,
                'product_code'    => $productCode,
                'transaction_ref' => 'INT-' . $vault->id . '-' . $today,
                'type'            => 'interest_credit',
                'direction'       => 'credit',
                'amount'          => $interestAmount,
                'balance_before'  => $principal,
                'balance_after'   => $principal + $interestAmount,
                'source_type'     => 'system',
                'narration'       => "Daily interest accrual on {$today}",
                'status'          => 'completed',
            ]);

            $this->repository->markAccrualCredited($vault->id, $today, $transaction->id);
        } else {
            // For non-daily products (e.g. maturity payout like BlocLock)
            $this->repository->incrementAccruedInterest($vault->id, $interestAmount);
        }

        return $interestAmount;
    }
}
