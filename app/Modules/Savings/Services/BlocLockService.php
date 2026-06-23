<?php

namespace App\Modules\Savings\Services;

use App\Modules\Savings\Events\LockCreated;
use App\Modules\Savings\Events\LockMatured;
use App\Modules\Savings\Exceptions\InsufficientSavingsBalanceException;
use App\Modules\Savings\Exceptions\InvalidSavingsOperationException;
use App\Modules\Savings\Models\BlocLockPlan;
use App\Modules\Savings\Models\SavingsVault;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Admin\Models\SystemConfig;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * BlocLock Service
 *
 * Handles time-locked savings plan creation, early breaking, and maturity processing.
 * BlocLock earns 10% annual interest, paid at maturity into the agent's BlocFlex vault.
 * Early break forfeits all accrued interest.
 */
class BlocLockService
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
     * Create a new BlocLock plan with its own dedicated vault.
     *
     * Each BlocLock plan gets its OWN vault (not shared) so plan-level
     * balance isolation is maintained. The vault product_code is 'bloclock'.
     *
     * @param  string $agentId
     * @param  float  $amount
     * @param  int    $tenureDays  30–365
     * @param  string $ref         Idempotency ref
     * @param  string $walletId    Source wallet
     * @return BlocLockPlan
     * @throws InsufficientSavingsBalanceException
     */
    public function createPlan(
        string $agentId,
        float $amount,
        int $tenureDays,
        string $ref,
        string $walletId
    ): BlocLockPlan {
        return DB::connection('core')->transaction(function () use ($agentId, $amount, $tenureDays, $ref, $walletId) {
            // \u2500\u2500 Rate: SystemConfig first (admin Pricing Engine) \u2192 fallback to config/savings.php \u2500\u2500
            $annualRate       = (float) SystemConfig::get('rate.savings.bloclock', config('savings.products.bloclock.annual_rate', 0.10));
            $expectedInterest = round($amount * $annualRate * ($tenureDays / 365), 2);

            // ── Debit the agent's wallet FIRST ────────────────────────────────
            $this->walletRepository->debit(
                $walletId,
                $amount,
                "BlocLock deposit — ref:{$ref}"
            );

            // Each BlocLock plan gets its own vault for full balance isolation
            $vault = $this->repository->createVault([
                'agent_id'       => $agentId,
                'product_code'   => 'bloclock',
                'vault_ref'      => $this->repository->generateVaultRef('bloclock'),
                'currency'       => 'NGN',
                'status'         => 'active',
                'locked_balance' => $amount,  // funds land directly as locked
            ]);

            // Generate unique plan ref
            $planRef = $this->generatePlanRef();

            // Create the plan, linked to its dedicated vault
            $plan = $this->repository->createLockPlan([
                'agent_id'          => $agentId,
                'vault_id'          => $vault->id,
                'plan_ref'          => $planRef,
                'amount'            => $amount,
                'tenure_days'       => $tenureDays,
                'start_at'          => now(),
                'matures_at'        => now()->addDays($tenureDays),
                'interest_rate'     => $annualRate,
                'expected_interest' => $expectedInterest,
                'penalty_rule'      => ['forfeits_interest' => true],
                'status'            => 'active',
            ]);

            // Record the savings transaction against the new vault
            $this->repository->recordTransaction([
                'agent_id'        => $agentId,
                'vault_id'        => $vault->id,
                'product_code'    => 'bloclock',
                'transaction_ref' => $ref,
                'type'            => 'funding',
                'direction'       => 'credit',
                'amount'          => $amount,
                'balance_before'  => 0,
                'balance_after'   => $amount,
                'source_type'     => 'wallet',
                'source_ref'      => $walletId,
                'narration'       => sprintf(
                    'BlocLock created — %d days at %.1f%% p.a. (matures %s)',
                    $tenureDays,
                    $annualRate * 100,
                    now()->addDays($tenureDays)->toDateString()
                ),
                'status'          => 'completed',
            ]);

            event(new LockCreated($plan));

            return $plan;
        });
    }

    /**
     * Break a BlocLock plan early.
     *
     * Applies an early-break penalty configured via SystemConfig:
     *   - 'fee.bloclock.early_break_rate'  — percentage of principal (default 2%)
     *   - 'fee.bloclock.min_break_penalty' — minimum flat penalty in ₦ (default ₦100)
     *
     * The agent receives only (principal - penalty) back into their wallet.
     * Interest is forfeited regardless of penalty.
     *
     * @param  string $planRef
     * @param  string $agentId
     * @param  string $walletId  Agent's NGN wallet to receive the refund
     * @return BlocLockPlan  Updated plan model (includes penalty_amount + refund_amount)
     * @throws InvalidSavingsOperationException
     */
    public function breakPlan(string $planRef, string $agentId, string $walletId): BlocLockPlan
    {
        return DB::connection('core')->transaction(function () use ($planRef, $agentId, $walletId) {
            $plan  = $this->repository->findOrFailLockPlan($planRef);
            $vault = $plan->vault;

            if ($plan->agent_id !== $agentId) {
                throw new InvalidSavingsOperationException('Unauthorized: plan does not belong to this agent.');
            }

            if ($plan->status !== 'active') {
                throw new InvalidSavingsOperationException(
                    "Cannot break a plan with status: {$plan->status}. Only active plans can be broken."
                );
            }

            $principal = (float) $plan->amount;

            // ── Compute early-break penalty from SystemConfig (admin-configurable) ──────
            $penaltyRate   = (float) SystemConfig::get('fee.bloclock.early_break_rate', 0.02);
            $minPenalty    = (float) SystemConfig::get('fee.bloclock.min_break_penalty', 100.0);
            $penaltyAmount = round(max($minPenalty, $principal * $penaltyRate), 2);
            $refundAmount  = round(max(0, $principal - $penaltyAmount), 2);

            // ── Release locked_balance with pessimistic lock for thread-safety ───────────
            $lockedVault = SavingsVault::on('core')
                ->where('id', $vault->id)
                ->lockForUpdate()
                ->firstOrFail();

            $newLockedBalance = max(0, (float) $lockedVault->locked_balance - $principal);
            $lockedVault->update(['locked_balance' => $newLockedBalance]);

            // ── Mark plan broken with penalty details ────────────────────────────────────
            $this->repository->updateLockPlan($plan->id, [
                'status'         => 'broken',
                'broken_at'      => now(),
                'penalty_amount' => $penaltyAmount,
                'refund_amount'  => $refundAmount,
                'penalty_rule'   => [
                    'type'          => 'early_break',
                    'rate'          => $penaltyRate,
                    'min_penalty'   => $minPenalty,
                    'interest_forfeited' => $plan->expected_interest,
                ],
            ]);

            // ── Credit refund (principal minus penalty) to wallet ────────────────────────
            if ($refundAmount > 0) {
                $this->walletRepository->credit(
                    $walletId,
                    $refundAmount,
                    "BlocLock early break refund — {$planRef}"
                );
            }

            // ── Record the main withdrawal (principal out of vault) ──────────────────────
            $this->repository->recordTransaction([
                'agent_id'        => $agentId,
                'vault_id'        => $vault->id,
                'product_code'    => 'bloclock',
                'transaction_ref' => 'BRK-' . $plan->id,
                'type'            => 'withdrawal',
                'direction'       => 'debit',
                'amount'          => $principal,
                'balance_before'  => $principal,
                'balance_after'   => 0,
                'source_type'     => 'system',
                'narration'       => sprintf(
                    'BlocLock broken early (%s) — ₦%s refunded, ₦%s penalty charged, ₦%s interest forfeited',
                    $plan->plan_ref,
                    number_format($refundAmount, 2),
                    number_format($penaltyAmount, 2),
                    number_format($plan->expected_interest, 2)
                ),
                'status'          => 'completed',
            ]);

            // ── Record the penalty as a separate fee transaction ─────────────────────────
            if ($penaltyAmount > 0) {
                $this->repository->recordTransaction([
                    'agent_id'        => $agentId,
                    'vault_id'        => $vault->id,
                    'product_code'    => 'bloclock',
                    'transaction_ref' => 'PEN-' . $plan->id,
                    'type'            => 'early_break_penalty',
                    'direction'       => 'debit',
                    'amount'          => $penaltyAmount,
                    'balance_before'  => 0,
                    'balance_after'   => 0,
                    'source_type'     => 'system',
                    'narration'       => sprintf(
                        'Early break penalty for %s (%.1f%% of ₦%s, min ₦%s)',
                        $planRef,
                        $penaltyRate * 100,
                        number_format($principal, 2),
                        number_format($minPenalty, 2)
                    ),
                    'status'          => 'completed',
                ]);
            }

            $plan->refresh();

            return $plan;
        });
    }

    /**
     * Process all matured BlocLock plans.
     *
     * Called by ProcessMaturityJob daily at 00:10 (after interest accrual).
     * Pays principal + expected_interest into the agent's BlocFlex vault.
     *
     * @return void
     */
    public function processMaturities(): void
    {
        $plans = $this->repository->getActiveLockPlansForMaturity();

        foreach ($plans as $plan) {
            DB::connection('core')->transaction(function () use ($plan) {
                $vault     = $plan->vault;
                $payout    = $plan->amount + $plan->expected_interest;
                $agentId   = $plan->agent_id;

                // Release locked_balance — safe scalar update (avoids DB::raw cast issue)
                $lockedVaultMat = SavingsVault::on('core')
                    ->where('id', $vault->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedVaultMat->update([
                    'locked_balance' => max(0, (float) $lockedVaultMat->locked_balance - (float) $plan->amount),
                ]);

                // Credit principal + interest to BlocFlex vault
                $flexVault = $this->repository->findVaultByAgent($agentId, 'blocflex')
                    ?? $this->repository->createVault([
                        'agent_id'     => $agentId,
                        'product_code' => 'blocflex',
                        'vault_ref'    => $this->repository->generateVaultRef('blocflex'),
                        'currency'     => 'NGN',
                        'status'       => 'active',
                    ]);

                $this->repository->creditVault($flexVault->id, $payout);

                $transaction = $this->repository->recordTransaction([
                    'agent_id'        => $agentId,
                    'vault_id'        => $vault->id,
                    'product_code'    => 'bloclock',
                    'transaction_ref' => 'MAT-' . $plan->id,
                    'type'            => 'maturity_payout',
                    'direction'       => 'debit',
                    'amount'          => $payout,
                    'balance_before'  => $plan->amount,
                    'balance_after'   => 0,
                    'source_type'     => 'system',
                    'narration'       => sprintf(
                        'BlocLock matured (%s) — ₦%s principal + ₦%s interest paid to BlocFlex',
                        $plan->plan_ref,
                        number_format($plan->amount, 2),
                        number_format($plan->expected_interest, 2)
                    ),
                    'status'          => 'completed',
                ]);

                // Mark plan matured
                $this->repository->updateLockPlan($plan->id, ['status' => 'matured']);

                event(new LockMatured($plan->refresh(), $transaction));
            });
        }
    }

    /**
     * Generate a unique plan ref (BLL-XXXXXX).
     *
     * @return string
     */
    private function generatePlanRef(): string
    {
        do {
            $ref = 'BLL-' . strtoupper(Str::random(6));
        } while (BlocLockPlan::on('core')->where('plan_ref', $ref)->exists());

        return $ref;
    }
}
