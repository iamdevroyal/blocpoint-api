<?php

namespace App\Modules\Savings\Services;

use App\Modules\Savings\Events\SavingsFunded;
use App\Modules\Savings\Events\SavingsWithdrawn;
use App\Modules\Savings\Exceptions\InsufficientSavingsBalanceException;
use App\Modules\Savings\Models\SavingsVault;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use Illuminate\Support\Facades\DB;

/**
 * BlocFlex Service
 *
 * Handles all BlocFlex (liquid savings) operations.
 * BlocFlex is the default savings product — liquid, earns 5% annual interest.
 *
 * Flow for FUND:
 *   1. Debit agent's NGN wallet (enforces balance check)
 *   2. Credit the BlocFlex vault
 *   3. Record savings_transaction
 *   4. Fire SavingsFunded event → reconciliation + notification
 *
 * Flow for WITHDRAW:
 *   1. Debit the BlocFlex vault (enforces balance check)
 *   2. Credit agent's NGN wallet
 *   3. Record savings_transaction
 *   4. Fire SavingsWithdrawn event → reconciliation + notification
 */
class BlocFlexService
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
     * Fund the agent's BlocFlex vault from their main wallet.
     *
     * @param  string $agentId
     * @param  float  $amount
     * @param  string $ref      Idempotency transaction ref
     * @param  string $walletId The agent's source wallet ID
     * @return SavingsVault  Updated vault model (refreshed after credit)
     */
    public function fund(string $agentId, float $amount, string $ref, string $walletId): SavingsVault
    {
        return DB::connection('core')->transaction(function () use ($agentId, $amount, $ref, $walletId) {
            // ── Step 1: Debit the agent's wallet ─────────────────────────────
            // Enforces balance check before any vault changes happen.
            $this->walletRepository->debit(
                $walletId,
                $amount,
                "BlocFlex savings deposit — ref:{$ref}"
            );

            // ── Step 2: Ensure vault exists ───────────────────────────────────
            $vault = $this->repository->findVaultByAgent($agentId, 'blocflex');

            if (!$vault) {
                $vault = $this->repository->createVault([
                    'agent_id'     => $agentId,
                    'product_code' => 'blocflex',
                    'vault_ref'    => $this->repository->generateVaultRef('blocflex'),
                    'currency'     => 'NGN',
                    'status'       => 'active',
                ]);
            }

            $balanceBefore = (float) ($vault->available_balance ?? 0);

            // ── Step 3: Credit the vault ──────────────────────────────────────
            $this->repository->creditVault($vault->id, $amount);

            // ── Step 4: Record the savings transaction ────────────────────────
            $transaction = $this->repository->recordTransaction([
                'agent_id'        => $agentId,
                'vault_id'        => $vault->id,
                'product_code'    => 'blocflex',
                'transaction_ref' => $ref,
                'type'            => 'funding',
                'direction'       => 'credit',
                'amount'          => $amount,
                'balance_before'  => $balanceBefore,
                'balance_after'   => $balanceBefore + $amount,
                'source_type'     => 'wallet',
                'source_ref'      => $walletId,
                'narration'       => sprintf('BlocFlex funding — ₦%s', number_format($amount, 2)),
                'status'          => 'completed',
            ]);

            $vault->refresh();

            event(new SavingsFunded($vault, $transaction));

            return $vault;
        });
    }

    /**
     * Withdraw from the agent's BlocFlex vault to their main wallet.
     *
     * @param  string $agentId
     * @param  float  $amount
     * @param  string $ref      Idempotency transaction ref
     * @param  string $walletId The agent's destination wallet ID
     * @return SavingsVault
     * @throws InsufficientSavingsBalanceException
     */
    public function withdraw(string $agentId, float $amount, string $ref, string $walletId): SavingsVault
    {
        return DB::connection('core')->transaction(function () use ($agentId, $amount, $ref, $walletId) {
            $vault = $this->repository->findVaultByAgent($agentId, 'blocflex');

            if (!$vault || $vault->available_balance < $amount) {
                throw new InsufficientSavingsBalanceException(
                    'Insufficient BlocFlex balance. Available: ₦' . number_format($vault?->available_balance ?? 0, 2)
                );
            }

            $balanceBefore = $vault->available_balance;

            // ── Step 1: Debit the vault ───────────────────────────────────────
            $this->repository->debitVault($vault->id, $amount);

            // ── Step 2: Credit the agent's wallet ────────────────────────────
            $this->walletRepository->credit(
                $walletId,
                $amount,
                "BlocFlex withdrawal — ref:{$ref}"
            );

            // ── Step 3: Record the savings transaction ────────────────────────
            $transaction = $this->repository->recordTransaction([
                'agent_id'        => $agentId,
                'vault_id'        => $vault->id,
                'product_code'    => 'blocflex',
                'transaction_ref' => $ref,
                'type'            => 'withdrawal',
                'direction'       => 'debit',
                'amount'          => $amount,
                'balance_before'  => $balanceBefore,
                'balance_after'   => $balanceBefore - $amount,
                'source_type'     => 'wallet',
                'source_ref'      => $walletId,
                'narration'       => sprintf('BlocFlex withdrawal — ₦%s', number_format($amount, 2)),
                'status'          => 'completed',
            ]);

            $vault->refresh();

            event(new SavingsWithdrawn($vault, $transaction));

            return $vault;
        });
    }
}
