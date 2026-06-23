<?php

namespace App\Modules\Wallet\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Wallet\Events\WalletCreated;
use App\Modules\Wallet\Events\WalletAdjustmentPerformed;
use App\Modules\Wallet\Models\Currency;
use App\Modules\Wallet\Models\Wallet;
use App\Modules\Wallet\Models\WalletHold;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * High-level wallet service. Delegates all data access to WalletRepositoryInterface.
 */
class WalletService
{
    public function __construct(
        protected WalletRepositoryInterface $walletRepository
    ) {}

    /**
     * Get or create a wallet for a given agent and currency.
     * A unique wallet_tag is auto-generated on creation (e.g. BLP-FX9K2-NGN).
     *
     * @param  string $agentId
     * @param  string $currency
     * @return Wallet
     */
    public function getOrCreateWallet(string $agentId, string $currency = 'NGN'): Wallet
    {
        $existing = $this->walletRepository->findByAgentAndCurrency($agentId, $currency);

        if ($existing) {
            return $existing;
        }

        $wallet = $this->walletRepository->create([
            'agent_id'          => $agentId,
            'currency'          => strtoupper($currency),
            'wallet_tag'        => $this->walletRepository->generateUniqueTag($currency),
            'available_balance' => 0,
            'pending_balance'   => 0,
            'status'            => Wallet::STATUS_ACTIVE,
        ]);

        event(new WalletCreated($wallet));

        return $wallet;
    }

    /**
     * Return the currencies available for the agent to open a new wallet in.
     * Fetches all active currencies and subtracts the ones the agent already has.
     *
     * @param  string $agentId
     * @return Collection<Currency>
     */
    public function getAvailableCurrencies(string $agentId): Collection
    {
        $existing = $this->walletRepository->getAgentCurrencies($agentId);

        return Currency::on('core')
            ->where('is_active', true)
            ->whereNotIn('currency_code', $existing)
            ->get(['currency_code', 'name', 'symbol']);
    }

    /**
     * Create a default NGN wallet for a new agent.
     *
     * @param  Agent $agent
     * @return Wallet
     */
    public function createWallet(Agent $agent): Wallet
    {
        return $this->getOrCreateWallet($agent->id, 'NGN');
    }

    /**
     * Get an agent's wallet by currency.
     *
     * @param  string $agentId
     * @param  string $currency
     * @return Wallet
     */
    public function getWallet(string $agentId, string $currency = 'NGN'): Wallet
    {
        $wallet = $this->walletRepository->findByAgentAndCurrency($agentId, $currency);

        if ($wallet === null) {
            abort(404, 'Wallet not found.');
        }

        return $wallet;
    }

    /**
     * Get all wallets for an agent.
     * Cached for 30 seconds (short TTL — balances can change via external credits).
     * Busted immediately by bustWalletCache() after any debit/credit.
     *
     * @param  string $agentId
     * @return Collection
     */
    public function getAllWallets(string $agentId): Collection
    {
        return Cache::remember(
            "agent:{$agentId}:wallets",
            30,
            fn () => $this->walletRepository->getByAgent($agentId)
        );
    }

    /**
     * Get available and pending balance for a wallet.
     * Cached for 30 seconds per wallet ID.
     * Busted by bustWalletCache() on any credit/debit.
     *
     * @param  string $walletId
     * @return array{available_balance: float, pending_balance: float, total_holds: float}
     */
    public function getBalance(string $walletId): array
    {
        return Cache::remember(
            "wallet:{$walletId}:balance",
            30,
            function () use ($walletId) {
                $wallet = $this->walletRepository->findOrFail($walletId);
                $activeHoldsTotal = $this->walletRepository->getActiveHolds($walletId)->sum('amount');
                return [
                    'available_balance' => (float) $wallet->available_balance,
                    'pending_balance'   => (float) $wallet->pending_balance,
                    'total_holds'       => (float) $activeHoldsTotal,
                ];
            }
        );
    }

    /**
     * Get active holds for a wallet.
     *
     * @param  string $walletId
     * @return Collection<WalletHold>
     */
    public function getHolds(string $walletId): Collection
    {
        return $this->walletRepository->getActiveHolds($walletId);
    }

    /**
     * Credit a wallet and bust its balance/wallet-list cache.
     *
     * @param  string $walletId
     * @param  float  $amount
     * @param  string $reason
     * @return void
     */
    public function credit(string $walletId, float $amount, string $reason = ''): void
    {
        $this->walletRepository->credit($walletId, $amount, $reason);
        $this->bustWalletCache($walletId);
    }

    /**
     * Debit a wallet and bust its balance/wallet-list cache.
     *
     * @param  string $walletId
     * @param  float  $amount
     * @param  string $reason
     * @return void
     *
     * @throws \App\Modules\Wallet\Exceptions\InsufficientBalanceException
     */
    public function debit(string $walletId, float $amount, string $reason = ''): void
    {
        $this->walletRepository->debit($walletId, $amount, $reason);
        $this->bustWalletCache($walletId);
    }

    /**
     * Bust all wallet cache entries for a given wallet.
     * Called after any balance mutation (credit, debit, adjustment).
     *
     * @param  string $walletId
     * @return void
     */
    public function bustWalletCache(string $walletId): void
    {
        Cache::forget("wallet:{$walletId}:balance");

        // Also bust the agent-level wallets list so the next GET /wallets reflects reality.
        // We look up the agent_id from the wallet.
        $wallet = $this->walletRepository->find($walletId);
        if ($wallet) {
            Cache::forget("agent:{$wallet->agent_id}:wallets");
        }
    }

    /**
     * Place a hold on a wallet.
     *
     * @param  string      $walletId
     * @param  float       $amount
     * @param  string      $reason
     * @param  string|null $referenceId
     * @return WalletHold
     */
    public function placeHold(string $walletId, float $amount, string $reason, ?string $referenceId = null): WalletHold
    {
        return $this->walletRepository->placeHold($walletId, $amount, $reason, $referenceId);
    }

    /**
     * Release a hold.
     *
     * @param  string $holdId
     * @return void
     */
    public function releaseHold(string $holdId): void
    {
        $this->walletRepository->releaseHold($holdId);
    }

    /**
     * Convert a hold into an actual debit.
     *
     * @param  string $holdId
     * @return void
     */
    public function convertHoldToDebit(string $holdId): void
    {
        $this->walletRepository->convertHoldToDebit($holdId);
    }

    /**
     * Perform an admin-controlled wallet adjustment.
     *
     * This is a high-risk operation and must be guarded by RBAC at the
     * controller/request layer. Uses the repository's updateBalance()
     * method, which handles pessimistic locking and versioning.
     *
     * @param  string $walletId
     * @param  string $direction 'credit' or 'debit'
     * @param  float  $amount    Positive amount
     * @param  string $reason
     * @param  string $adminId
     * @return Wallet
     */
    public function adjustBalance(
        string $walletId,
        string $direction,
        float $amount,
        string $reason,
        string $adminId
    ): Wallet {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Adjustment amount must be greater than zero.');
        }

        if (!in_array($direction, ['credit', 'debit'], true)) {
            throw new InvalidArgumentException('Direction must be either credit or debit.');
        }

        $signedAmount = $direction === 'credit' ? $amount : -$amount;

        $this->walletRepository->updateBalance($walletId, $signedAmount, 'available_balance');

        $wallet = $this->walletRepository->findOrFail($walletId);

        event(new WalletAdjustmentPerformed($wallet, $amount, $direction, $reason, $adminId));

        return $wallet;
    }

    /**
     * Increment a wallet's pending_balance (used when a YC Collection is submitted
     * but not yet confirmed — shows users their expected incoming balance).
     *
     * @param  string $walletId
     * @param  float  $amount
     * @return void
     */
    public function incrementPendingBalance(string $walletId, float $amount): void
    {
        $this->walletRepository->updateBalance($walletId, $amount, 'pending_balance');
    }

    /**
     * Decrement a wallet's pending_balance (called on Collection.FAILED to
     * release a reserved pending balance that will never arrive).
     *
     * @param  string $walletId
     * @param  float  $amount
     * @return void
     */
    public function decrementPendingBalance(string $walletId, float $amount): void
    {
        $this->walletRepository->updateBalance($walletId, -$amount, 'pending_balance');
    }

    /**
     * Settle a pending credit: convert pending_balance → available_balance.
     * Called when COLLECTION.COMPLETE webhook confirms funds received.
     *
     * @param  string $walletId
     * @param  float  $amount
     * @return void
     */
    public function settlePendingCredit(string $walletId, float $amount): void
    {
        $this->walletRepository->updateBalance($walletId, -$amount, 'pending_balance');
        $this->walletRepository->updateBalance($walletId, $amount,  'available_balance');
    }
}

