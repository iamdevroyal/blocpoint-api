<?php

namespace App\Modules\Savings\Services;

use App\Modules\Savings\Events\GoalCompleted;
use App\Modules\Savings\Events\SavingsFunded;
use App\Modules\Savings\Events\SavingsWithdrawn;
use App\Modules\Savings\Exceptions\InsufficientSavingsBalanceException;
use App\Modules\Savings\Exceptions\InvalidSavingsOperationException;
use App\Modules\Savings\Models\BlocGoalPlan;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * BlocGoal Service
 *
 * Handles goal-based savings: creation, funding, withdrawal, and auto-save toggling.
 * Each goal plan has its OWN dedicated vault for balance isolation.
 * Goals earn 12% annual interest, credited daily.
 */
class BlocGoalService
{
    /**
     * @param  SavingsRepositoryInterface $repository
     * @param  WalletRepositoryInterface  $walletRepository
     */
    public function __construct(
        private readonly SavingsRepositoryInterface $repository,
        private readonly WalletRepositoryInterface  $walletRepository,
    ) {}

    /**
     * Create a new BlocGoal savings plan with its own dedicated vault.
     *
     * @param  string $agentId
     * @param  array  $data  Keys: goal_name, target_amount, target_date?, auto_save_enabled?, auto_save_rule?
     * @return BlocGoalPlan
     */
    public function createGoal(string $agentId, array $data): BlocGoalPlan
    {
        return DB::connection('core')->transaction(function () use ($agentId, $data) {
            // Each goal gets its own dedicated vault — no balance sharing across goals
            $vault = $this->repository->createVault([
                'agent_id'     => $agentId,
                'product_code' => 'blocgoal',
                'vault_ref'    => $this->repository->generateVaultRef('blocgoal'),
                'currency'     => 'NGN',
                'status'       => 'active',
            ]);

            return $this->repository->createGoalPlan([
                'agent_id'          => $agentId,
                'vault_id'          => $vault->id,
                'goal_ref'          => $this->generateGoalRef(),
                'goal_name'         => $data['goal_name'],
                'target_amount'     => $data['target_amount'],
                'saved_amount'      => 0.00,
                'target_date'       => $data['target_date'] ?? null,
                'auto_save_enabled' => $data['auto_save_enabled'] ?? false,
                'auto_save_rule'    => $data['auto_save_rule'] ?? null,
                'status'            => 'active',
            ]);
        });
    }

    /**
     * Fund a specific BlocGoal plan.
     *
     * @param  string $goalRef
     * @param  string $agentId
     * @param  float  $amount
     * @param  string $ref      Idempotency ref
     * @param  string $walletId Source wallet ID
     * @return BlocGoalPlan  Updated plan model
     * @throws InvalidSavingsOperationException
     */
    public function fund(string $goalRef, string $agentId, float $amount, string $ref, string $walletId): BlocGoalPlan
    {
        return DB::connection('core')->transaction(function () use ($goalRef, $agentId, $amount, $ref, $walletId) {
            $plan  = $this->repository->findOrFailGoalPlan($goalRef);
            $vault = $plan->vault;

            if ($plan->agent_id !== $agentId) {
                throw new InvalidSavingsOperationException('Unauthorized: goal does not belong to this agent.');
            }

            // Only hard-block funding when the goal is explicitly expired
            // (target date has elapsed AND the goal was previously achieved).
            // 'achieved' status alone does NOT block — the agent may have partially
            // withdrawn and wants to continue saving towards the same goal.
            if ($plan->status === 'expired') {
                throw new InvalidSavingsOperationException(
                    "Goal '{$plan->goal_name}' has expired. Please extend the target date before adding funds."
                );
            }

            if (!in_array($plan->status, ['active', 'achieved'], true)) {
                throw new InvalidSavingsOperationException(
                    "Cannot fund a goal with status: {$plan->status}."
                );
            }

            $balanceBefore = $vault->available_balance;
            $newSaved      = $plan->saved_amount + $amount;

            // ── Debit agent wallet first ────────────────────────────────────
            $this->walletRepository->debit(
                $walletId,
                $amount,
                "BlocGoal funding — {$plan->goal_name}"
            );

            $this->repository->creditVault($vault->id, $amount);

            $transaction = $this->repository->recordTransaction([
                'agent_id'        => $agentId,
                'vault_id'        => $vault->id,
                'product_code'    => 'blocgoal',
                'transaction_ref' => $ref,
                'type'            => 'funding',
                'direction'       => 'credit',
                'amount'          => $amount,
                'balance_before'  => $balanceBefore,
                'balance_after'   => $balanceBefore + $amount,
                'source_type'     => 'wallet',
                'source_ref'      => $walletId,
                'narration'       => sprintf(
                    'BlocGoal funded — "%s" (%.1f%% of target)',
                    $plan->goal_name,
                    $plan->target_amount > 0 ? min(100, ($newSaved / $plan->target_amount) * 100) : 0
                ),
                'status'          => 'completed',
            ]);

            // Update saved_amount and recompute status
            $achieved = ($newSaved >= $plan->target_amount);

            // Determine new status:
            // - 'achieved' if balance meets or exceeds target (informational; not a hard gate)
            // - 'active'   if still below target
            // - Never move forward to 'expired' here — that happens on schedule/withdrawal
            $newStatus = $achieved ? 'achieved' : 'active';

            $this->repository->updateGoalPlan($plan->id, [
                'saved_amount' => $newSaved,
                'status'       => $newStatus,
            ]);

            $plan->refresh();

            event(new SavingsFunded($vault->refresh(), $transaction));

            if ($achieved) {
                event(new GoalCompleted($plan));
            }

            return $plan;
        });
    }

    /**
     * Withdraw from a BlocGoal plan.
     *
     * @param  string $goalRef
     * @param  string $agentId
     * @param  float  $amount
     * @param  string $ref      Idempotency ref
     * @param  string $walletId Destination wallet ID
     * @return BlocGoalPlan  Updated plan model
     * @throws InvalidSavingsOperationException
     * @throws InsufficientSavingsBalanceException
     */
    public function withdraw(string $goalRef, string $agentId, float $amount, string $ref, string $walletId): BlocGoalPlan
    {
        return DB::connection('core')->transaction(function () use ($goalRef, $agentId, $amount, $ref, $walletId) {
            $plan  = $this->repository->findOrFailGoalPlan($goalRef);
            $vault = $plan->vault;

            if ($plan->agent_id !== $agentId) {
                throw new InvalidSavingsOperationException('Unauthorized: goal does not belong to this agent.');
            }

            if ($vault->available_balance < $amount) {
                throw new InsufficientSavingsBalanceException(
                    sprintf(
                        'Insufficient BlocGoal balance for "%s". Available: ₦%s',
                        $plan->goal_name,
                        number_format($vault->available_balance, 2)
                    )
                );
            }

            $balanceBefore = $vault->available_balance;

            // ── Debit vault then credit wallet ────────────────────────────
            $this->repository->debitVault($vault->id, $amount);

            $this->walletRepository->credit(
                $walletId,
                $amount,
                "BlocGoal withdrawal — {$plan->goal_name}"
            );

            $newSaved  = max(0.0, $plan->saved_amount - $amount);
            $newVaultBalance = $vault->available_balance - $amount; // mirrors debitVault

            // Recompute goal status after withdrawal:
            // - If balance now below target → back to 'active' (agent may continue saving)
            // - If balance still at or above target → remain 'achieved'
            // - If goal was 'expired' and agent withdraws → reset to 'active' (fresh start)
            $targetMet = ($newSaved >= $plan->target_amount) && $plan->target_amount > 0;
            if ($plan->status === 'expired') {
                $updatedStatus = 'active';  // reset — they're starting fresh after expiry
            } elseif ($targetMet) {
                $updatedStatus = 'achieved';
            } else {
                $updatedStatus = 'active';  // partial withdrawal — still saving
            }

            $this->repository->updateGoalPlan($plan->id, [
                'saved_amount' => $newSaved,
                'status'       => $updatedStatus,
            ]);

            $transaction = $this->repository->recordTransaction([
                'agent_id'        => $agentId,
                'vault_id'        => $vault->id,
                'product_code'    => 'blocgoal',
                'transaction_ref' => $ref,
                'type'            => 'withdrawal',
                'direction'       => 'debit',
                'amount'          => $amount,
                'balance_before'  => $balanceBefore,
                'balance_after'   => $balanceBefore - $amount,
                'source_type'     => 'wallet',
                'source_ref'      => $walletId,
                'narration'       => sprintf(
                    'BlocGoal withdrawal — "%s"',
                    $plan->goal_name
                ),
                'status'          => 'completed',
            ]);

            event(new SavingsWithdrawn($vault->refresh(), $transaction));

            return $plan->refresh();
        });
    }

    /**
     * Toggle auto-save on a BlocGoal plan and optionally update the rule.
     *
     * @param  string $goalRef
     * @param  string $agentId
     * @param  array  $rules   Optional update: frequency, amount, day_of_week / day_of_month
     * @return BlocGoalPlan  Updated plan model
     * @throws InvalidSavingsOperationException
     */
    public function toggleAutoSave(string $goalRef, string $agentId, array $rules = []): BlocGoalPlan
    {
        $plan = $this->repository->findOrFailGoalPlan($goalRef);

        if ($plan->agent_id !== $agentId) {
            throw new InvalidSavingsOperationException('Unauthorized: goal does not belong to this agent.');
        }

        $updateData = ['auto_save_enabled' => !$plan->auto_save_enabled];

        // If rules provided, always update them
        if (!empty($rules)) {
            $updateData['auto_save_rule'] = $rules;
        }

        // If ENABLING and no rule exists anywhere yet, require one
        if ($updateData['auto_save_enabled'] && empty($updateData['auto_save_rule']) && empty($plan->auto_save_rule)) {
            // Default to daily ₦500 auto-save if no rule provided and none exists
            $updateData['auto_save_rule'] = [
                'frequency' => 'daily',
                'amount'    => 500,
            ];
        }

        $this->repository->updateGoalPlan($plan->id, $updateData);

        return $plan->refresh();
    }

    /**
     * Extend an expired (or active) goal by setting a new target date.
     *
     * Allows agents to push the deadline forward and keep saving.
     * If the goal was 'expired', it is reset to 'active'.
     * If the goal was 'achieved' but the agent wants more time, it stays 'achieved'
     * (they can keep funding beyond the original target if they want, until they
     * withdraw).
     *
     * @param  string      $goalRef
     * @param  string      $agentId
     * @param  string|null $newTargetDate  ISO date string (YYYY-MM-DD) or null to remove deadline
     * @param  float|null  $newTargetAmount Optionally raise the savings target too
     * @return BlocGoalPlan  Updated plan model
     * @throws InvalidSavingsOperationException
     */
    public function extendGoal(string $goalRef, string $agentId, ?string $newTargetDate, ?float $newTargetAmount = null): BlocGoalPlan
    {
        $plan = $this->repository->findOrFailGoalPlan($goalRef);

        if ($plan->agent_id !== $agentId) {
            throw new InvalidSavingsOperationException('Unauthorized: goal does not belong to this agent.');
        }

        $updateData = [
            'target_date' => $newTargetDate,
        ];

        // Optionally raise the savings target
        if ($newTargetAmount !== null && $newTargetAmount > ($plan->target_amount ?? 0)) {
            $updateData['target_amount'] = $newTargetAmount;
        }

        // Re-activate expired goals so the agent can fund again
        if ($plan->status === 'expired') {
            $updateData['status'] = 'active';
        }

        // If the target was raised above current savings, move back to 'active'
        if (isset($updateData['target_amount'])) {
            $checkedTarget = $updateData['target_amount'];
            if ($plan->saved_amount < $checkedTarget) {
                $updateData['status'] = 'active';
            }
        }

        $this->repository->updateGoalPlan($plan->id, $updateData);

        return $plan->refresh();
    }

    /**
     * Generate a unique goal reference (BLG-XXXXXX).
     *
     * @return string
     */
    private function generateGoalRef(): string
    {
        do {
            $ref = 'BLG-' . strtoupper(Str::random(6));
        } while (BlocGoalPlan::on('core')->where('goal_ref', $ref)->exists());

        return $ref;
    }
}
