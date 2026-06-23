<?php

namespace App\Modules\Savings\Services;

use App\Modules\Savings\Exceptions\DuplicateSavingsTransactionException;
use App\Modules\Savings\Exceptions\InvalidSavingsOperationException;
use App\Modules\Savings\Exceptions\SavingsFeatureDisabledException;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Savings\Models\SavingsVault;

/**
 * Savings Orchestrator
 *
 * The single entry point for all savings operations called from controllers.
 * Responsibilities:
 *  - Validates feature flags from config('savings.feature_flags')
 *  - Enforces idempotency via SavingsRepositoryInterface::transactionRefExists()
 *  - Delegates to product-specific services
 *  - Uses typed exceptions for clean HTTP error surfacing
 *
 * Controllers MUST NOT call product services directly.
 */
class SavingsOrchestrator
{
    /**
     * @param  SavingsRepositoryInterface $repository
     * @param  BlocFlexService            $blocFlex
     * @param  BlocLockService            $blocLock
     * @param  BlocGoalService            $blocGoal
     * @param  BlocRoundService           $blocRound
     */
    public function __construct(
        private readonly SavingsRepositoryInterface $repository,
        private readonly BlocFlexService  $blocFlex,
        private readonly BlocLockService  $blocLock,
        private readonly BlocGoalService  $blocGoal,
        private readonly BlocRoundService $blocRound,
    ) {}

    // ─── Overview ─────────────────────────────────────────────────────────────

    /**
     * Get aggregated savings overview for an agent across all products.
     *
     * @param  string $agentId
     * @return array
     */
    public function getOverview(string $agentId): array
    {
        $vaults = SavingsVault::on('core')
            ->where('agent_id', $agentId)
            ->where('status', 'active')
            ->get();

        $totalBalance        = $vaults->sum('available_balance');
        $totalLocked         = $vaults->sum('locked_balance');
        
        $vaultIds = $vaults->pluck('id')->toArray();

        // Dynamically compute historically accurate paid interest directly from ledger
        $totalInterestEarned = (float) \App\Modules\Savings\Models\SavingsTransaction::on('core')
            ->whereIn('vault_id', $vaultIds)
            ->where('type', 'interest_credit')
            ->where('status', 'completed')
            ->sum('amount');

        // Dynamically compute historically accurate daily accrued interest
        $totalAccrued = (float) \App\Modules\Savings\Models\SavingsInterestAccrual::on('core')
            ->whereIn('vault_id', $vaultIds)
            ->where('status', 'pending')
            ->sum('interest_amount');

        // ADD expected_interest upfront from all active fixed lock plans
        $activeLockedPlans = \App\Modules\Savings\Models\BlocLockPlan::on('core')
            ->where('agent_id', $agentId)
            ->where('status', 'active')
            ->get();
            
        $totalAccrued += $activeLockedPlans->sum('expected_interest');

        return [
            'total_balance'         => $totalBalance,
            'total_locked'          => $totalLocked,
            'total_interest_earned' => $totalInterestEarned,
            'total_accrued'         => $totalAccrued,
            'vault_count'           => $vaults->count(),
            'breakdown'             => $vaults->map(fn ($v) => [
                'product_code'      => $v->product_code,
                'vault_ref'         => $v->vault_ref,
                'available_balance' => $v->available_balance,
                'locked_balance'    => $v->locked_balance,
                'accrued_interest'  => $v->accrued_interest,
            ])->values(),
        ];
    }

    // ─── BlocFlex ─────────────────────────────────────────────────────────────

    /**
     * Fund the agent's BlocFlex vault.
     *
     * @param  string $agentId
     * @param  float  $amount
     * @param  string $ref       Idempotency-Key
     * @param  string $walletId
     * @return SavingsVault
     * @throws SavingsFeatureDisabledException
     * @throws DuplicateSavingsTransactionException
     * @throws InvalidSavingsOperationException
     */
    public function fundBlocFlex(string $agentId, float $amount, string $ref, string $walletId): SavingsVault
    {
        $this->assertFeatureEnabled('blocflex_enabled');
        $this->assertMinFundAmount($amount);
        $this->assertNotDuplicate($ref);

        return $this->blocFlex->fund($agentId, $amount, $ref, $walletId);
    }

    /**
     * Withdraw from the agent's BlocFlex vault.
     *
     * @param  string $agentId
     * @param  float  $amount
     * @param  string $ref
     * @param  string $walletId
     * @return SavingsVault
     * @throws SavingsFeatureDisabledException
     * @throws DuplicateSavingsTransactionException
     */
    public function withdrawBlocFlex(string $agentId, float $amount, string $ref, string $walletId): SavingsVault
    {
        $this->assertFeatureEnabled('blocflex_enabled');
        $this->assertNotDuplicate($ref);

        return $this->blocFlex->withdraw($agentId, $amount, $ref, $walletId);
    }

    // ─── BlocLock ─────────────────────────────────────────────────────────────

    /**
     * Create a new BlocLock plan.
     *
     * @param  string $agentId
     * @param  float  $amount
     * @param  int    $tenureDays
     * @param  string $ref
     * @param  string $walletId
     * @return \App\Modules\Savings\Models\BlocLockPlan
     * @throws SavingsFeatureDisabledException
     * @throws DuplicateSavingsTransactionException
     * @throws InvalidSavingsOperationException
     */
    public function createBlocLock(string $agentId, float $amount, int $tenureDays, string $ref, string $walletId)
    {
        $this->assertFeatureEnabled('bloclock_enabled');
        $this->assertNotDuplicate($ref);

        // \u2500\u2500 Limits: SystemConfig (Pricing Engine) > config/savings.php \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
        $min = (float) \App\Modules\Admin\Models\SystemConfig::get('savings.bloclock.min_amount', config('savings.min_bloclock_amount', 1000));
        if ($amount < $min) {
            throw new InvalidSavingsOperationException("Minimum BlocLock amount is ₦{$min}.");
        }

        $minDays = (int) \App\Modules\Admin\Models\SystemConfig::get('savings.bloclock.min_tenure_days', config('savings.min_bloclock_tenure_days', 30));
        $maxDays = (int) \App\Modules\Admin\Models\SystemConfig::get('savings.bloclock.max_tenure_days', config('savings.max_bloclock_tenure_days', 365));
        if ($tenureDays < $minDays || $tenureDays > $maxDays) {
            throw new InvalidSavingsOperationException("Tenure must be between {$minDays} and {$maxDays} days.");
        }

        return $this->blocLock->createPlan($agentId, $amount, $tenureDays, $ref, $walletId);
    }

    /**
     * Break a BlocLock plan early.
     *
     * @param  string $planRef
     * @param  string $agentId
     * @param  string $walletId
     * @return \App\Modules\Savings\Models\BlocLockPlan
     * @throws SavingsFeatureDisabledException
     */
    public function breakBlocLock(string $planRef, string $agentId, string $walletId)
    {
        $this->assertFeatureEnabled('bloclock_enabled');

        return $this->blocLock->breakPlan($planRef, $agentId, $walletId);
    }

    // ─── BlocGoal ─────────────────────────────────────────────────────────────

    /**
     * Create a new BlocGoal plan.
     *
     * @param  string $agentId
     * @param  array  $data
     * @return \App\Modules\Savings\Models\BlocGoalPlan
     * @throws SavingsFeatureDisabledException
     */
    public function createBlocGoal(string $agentId, array $data)
    {
        $this->assertFeatureEnabled('blocgoal_enabled');

        return $this->blocGoal->createGoal($agentId, $data);
    }

    /**
     * Fund a BlocGoal plan.
     *
     * @param  string $goalRef
     * @param  string $agentId
     * @param  float  $amount
     * @param  string $ref
     * @param  string $walletId
     * @return \App\Modules\Savings\Models\BlocGoalPlan
     * @throws SavingsFeatureDisabledException
     * @throws DuplicateSavingsTransactionException
     * @throws InvalidSavingsOperationException
     */
    public function fundBlocGoal(string $goalRef, string $agentId, float $amount, string $ref, string $walletId)
    {
        $this->assertFeatureEnabled('blocgoal_enabled');
        $this->assertMinFundAmount($amount);
        $this->assertNotDuplicate($ref);

        return $this->blocGoal->fund($goalRef, $agentId, $amount, $ref, $walletId);
    }

    /**
     * Withdraw from a BlocGoal plan.
     *
     * @param  string $goalRef
     * @param  string $agentId
     * @param  float  $amount
     * @param  string $ref
     * @param  string $walletId
     * @return \App\Modules\Savings\Models\BlocGoalPlan
     * @throws SavingsFeatureDisabledException
     * @throws DuplicateSavingsTransactionException
     */
    public function withdrawBlocGoal(string $goalRef, string $agentId, float $amount, string $ref, string $walletId)
    {
        $this->assertFeatureEnabled('blocgoal_enabled');
        $this->assertNotDuplicate($ref);

        return $this->blocGoal->withdraw($goalRef, $agentId, $amount, $ref, $walletId);
    }

    /**
     * Toggle auto-save for a BlocGoal plan.
     *
     * @param  string $goalRef
     * @param  string $agentId
     * @param  array  $rules
     * @return \App\Modules\Savings\Models\BlocGoalPlan
     * @throws SavingsFeatureDisabledException
     */
    public function toggleAutoSave(string $goalRef, string $agentId, array $rules = [])
    {
        $this->assertFeatureEnabled('blocgoal_enabled');

        return $this->blocGoal->toggleAutoSave($goalRef, $agentId, $rules);
    }

    // ─── BlocRound ────────────────────────────────────────────────────────────

    /**
     * Get or create the agent's BlocRound rule.
     *
     * @param  string $agentId
     * @return \App\Modules\Savings\Models\BlocRoundRule
     * @throws SavingsFeatureDisabledException
     */
    public function getBlocRoundRule(string $agentId)
    {
        $this->assertFeatureEnabled('blocround_enabled');

        return $this->repository->findOrCreateRoundRule($agentId);
    }

    /**
     * Update the agent's BlocRound rule configuration.
     *
     * @param  string $agentId
     * @param  array  $data
     * @return \App\Modules\Savings\Models\BlocRoundRule
     * @throws SavingsFeatureDisabledException
     */
    public function updateBlocRoundRule(string $agentId, array $data)
    {
        $this->assertFeatureEnabled('blocround_enabled');

        $rule = $this->repository->findOrCreateRoundRule($agentId);
        $this->repository->updateRoundRule($rule->id, $data);

        return $rule->refresh();
    }

    /**
     * Toggle the BlocRound rule on or off.
     *
     * @param  string $agentId
     * @return \App\Modules\Savings\Models\BlocRoundRule
     * @throws SavingsFeatureDisabledException
     */
    public function toggleBlocRound(string $agentId)
    {
        $this->assertFeatureEnabled('blocround_enabled');

        $rule = $this->repository->findOrCreateRoundRule($agentId);
        $this->repository->updateRoundRule($rule->id, ['is_enabled' => !$rule->is_enabled]);

        return $rule->refresh();
    }

    /**
     * Toggle a specific trigger type for the agent's BlocRound rule.
     *
     * @param  string $agentId
     * @param  string $triggerType  e.g. 'transfer_out', 'bill_payment'
     * @return \App\Modules\Savings\Models\BlocRoundRule
     * @throws SavingsFeatureDisabledException
     * @throws InvalidSavingsOperationException
     */
    public function toggleBlocRoundTrigger(string $agentId, string $triggerType)
    {
        $this->assertFeatureEnabled('blocround_enabled');

        $allowedTriggers = ['transfer_out', 'bill_payment', 'card_spend', 'inflow'];
        if (!in_array($triggerType, $allowedTriggers, true)) {
            throw new InvalidSavingsOperationException("Unknown trigger type: {$triggerType}.");
        }

        $rule   = $this->repository->findOrCreateRoundRule($agentId);
        $column = "{$triggerType}_enabled";

        // Toggle the individual boolean column (transfer_out_enabled, inflow_enabled, etc.)
        $this->repository->updateRoundRule($rule->id, [$column => !$rule->$column]);

        return $rule->refresh();
    }

    // ─── Transaction History ──────────────────────────────────────────────────

    /**
     * Get paginated transaction history for an agent.
     *
     * @param  string $agentId
     * @param  array  $filters
     * @param  int    $perPage
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getTransactionHistory(string $agentId, array $filters = [], int $perPage = 20)
    {
        return $this->repository->getTransactionHistory($agentId, $filters, $perPage);
    }

    // ─── Guards ───────────────────────────────────────────────────────────────

    /**
     * Assert a product feature flag is enabled.
     *
     * @param  string $flag
     * @throws SavingsFeatureDisabledException
     */
    private function assertFeatureEnabled(string $flag): void
    {
        if (!config("savings.feature_flags.{$flag}", true)) {
            throw new SavingsFeatureDisabledException();
        }
    }

    /**
     * Assert the amount meets the minimum fund threshold.
     *
     * @param  float $amount
     * @throws InvalidSavingsOperationException
     */
    private function assertMinFundAmount(float $amount): void
    {
        $min = config('savings.min_fund_amount', 100);
        if ($amount < $min) {
            throw new InvalidSavingsOperationException("Minimum funding amount is ₦{$min}.");
        }
    }

    /**
     * Assert an idempotency ref hasn't been used before.
     *
     * @param  string $ref
     * @throws DuplicateSavingsTransactionException
     */
    private function assertNotDuplicate(string $ref): void
    {
        if ($this->repository->transactionRefExists($ref)) {
            throw new DuplicateSavingsTransactionException($ref);
        }
    }
}
