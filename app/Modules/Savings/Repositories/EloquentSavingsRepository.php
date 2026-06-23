<?php

namespace App\Modules\Savings\Repositories;

use App\Modules\Savings\Enums\RoundingMode;
use App\Modules\Savings\Exceptions\InsufficientSavingsBalanceException;
use App\Modules\Savings\Models\BlocGoalPlan;
use App\Modules\Savings\Models\BlocLockPlan;
use App\Modules\Savings\Models\BlocRoundRule;
use App\Modules\Savings\Models\SavingsInterestAccrual;
use App\Modules\Savings\Models\SavingsTransaction;
use App\Modules\Savings\Models\SavingsVault;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Eloquent implementation of SavingsRepositoryInterface.
 *
 * All balance mutations use DB::connection('core') with lockForUpdate()
 * to prevent race conditions under concurrent requests.
 */
class EloquentSavingsRepository implements SavingsRepositoryInterface
{
    /**
     * Prefix map per product code for reference generation.
     */
    private const REF_PREFIXES = [
        'blocflex'  => 'BLF',
        'bloclock'  => 'BLL',
        'blocgoal'  => 'BLG',
        'blocround' => 'BLR',
    ];

    // ─── Vaults ────────────────────────────────────────────────────────────────

    /**
     * Find an agent's vault for a given product code.
     *
     * @param  string $agentId
     * @param  string $productCode
     * @return SavingsVault|null
     */
    public function findVaultByAgent(string $agentId, string $productCode): ?SavingsVault
    {
        return SavingsVault::on('core')
            ->where('agent_id', $agentId)
            ->where('product_code', $productCode)
            ->first();
    }

    /**
     * Find a vault by its unique ref or throw ModelNotFoundException.
     *
     * @param  string $vaultRef
     * @return SavingsVault
     */
    public function findVaultByRefOrFail(string $vaultRef): SavingsVault
    {
        return SavingsVault::on('core')
            ->where('vault_ref', $vaultRef)
            ->firstOrFail();
    }

    /**
     * Create a new savings vault.
     *
     * @param  array $data
     * @return SavingsVault
     */
    public function createVault(array $data): SavingsVault
    {
        return SavingsVault::on('core')->create($data);
    }

    /**
     * Credit the available_balance of a vault using pessimistic locking.
     *
     * @param  string $vaultId
     * @param  float  $amount
     * @return void
     */
    public function creditVault(string $vaultId, float $amount): void
    {
        DB::connection('core')->transaction(function () use ($vaultId, $amount) {
            $vault = SavingsVault::on('core')
                ->where('id', $vaultId)
                ->lockForUpdate()
                ->firstOrFail();

            $vault->increment('available_balance', $amount);
        });
    }

    /**
     * Debit the available_balance of a vault using pessimistic locking.
     *
     * @param  string $vaultId
     * @param  float  $amount
     * @throws \RuntimeException If insufficient balance
     * @return void
     */
    public function debitVault(string $vaultId, float $amount): void
    {
        DB::connection('core')->transaction(function () use ($vaultId, $amount) {
            $vault = SavingsVault::on('core')
                ->where('id', $vaultId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($vault->available_balance < $amount) {
                throw new InsufficientSavingsBalanceException(
                    sprintf(
                        'Insufficient savings balance. Available: ₦%s, Requested: ₦%s.',
                        number_format($vault->available_balance, 2),
                        number_format($amount, 2)
                    )
                );
            }

            $vault->decrement('available_balance', $amount);
        });
    }

    /**
     * Increment the paid_interest of a vault using pessimistic locking.
     *
     * @param  string $vaultId
     * @param  float  $amount
     * @return void
     */
    public function incrementPaidInterest(string $vaultId, float $amount): void
    {
        DB::connection('core')->transaction(function () use ($vaultId, $amount) {
            $vault = SavingsVault::on('core')
                ->where('id', $vaultId)
                ->lockForUpdate()
                ->firstOrFail();

            $vault->increment('paid_interest', $amount);
        });
    }

    /**
     * Increment the accrued_interest of a vault using pessimistic locking.
     *
     * @param  string $vaultId
     * @param  float  $amount
     * @return void
     */
    public function incrementAccruedInterest(string $vaultId, float $amount): void
    {
        DB::connection('core')->transaction(function () use ($vaultId, $amount) {
            $vault = SavingsVault::on('core')
                ->where('id', $vaultId)
                ->lockForUpdate()
                ->firstOrFail();

            $vault->increment('accrued_interest', $amount);
        });
    }

    /**
     * Generate a unique vault reference with product-specific prefix.
     *
     * @param  string $productCode
     * @return string  e.g. BLF-A1B2C3
     */
    public function generateVaultRef(string $productCode): string
    {
        $prefix = self::REF_PREFIXES[$productCode] ?? 'BLS';
        do {
            $ref = $prefix . '-' . strtoupper(Str::random(6));
        } while (SavingsVault::on('core')->where('vault_ref', $ref)->exists());

        return $ref;
    }

    // ─── Transactions ──────────────────────────────────────────────────────────

    /**
     * Record an immutable savings transaction.
     *
     * @param  array $data
     * @return SavingsTransaction
     */
    public function recordTransaction(array $data): SavingsTransaction
    {
        return SavingsTransaction::on('core')->create($data);
    }

    /**
     * Check if a transaction_ref already exists (idempotency guard).
     *
     * @param  string $ref
     * @return bool
     */
    public function transactionRefExists(string $ref): bool
    {
        return SavingsTransaction::on('core')
            ->where('transaction_ref', $ref)
            ->exists();
    }

    /**
     * Get paginated savings transaction history for an agent.
     *
     * @param  string $agentId
     * @param  array  $filters
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function getTransactionHistory(string $agentId, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = SavingsTransaction::on('core')
            ->where('agent_id', $agentId)
            ->orderBy('created_at', 'desc');

        if (!empty($filters['product_code'])) {
            $query->where('product_code', $filters['product_code']);
        }

        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (!empty($filters['direction'])) {
            $query->where('direction', $filters['direction']);
        }

        if (!empty($filters['start_date'])) {
            $query->whereDate('created_at', '>=', $filters['start_date']);
        }

        if (!empty($filters['end_date'])) {
            $query->whereDate('created_at', '<=', $filters['end_date']);
        }

        return $query->paginate($perPage);
    }

    // ─── Interest Accruals ─────────────────────────────────────────────────────

    /**
     * Record a daily interest accrual for a vault (idempotent via updateOrCreate).
     *
     * @param  array $data
     * @return SavingsInterestAccrual
     */
    public function recordInterestAccrual(array $data): SavingsInterestAccrual
    {
        return SavingsInterestAccrual::on('core')->updateOrCreate(
            ['vault_id' => $data['vault_id'], 'accrual_date' => $data['accrual_date']],
            $data
        );
    }

    /**
     * Get all active vaults for a product code (used by AccrueDailyInterestJob).
     *
     * @param  string $productCode
     * @return Collection
     */
    public function getActiveVaultsForAccrual(string $productCode): Collection
    {
        return SavingsVault::on('core')
            ->where('product_code', $productCode)
            ->where('status', 'active')
            ->where('available_balance', '>', 0)
            ->get();
    }

    /**
     * Mark interest accruals as credited and link to the resulting transaction.
     *
     * @param  string $vaultId
     * @param  string $date
     * @param  string $transactionId
     * @return void
     */
    public function markAccrualCredited(string $vaultId, string $date, string $transactionId): void
    {
        SavingsInterestAccrual::on('core')
            ->where('vault_id', $vaultId)
            ->where('accrual_date', $date)
            ->update([
                'status'                     => 'credited',
                'credited_transaction_id'    => $transactionId,
            ]);
    }

    // ─── BlocLock Plans ────────────────────────────────────────────────────────

    /**
     * Find a BlocLock plan by its ref or throw ModelNotFoundException.
     *
     * @param  string $planRef
     * @return BlocLockPlan
     */
    public function findOrFailLockPlan(string $planRef): BlocLockPlan
    {
        return BlocLockPlan::on('core')
            ->where('plan_ref', $planRef)
            ->firstOrFail();
    }

    /**
     * Create a new BlocLock plan.
     *
     * @param  array $data
     * @return BlocLockPlan
     */
    public function createLockPlan(array $data): BlocLockPlan
    {
        return BlocLockPlan::on('core')->create($data);
    }

    /**
     * Update a BlocLock plan's status and other fields.
     *
     * @param  string $planId
     * @param  array  $data
     * @return void
     */
    public function updateLockPlan(string $planId, array $data): void
    {
        BlocLockPlan::on('core')->where('id', $planId)->update($data);
    }

    /**
     * Get all active BlocLock plans that have passed their maturity date.
     *
     * @return Collection
     */
    public function getActiveLockPlansForMaturity(): Collection
    {
        return BlocLockPlan::on('core')->matured()->with('vault')->get();
    }

    // ─── BlocGoal Plans ────────────────────────────────────────────────────────

    /**
     * Find a BlocGoal plan by its ref or throw ModelNotFoundException.
     *
     * @param  string $goalRef
     * @return BlocGoalPlan
     */
    public function findOrFailGoalPlan(string $goalRef): BlocGoalPlan
    {
        return BlocGoalPlan::on('core')
            ->where('goal_ref', $goalRef)
            ->firstOrFail();
    }

    /**
     * Create a new BlocGoal plan.
     *
     * @param  array $data
     * @return BlocGoalPlan
     */
    public function createGoalPlan(array $data): BlocGoalPlan
    {
        return BlocGoalPlan::on('core')->create($data);
    }

    /**
     * Update a BlocGoal plan's fields.
     *
     * @param  string $planId
     * @param  array  $data
     * @return void
     */
    public function updateGoalPlan(string $planId, array $data): void
    {
        BlocGoalPlan::on('core')->where('id', $planId)->update($data);
    }

    /**
     * Get all active BlocGoal plans with auto-save enabled that are due today.
     *
     * @return Collection
     */
    public function getDueAutoSavePlans(): Collection
    {
        return BlocGoalPlan::on('core')
            ->where('status', 'active')
            ->where('auto_save_enabled', true)
            ->with(['vault'])
            ->get();
    }

    // ─── BlocRound Rules ───────────────────────────────────────────────────────

    /**
     * Find or create a BlocRound rule for an agent.
     * New rules default to transfer_out enabled.
     *
     * @param  string $agentId
     * @return BlocRoundRule
     */
    public function findOrCreateRoundRule(string $agentId): BlocRoundRule
    {
        return BlocRoundRule::on('core')->firstOrCreate(
            ['agent_id' => $agentId],
            [
                'rule_ref'                  => $this->generateRuleRef(),
                'is_enabled'                => false,
                'transfer_out_enabled'      => true,
                'bill_payment_enabled'      => false,
                'card_spend_enabled'        => false,
                'inflow_enabled'            => false,
                'trigger_types'             => ['transfer_out'],
                'rounding_mode'             => RoundingMode::NEAREST_100->value,
                'rounding_value'            => 100.00,
                'destination_product_code'  => 'blocflex',
                'daily_cap'                 => config('savings.blocround_daily_cap', 5000),
                'monthly_cap'               => config('savings.blocround_monthly_cap', 50000),
            ]
        );
    }

    /**
     * Update a BlocRound rule's fields.
     *
     * @param  string $ruleId
     * @param  array  $data
     * @return void
     */
    public function updateRoundRule(string $ruleId, array $data): void
    {
        BlocRoundRule::on('core')->where('id', $ruleId)->update($data);
    }

    /**
     * Get the sum of BlocRound savings for an agent on a given date.
     *
     * @param  string $agentId
     * @param  string $date  Y-m-d format
     * @return float
     */
    public function getDailyRoundUpTotal(string $agentId, string $date): float
    {
        return (float) SavingsTransaction::on('core')
            ->where('agent_id', $agentId)
            ->where('product_code', 'blocround')
            ->where('type', 'round_up')
            ->whereDate('created_at', $date)
            ->sum('amount');
    }

    /**
     * Get the sum of BlocRound savings for an agent in a given month.
     *
     * @param  string $agentId
     * @param  string $yearMonth  Y-m format (e.g. 2026-03)
     * @return float
     */
    public function getMonthlyRoundUpTotal(string $agentId, string $yearMonth): float
    {
        [$year, $month] = explode('-', $yearMonth);

        return (float) SavingsTransaction::on('core')
            ->where('agent_id', $agentId)
            ->where('product_code', 'blocround')
            ->where('type', 'round_up')
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->sum('amount');
    }

    // ─── Private Helpers ───────────────────────────────────────────────────────

    /**
     * Generate a unique BlocRound rule reference.
     *
     * @return string
     */
    private function generateRuleRef(): string
    {
        do {
            $ref = 'BLR-' . strtoupper(Str::random(6));
        } while (BlocRoundRule::on('core')->where('rule_ref', $ref)->exists());

        return $ref;
    }
}
