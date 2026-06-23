<?php

namespace App\Modules\Savings\Repositories;

use App\Modules\Savings\Models\BlocGoalPlan;
use App\Modules\Savings\Models\BlocLockPlan;
use App\Modules\Savings\Models\BlocRoundRule;
use App\Modules\Savings\Models\SavingsInterestAccrual;
use App\Modules\Savings\Models\SavingsTransaction;
use App\Modules\Savings\Models\SavingsVault;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contract for all savings data access operations.
 *
 * All business logic must go through this interface.
 * Controllers and services must NEVER query savings models directly.
 */
interface SavingsRepositoryInterface
{
    // ─── Vaults ────────────────────────────────────────────────────────────

    /**
     * Find an agent's vault for a given product code.
     *
     * @param  string $agentId
     * @param  string $productCode
     * @return SavingsVault|null
     */
    public function findVaultByAgent(string $agentId, string $productCode): ?SavingsVault;

    /**
     * Find a vault by its unique vault_ref or throw a ModelNotFoundException.
     *
     * @param  string $vaultRef
     * @return SavingsVault
     */
    public function findVaultByRefOrFail(string $vaultRef): SavingsVault;

    /**
     * Create a new savings vault.
     *
     * @param  array $data
     * @return SavingsVault
     */
    public function createVault(array $data): SavingsVault;

    /**
     * Credit the available_balance of a vault by the given amount.
     * Uses pessimistic locking to prevent race conditions.
     *
     * @param  string $vaultId
     * @param  float  $amount
     * @return void
     */
    public function creditVault(string $vaultId, float $amount): void;

    /**
     * Debit the available_balance of a vault by the given amount.
     * Uses pessimistic locking to prevent race conditions.
     *
     * @param  string $vaultId
     * @param  float  $amount
     * @return void
     */
    public function debitVault(string $vaultId, float $amount): void;

    /**
     * Increment the paid_interest of a vault.
     *
     * @param  string $vaultId
     * @param  float  $amount
     * @return void
     */
    public function incrementPaidInterest(string $vaultId, float $amount): void;

    /**
     * Increment the accrued_interest of a vault.
     *
     * @param  string $vaultId
     * @param  float  $amount
     * @return void
     */
    public function incrementAccruedInterest(string $vaultId, float $amount): void;

    /**
     * Generate a unique vault reference with the correct product prefix.
     * e.g. BLF-xxxxxx for BlocFlex.
     *
     * @param  string $productCode
     * @return string
     */
    public function generateVaultRef(string $productCode): string;

    // ─── Transactions ───────────────────────────────────────────────────────

    /**
     * Record an immutable savings transaction.
     *
     * @param  array $data
     * @return SavingsTransaction
     */
    public function recordTransaction(array $data): SavingsTransaction;

    /**
     * Check if a transaction_ref already exists (idempotency guard).
     *
     * @param  string $ref
     * @return bool
     */
    public function transactionRefExists(string $ref): bool;

    /**
     * Get paginated savings transaction history for an agent.
     *
     * @param  string $agentId
     * @param  array  $filters  Supports: product_code, type, direction, start_date, end_date
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function getTransactionHistory(string $agentId, array $filters = [], int $perPage = 20): LengthAwarePaginator;

    // ─── Interest Accruals ──────────────────────────────────────────────────

    /**
     * Record a daily interest accrual for a vault.
     * Uses updateOrCreate on (vault_id, accrual_date) to remain idempotent.
     *
     * @param  array $data
     * @return SavingsInterestAccrual
     */
    public function recordInterestAccrual(array $data): SavingsInterestAccrual;

    /**
     * Get all active vaults for a given product (used by AccrueDailyInterestJob).
     *
     * @param  string $productCode
     * @return Collection<SavingsVault>
     */
    public function getActiveVaultsForAccrual(string $productCode): Collection;

    /**
     * Mark interest accruals as credited and link the transaction.
     *
     * @param  string $vaultId
     * @param  string $date       Y-m-d format
     * @param  string $transactionId
     * @return void
     */
    public function markAccrualCredited(string $vaultId, string $date, string $transactionId): void;

    // ─── BlocLock Plans ─────────────────────────────────────────────────────

    /**
     * Find a BlocLock plan by its ref or throw a ModelNotFoundException.
     *
     * @param  string $planRef
     * @return BlocLockPlan
     */
    public function findOrFailLockPlan(string $planRef): BlocLockPlan;

    /**
     * Create a new BlocLock plan.
     *
     * @param  array $data
     * @return BlocLockPlan
     */
    public function createLockPlan(array $data): BlocLockPlan;

    /**
     * Update a BlocLock plan's status (and optionally other fields).
     *
     * @param  string $planId
     * @param  array  $data
     * @return void
     */
    public function updateLockPlan(string $planId, array $data): void;

    /**
     * Get all active BlocLock plans that have passed their maturity date.
     * Used by ProcessMaturityJob.
     *
     * @return Collection<BlocLockPlan>
     */
    public function getActiveLockPlansForMaturity(): Collection;

    // ─── BlocGoal Plans ─────────────────────────────────────────────────────

    /**
     * Find a BlocGoal plan by its ref or throw a ModelNotFoundException.
     *
     * @param  string $goalRef
     * @return BlocGoalPlan
     */
    public function findOrFailGoalPlan(string $goalRef): BlocGoalPlan;

    /**
     * Create a new BlocGoal plan.
     *
     * @param  array $data
     * @return BlocGoalPlan
     */
    public function createGoalPlan(array $data): BlocGoalPlan;

    /**
     * Update a BlocGoal plan's fields (e.g. saved_amount, status, auto_save_rule).
     *
     * @param  string $planId
     * @param  array  $data
     * @return void
     */
    public function updateGoalPlan(string $planId, array $data): void;

    /**
     * Get all BlocGoal plans with auto-save enabled that are due today.
     * Used by ProcessAutoSaveJob.
     *
     * @return Collection<BlocGoalPlan>
     */
    public function getDueAutoSavePlans(): Collection;

    // ─── BlocRound Rules ────────────────────────────────────────────────────

    /**
     * Find or create a BlocRound rule for an agent.
     * New rules are created with transfer_out enabled by default.
     *
     * @param  string $agentId
     * @return BlocRoundRule
     */
    public function findOrCreateRoundRule(string $agentId): BlocRoundRule;

    /**
     * Update a BlocRound rule's fields.
     *
     * @param  string $ruleId
     * @param  array  $data
     * @return void
     */
    public function updateRoundRule(string $ruleId, array $data): void;

    /**
     * Get the sum of BlocRound savings for an agent on a given date.
     * Used for daily cap enforcement in BlocRoundService.
     *
     * @param  string $agentId
     * @param  string $date  Y-m-d format
     * @return float
     */
    public function getDailyRoundUpTotal(string $agentId, string $date): float;

    /**
     * Get the sum of BlocRound savings for an agent in a given month.
     * Used for monthly cap enforcement in BlocRoundService.
     *
     * @param  string $agentId
     * @param  string $yearMonth  Y-m format (e.g. 2026-03)
     * @return float
     */
    public function getMonthlyRoundUpTotal(string $agentId, string $yearMonth): float;
}
