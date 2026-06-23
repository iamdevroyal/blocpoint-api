<?php

namespace App\Modules\Wallet\Repositories;

use App\Modules\Wallet\Models\Wallet;
use App\Modules\Wallet\Models\WalletHold;
use App\Repositories\RepositoryInterface;
use Illuminate\Support\Collection;

/**
 * Contract for wallet data access.
 * Implementations must use pessimistic locking for balance mutations
 * to prevent double-spend and race conditions.
 */
interface WalletRepositoryInterface extends RepositoryInterface
{
    /**
     * Find an agent's wallet by agent ID and currency (read-only).
     *
     * @param  string $agentId
     * @param  string $currency
     * @return Wallet|null
     */
    public function findByAgentAndCurrency(string $agentId, string $currency = 'NGN'): ?Wallet;

    /**
     * Get all wallets for an agent (read-only).
     *
     * @param  string $agentId
     * @return Collection<Wallet>
     */
    public function getByAgent(string $agentId): Collection;

    /**
     * Find an agent's wallet by agent ID and currency, with a pessimistic lock.
     *
     * @param  string $agentId
     * @param  string $currency
     * @return Wallet|null
     */
    public function findForUpdate(string $agentId, string $currency = 'NGN'): ?Wallet;

    /**
     * Find a wallet by its ID with a pessimistic lock.
     *
     * @param  string $walletId
     * @return Wallet
     */
    public function findByIdForUpdate(string $walletId): Wallet;

    /**
     * Credit a wallet (increase available balance).
     *
     * @param  string $walletId
     * @param  float  $amount
     * @param  string $reason
     * @return void
     */
    public function credit(string $walletId, float $amount, string $reason = ''): void;

    /**
     * Debit a wallet (decrease available balance).
     * Throws InsufficientBalanceException if insufficient funds.
     *
     * @param  string $walletId
     * @param  float  $amount
     * @param  string $reason
     * @return void
     *
     * @throws \App\Modules\Wallet\Exceptions\InsufficientBalanceException
     */
    public function debit(string $walletId, float $amount, string $reason = ''): void;

    /**
     * Increment or decrement wallet balance.
     *
     * @param  string $walletId
     * @param  float  $amount   Positive = credit, negative = debit
     * @param  string $column   'available_balance' or 'pending_balance'
     * @return void
     */
    public function updateBalance(string $walletId, float $amount, string $column = 'available_balance'): void;

    /**
     * Place a hold on a wallet's available balance.
     *
     * @param  string      $walletId
     * @param  float       $amount
     * @param  string      $reason
     * @param  string|null $referenceId
     * @return WalletHold
     */
    public function placeHold(string $walletId, float $amount, string $reason, ?string $referenceId = null): WalletHold;

    /**
     * Release a hold — return the amount to available balance.
     *
     * @param  string $holdId
     * @return void
     */
    public function releaseHold(string $holdId): void;

    /**
     * Convert a hold into an actual debit — the amount stays out of the wallet.
     *
     * @param  string $holdId
     * @return void
     */
    public function convertHoldToDebit(string $holdId): void;

    /**
     * Get all active holds for a wallet.
     *
     * @param  string $walletId
     * @return Collection<WalletHold>
     */
    public function getActiveHolds(string $walletId): Collection;

    /**
     * Find a wallet by its unique wallet_tag.
     * Used for P2P recipient resolution during wallet-to-wallet transfers.
     *
     * @param  string $tag  e.g. 'BLP-FX9K2-NGN'
     * @return Wallet|null
     */
    public function findByTag(string $tag): ?Wallet;

    /**
     * Return the list of currency codes for which the agent already has a wallet.
     * Used by the available-currencies endpoint to compute the difference set.
     *
     * @param  string $agentId
     * @return array<string>  e.g. ['NGN', 'KES']
     */
    public function getAgentCurrencies(string $agentId): array;

    /**
     * Generate a unique wallet tag for the given currency.
     * Retries until a tag not already present in the wallets table is produced.
     *
     * @param  string $currency  e.g. 'NGN'
     * @return string  e.g. 'BLP-FX9K2-NGN'
     */
    public function generateUniqueTag(string $currency): string;
}
