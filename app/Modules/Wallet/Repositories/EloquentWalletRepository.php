<?php

namespace App\Modules\Wallet\Repositories;

use App\Modules\Wallet\Events\HoldPlaced;
use App\Modules\Wallet\Events\HoldReleased;
use App\Modules\Wallet\Events\WalletCredited;
use App\Modules\Wallet\Events\WalletDebited;
use App\Modules\Wallet\Exceptions\InsufficientBalanceException;
use App\Modules\Wallet\Models\Wallet;
use App\Modules\Wallet\Models\WalletHold;
use App\Repositories\BaseRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Eloquent implementation of WalletRepositoryInterface.
 * All balance mutations use pessimistic locking (lockForUpdate) to prevent
 * double-spend and race conditions.
 */
class EloquentWalletRepository extends BaseRepository implements WalletRepositoryInterface
{
    public function __construct(Wallet $model)
    {
        parent::__construct($model);
    }

    /**
     * {@inheritdoc}
     */
    public function findByAgentAndCurrency(string $agentId, string $currency = 'NGN'): ?Wallet
    {
        return $this->model->where('agent_id', $agentId)
            ->where('currency', $currency)
            ->first();
    }

    /**
     * {@inheritdoc}
     */
    public function getByAgent(string $agentId): Collection
    {
        return $this->model->where('agent_id', $agentId)->get();
    }

    /**
     * Find an agent's wallet by agent ID and currency, with a pessimistic lock.
     *
     * @param  string $agentId
     * @param  string $currency
     * @return Wallet|null
     */
    public function findForUpdate(string $agentId, string $currency = 'NGN'): ?Wallet
    {
        return $this->model->where('agent_id', $agentId)
            ->where('currency', $currency)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Find a wallet by its ID with a pessimistic lock.
     *
     * @param  string $walletId
     * @return Wallet
     */
    public function findByIdForUpdate(string $walletId): Wallet
    {
        return $this->model->where('id', $walletId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Credit a wallet — increases available balance atomically.
     *
     * @param  string $walletId
     * @param  float  $amount
     * @param  string $reason
     * @return void
     */
    public function credit(string $walletId, float $amount, string $reason = ''): void
    {
        DB::connection('core')->transaction(function () use ($walletId, $amount, $reason) {
            $wallet = $this->findByIdForUpdate($walletId);
            $wallet->increment('available_balance', $amount);
            $wallet->increment('version');

            Log::info('WalletRepository: credited', [
                'wallet_id' => $walletId,
                'amount'    => $amount,
                'reason'    => $reason,
                'new_balance' => $wallet->fresh()->available_balance,
            ]);

            event(new WalletCredited($wallet->fresh(), $amount, $reason));
        });
    }

    /**
     * Debit a wallet — decreases available balance atomically.
     * Throws InsufficientBalanceException if wallet has insufficient funds.
     *
     * @param  string $walletId
     * @param  float  $amount
     * @param  string $reason
     * @return void
     *
     * @throws InsufficientBalanceException
     */
    public function debit(string $walletId, float $amount, string $reason = ''): void
    {
        DB::connection('core')->transaction(function () use ($walletId, $amount, $reason) {
            $wallet = $this->findByIdForUpdate($walletId);

            if ((float) $wallet->available_balance < $amount) {
                throw new InsufficientBalanceException(
                    $walletId,
                    $amount,
                    (float) $wallet->available_balance
                );
            }

            $wallet->decrement('available_balance', $amount);
            $wallet->increment('version');

            Log::info('WalletRepository: debited', [
                'wallet_id' => $walletId,
                'amount'    => $amount,
                'reason'    => $reason,
                'new_balance' => $wallet->fresh()->available_balance,
            ]);

            event(new WalletDebited($wallet->fresh(), $amount, $reason));
        });
    }

    /**
     * Increment or decrement a wallet balance column.
     *
     * @param  string $walletId
     * @param  float  $amount   Positive to increment, negative to decrement
     * @param  string $column   'available_balance' or 'pending_balance'
     * @return void
     */
    public function updateBalance(string $walletId, float $amount, string $column = 'available_balance'): void
    {
        DB::connection('core')->transaction(function () use ($walletId, $amount, $column) {
            $wallet = $this->findByIdForUpdate($walletId);

            if ($amount > 0) {
                $wallet->increment($column, $amount);
            } elseif ($amount < 0) {
                $wallet->decrement($column, abs($amount));
            }

            $wallet->increment('version');
        });
    }

    /**
     * Place a hold on a wallet's available balance.
     * Moves the hold amount from available_balance to pending_balance.
     *
     * @param  string      $walletId
     * @param  float       $amount
     * @param  string      $reason
     * @param  string|null $referenceId
     * @return WalletHold
     *
     * @throws InsufficientBalanceException
     */
    public function placeHold(string $walletId, float $amount, string $reason, ?string $referenceId = null): WalletHold
    {
        return DB::connection('core')->transaction(function () use ($walletId, $amount, $reason, $referenceId) {
            $wallet = $this->findByIdForUpdate($walletId);

            if ((float) $wallet->available_balance < $amount) {
                throw new InsufficientBalanceException(
                    $walletId,
                    $amount,
                    (float) $wallet->available_balance
                );
            }

            // Move from available to pending
            $wallet->decrement('available_balance', $amount);
            $wallet->increment('pending_balance', $amount);
            $wallet->increment('version');

            $hold = WalletHold::create([
                'wallet_id'    => $walletId,
                'amount'       => $amount,
                'reason'       => $reason,
                'reference_id' => $referenceId,
                'status'       => WalletHold::STATUS_ACTIVE,
            ]);

            Log::info('WalletRepository: hold placed', [
                'hold_id'   => $hold->id,
                'wallet_id' => $walletId,
                'amount'    => $amount,
                'reason'    => $reason,
            ]);

            event(new HoldPlaced($hold));

            return $hold;
        });
    }

    /**
     * Release a hold — return the amount to available balance.
     *
     * @param  string $holdId
     * @return void
     */
    public function releaseHold(string $holdId): void
    {
        DB::connection('core')->transaction(function () use ($holdId) {
            $hold = WalletHold::where('id', $holdId)
                ->where('status', WalletHold::STATUS_ACTIVE)
                ->firstOrFail();

            $wallet = $this->findByIdForUpdate($hold->wallet_id);

            // Move from pending back to available
            $wallet->increment('available_balance', $hold->amount);
            $wallet->decrement('pending_balance', $hold->amount);
            $wallet->increment('version');

            $hold->update([
                'status'      => WalletHold::STATUS_RELEASED,
                'released_at' => now(),
            ]);

            Log::info('WalletRepository: hold released', [
                'hold_id'   => $holdId,
                'wallet_id' => $hold->wallet_id,
                'amount'    => $hold->amount,
            ]);

            event(new HoldReleased($hold));
        });
    }

    /**
     * Convert a hold into an actual debit.
     * Removes the amount from pending_balance (it's already out of available).
     *
     * @param  string $holdId
     * @return void
     */
    public function convertHoldToDebit(string $holdId): void
    {
        DB::connection('core')->transaction(function () use ($holdId) {
            $hold = WalletHold::where('id', $holdId)
                ->where('status', WalletHold::STATUS_ACTIVE)
                ->firstOrFail();

            $wallet = $this->findByIdForUpdate($hold->wallet_id);

            // Remove from pending (money is now gone)
            $wallet->decrement('pending_balance', $hold->amount);
            $wallet->increment('version');

            $hold->update([
                'status'      => WalletHold::STATUS_CONVERTED,
                'released_at' => now(),
            ]);

            Log::info('WalletRepository: hold converted to debit', [
                'hold_id'   => $holdId,
                'wallet_id' => $hold->wallet_id,
                'amount'    => $hold->amount,
            ]);

            event(new WalletDebited($wallet->fresh(), (float) $hold->amount, 'hold_converted:' . $hold->reason));
        });
    }

    /**
     * Get all active holds for a wallet.
     *
     * @param  string $walletId
     * @return Collection<WalletHold>
     */
    public function getActiveHolds(string $walletId): Collection
    {
        return WalletHold::where('wallet_id', $walletId)
            ->where('status', WalletHold::STATUS_ACTIVE)
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Find a wallet by its unique wallet_tag.
     * Used for P2P recipient resolution — tag is the human-readable address.
     *
     * @param  string $tag  e.g. 'BLP-FX9K2-NGN'
     * @return Wallet|null
     */
    public function findByTag(string $tag): ?Wallet
    {
        return $this->model->where('wallet_tag', strtoupper($tag))->with('agent.profile')->first();
    }

    /**
     * Return currency codes for which the agent already has a wallet.
     * Used by the available-currencies endpoint to compute the remaining set.
     *
     * @param  string $agentId
     * @return array<string>
     */
    public function getAgentCurrencies(string $agentId): array
    {
        return $this->model
            ->where('agent_id', $agentId)
            ->pluck('currency')
            ->map(fn($c) => strtoupper($c))
            ->all();
    }

    /**
     * Generate a globally unique wallet tag for the given currency.
     * Format: BLP-{5 random uppercase alphanumeric chars}-{CURRENCY}
     * Retries until a tag not present in the wallets table is produced.
     *
     * @param  string $currency  e.g. 'NGN'
     * @return string  e.g. 'BLP-FX9K2-NGN'
     */
    public function generateUniqueTag(string $currency): string
    {
        do {
            $tag = 'BLP-' . strtoupper(Str::random(5)) . '-' . strtoupper($currency);
        } while ($this->model->where('wallet_tag', $tag)->exists());

        return $tag;
    }
}
