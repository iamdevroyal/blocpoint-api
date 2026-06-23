<?php

namespace App\Modules\VirtualCard\Repositories;

use App\Modules\VirtualCard\Models\VirtualCard;
use App\Modules\VirtualCard\Models\VirtualCardholder;
use App\Modules\VirtualCard\Models\VirtualCardTransaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Contract for virtual card data access.
 * Enables swapping the Eloquent implementation with an API-backed one
 * if Blocpoint migrates to microservices in the future.
 */
interface VirtualCardRepositoryInterface
{
    // ─── Cardholder ───────────────────────────────────────────────────────────

    /**
     * Find a cardholder profile by agent ID and provider.
     *
     * @param  string $agentId
     * @param  string $provider
     * @return VirtualCardholder|null
     */
    public function findCardholderByAgent(string $agentId, string $provider = 'bridgecard'): ?VirtualCardholder;

    /**
     * Find a cardholder by the provider's own cardholder ID.
     *
     * @param  string $providerCardholderId
     * @return VirtualCardholder|null
     */
    public function findCardholderByProviderId(string $providerCardholderId): ?VirtualCardholder;

    /**
     * Create a new cardholder record.
     *
     * @param  array $data
     * @return VirtualCardholder
     */
    public function createCardholder(array $data): VirtualCardholder;

    /**
     * Update a cardholder record.
     *
     * @param  string $id
     * @param  array  $data
     * @return VirtualCardholder
     */
    public function updateCardholder(string $id, array $data): VirtualCardholder;

    // ─── Cards ────────────────────────────────────────────────────────────────

    /**
     * Get all active cards for an agent.
     *
     * @param  string $agentId
     * @return Collection<int, VirtualCard>
     */
    public function findCardsByAgent(string $agentId): Collection;

    /**
     * Find a card by its internal UUID.
     *
     * @param  string $id
     * @return VirtualCard|null
     */
    public function findCard(string $id): ?VirtualCard;

    /**
     * Find a card by the provider's card ID.
     *
     * @param  string $providerCardId
     * @return VirtualCard|null
     */
    public function findCardByProviderId(string $providerCardId): ?VirtualCard;

    /**
     * Create a new virtual card record.
     *
     * @param  array $data
     * @return VirtualCard
     */
    public function createCard(array $data): VirtualCard;

    /**
     * Update card fields (status, balance, etc).
     *
     * @param  string $id    Internal card UUID
     * @param  array  $data  Fields to update
     * @return VirtualCard
     */
    public function updateCard(string $id, array $data): VirtualCard;

    // ─── Transactions ─────────────────────────────────────────────────────────

    /**
     * Create a new card transaction record.
     *
     * @param  array $data
     * @return VirtualCardTransaction
     */
    public function createTransaction(array $data): VirtualCardTransaction;

    /**
     * Find a transaction by client reference.
     *
     * @param  string $clientReference
     * @return VirtualCardTransaction|null
     */
    public function findTransactionByClientRef(string $clientReference): ?VirtualCardTransaction;

    /**
     * Update a transaction record.
     *
     * @param  string $id
     * @param  array  $data
     * @return VirtualCardTransaction
     */
    public function updateTransaction(string $id, array $data): VirtualCardTransaction;

    /**
     * Get paginated transactions for a card.
     *
     * @param  string $cardId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function getCardTransactions(string $cardId, int $perPage = 20): LengthAwarePaginator;
}
