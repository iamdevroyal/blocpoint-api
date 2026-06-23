<?php

namespace App\Modules\Savings\Services;

use App\Modules\Savings\Enums\RoundingMode;
use App\Modules\Savings\Enums\RoundTriggerType;
use App\Modules\Savings\Events\RoundUpCaptured;
use App\Modules\Savings\Models\BlocRoundRule;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Admin\Models\SystemConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * BlocRound Service
 *
 * Handles round-up savings triggered by transactions (transfers, bill payments, etc.).
 * Provides pure calculation methods and cap-enforcement logic.
 */
class BlocRoundService
{
    /**
     * @param  SavingsRepositoryInterface $repository
     */
    public function __construct(
        private readonly SavingsRepositoryInterface $repository,
    ) {}

    /**
     * Calculate the round-up amount for a transaction based on the agent's rule.
     *
     * Supports: nearest_100, nearest_500, fixed_amount, percentage.
     * Returns 0 if the calculation yields zero or negative.
     *
     * @param  float        $txAmount  The transaction amount (positive)
     * @param  BlocRoundRule $rule      The agent's active round rule
     * @return float  The amount to save
     */
    public function calculate(float $txAmount, BlocRoundRule $rule): float
    {
        return match ($rule->rounding_mode) {
            RoundingMode::NEAREST_100  => $this->roundToNearest($txAmount, 100),
            RoundingMode::NEAREST_500  => $this->roundToNearest($txAmount, 500),
            RoundingMode::FIXED_AMOUNT => (float) $rule->rounding_value,
            RoundingMode::PERCENTAGE   => round($txAmount * ($rule->rounding_value / 100), 2),
            default                    => 0.0,
        };
    }

    /**
     * Check whether a round-up amount is within the agent's daily and monthly caps.
     *
     * @param  string $agentId
     * @param  float  $amount
     * @param  BlocRoundRule $rule
     * @return bool  True if within caps (safe to proceed), false if cap exceeded
     */
    public function checkCaps(string $agentId, float $amount, BlocRoundRule $rule): bool
    {
        $today     = now()->toDateString();
        $yearMonth = now()->format('Y-m');

        $dailyTotal   = $this->repository->getDailyRoundUpTotal($agentId, $today);
        $monthlyTotal = $this->repository->getMonthlyRoundUpTotal($agentId, $yearMonth);

        // ── Caps: per-rule override > SystemConfig (Pricing Engine) > config/savings.php ───────
        $dailyCap   = $rule->daily_cap   ?? (float) SystemConfig::get('savings.blocround.daily_cap',   config('savings.blocround_daily_cap',   5000));
        $monthlyCap = $rule->monthly_cap ?? (float) SystemConfig::get('savings.blocround.monthly_cap', config('savings.blocround_monthly_cap', 50000));

        return ($dailyTotal + $amount <= $dailyCap)
            && ($monthlyTotal + $amount <= $monthlyCap);
    }

    /**
     * Execute the round-up: credit funds to the destination savings vault.
     *
     * Should always be called inside ProcessRoundUpSavingsJob (async, non-blocking).
     *
     * @param  string $agentId
     * @param  float  $txAmount      The original triggering transaction amount
     * @param  string $triggerType   e.g. 'transfer_out', 'inflow'
     * @param  string $sourceRef     The source transaction reference
     * @return void
     */
    public function executeRoundUp(
        string $agentId,
        float $txAmount,
        string $triggerType,
        string $sourceRef
    ): void {
        $rule = $this->repository->findOrCreateRoundRule($agentId);

        if (!$rule->is_enabled) {
            return;
        }

        if (!$rule->isTriggeredBy(RoundTriggerType::from($triggerType))) {
            return;
        }

        $amount = $this->calculate($txAmount, $rule);

        if ($amount <= 0) {
            return;
        }

        if (!$this->checkCaps($agentId, $amount, $rule)) {
            Log::info('BlocRound cap exceeded — skipping round-up.', [
                'agent_id'     => $agentId,
                'amount'       => $amount,
                'trigger_type' => $triggerType,
            ]);
            return;
        }

        // ─── Min-balance-after guard ──────────────────────────────────────────
        // Skip the round-up if collecting it would leave the agent's wallet
        // below the configured safety floor (blocround_min_balance_after).
        // NOTE: Full wallet balance check requires WalletRepository integration.
        // Currently, this guard is enforced at the job-dispatch layer by the
        // originating Transfer/Payment listener which has wallet context.
        // The WalletService debit (which transfers the round-up amount from the
        // main wallet to the savings vault) is the final enforcement point.
        // ─────────────────────────────────────────────────────────────────────

        DB::connection('core')->transaction(function () use ($agentId, $amount, $txAmount, $triggerType, $sourceRef, $rule) {
            $destCode = $rule->destination_product_code ?? 'blocflex';

            $vault = $this->repository->findVaultByAgent($agentId, $destCode)
                ?? $this->repository->createVault([
                    'agent_id'     => $agentId,
                    'product_code' => $destCode,
                    'vault_ref'    => $this->repository->generateVaultRef($destCode),
                    'currency'     => 'NGN',
                    'status'       => 'active',
                ]);

            $balanceBefore = $vault->available_balance;

            $this->repository->creditVault($vault->id, $amount);

            $transaction = $this->repository->recordTransaction([
                'agent_id'        => $agentId,
                'vault_id'        => $vault->id,
                'product_code'    => 'blocround',
                'transaction_ref' => 'BRU-' . Str::uuid(),   // UUID prevents collision on rapid fire events
                'type'            => 'round_up',
                'direction'       => 'credit',
                'amount'          => $amount,
                'balance_before'  => $balanceBefore,
                'balance_after'   => $balanceBefore + $amount,
                'source_type'     => $triggerType,
                'source_ref'      => $sourceRef,
                'narration'       => sprintf(
                    'BlocRound — saved ₦%s from a ₦%s %s',
                    number_format($amount, 2),
                    number_format($txAmount, 2),
                    str_replace('_', ' ', $triggerType)
                ),
                'status'          => 'completed',
                'metadata'        => [
                    'trigger_type'  => $triggerType,
                    'source_ref'    => $sourceRef,
                    'rounding_mode' => $rule->rounding_mode,
                ],
            ]);

            event(new RoundUpCaptured($transaction, $txAmount, $triggerType));
        });
    }

    // ─── Private Helpers ───────────────────────────────────────────────────────

    /**
     * Calculate the round-up to the nearest multiple.
     *
     * e.g. ₦4,250 to nearest ₦100 → saves ₦50 (next multiple 4,300 - 4,250)
     *
     * @param  float $amount
     * @param  int   $multiple
     * @return float
     */
    private function roundToNearest(float $amount, int $multiple): float
    {
        $remainder = fmod($amount, $multiple);

        if ($remainder === 0.0) {
            return 0.0;
        }

        return round($multiple - $remainder, 2);
    }
}
