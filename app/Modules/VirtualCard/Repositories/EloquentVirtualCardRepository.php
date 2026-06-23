<?php

namespace App\Modules\VirtualCard\Repositories;

use App\Modules\VirtualCard\Models\VirtualCard;
use App\Modules\VirtualCard\Models\VirtualCardholder;
use App\Modules\VirtualCard\Models\VirtualCardTransaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Eloquent implementation of VirtualCardRepositoryInterface.
 */
class EloquentVirtualCardRepository implements VirtualCardRepositoryInterface
{
    // ─── Cardholder ───────────────────────────────────────────────────────────

    /**
     * Find a cardholder for a given agent and provider.
     *
     * @param  string $agentId
     * @param  string $provider
     * @return VirtualCardholder|null
     */
    public function findCardholderByAgent(string $agentId, string $provider = 'bridgecard'): ?VirtualCardholder
    {
        return VirtualCardholder::on('core')
            ->where('agent_id', $agentId)
            ->where('provider', $provider)
            ->first();
    }

    /**
     * Find a cardholder by the provider's own cardholder ID.
     *
     * @param  string $providerCardholderId
     * @return VirtualCardholder|null
     */
    public function findCardholderByProviderId(string $providerCardholderId): ?VirtualCardholder
    {
        return VirtualCardholder::on('core')
            ->where('provider_cardholder_id', $providerCardholderId)
            ->first();
    }

    /**
     * Create a new cardholder record.
     *
     * @param  array $data
     * @return VirtualCardholder
     */
    public function createCardholder(array $data): VirtualCardholder
    {
        return VirtualCardholder::on('core')->create($data);
    }

    /**
     * Update a cardholder record by its UUID.
     *
     * @param  string $id
     * @param  array  $data
     * @return VirtualCardholder
     */
    public function updateCardholder(string $id, array $data): VirtualCardholder
    {
        $cardholder = VirtualCardholder::on('core')->findOrFail($id);
        $cardholder->update($data);
        return $cardholder->fresh();
    }

    // ─── Cards ────────────────────────────────────────────────────────────────

    /**
     * Get all non-deleted cards for an agent, newest first.
     *
     * @param  string $agentId
     * @return Collection<int, VirtualCard>
     */
    public function findCardsByAgent(string $agentId): Collection
    {
        return VirtualCard::on('core')
            ->with('cardholder')
            ->where('agent_id', $agentId)
            ->where('is_deleted', false)
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Find a card by its internal UUID.
     *
     * @param  string $id
     * @return VirtualCard|null
     */
    public function findCard(string $id): ?VirtualCard
    {
        return VirtualCard::on('core')->find($id);
    }

    /**
     * Find a card by the provider-assigned card ID.
     *
     * @param  string $providerCardId
     * @return VirtualCard|null
     */
    public function findCardByProviderId(string $providerCardId): ?VirtualCard
    {
        return VirtualCard::on('core')
            ->where('provider_card_id', $providerCardId)
            ->first();
    }

    /**
     * Create a new virtual card record.
     *
     * @param  array $data
     * @return VirtualCard
     */
    public function createCard(array $data): VirtualCard
    {
        return VirtualCard::on('core')->create($data);
    }

    /**
     * Update a card record by its UUID.
     *
     * @param  string $id
     * @param  array  $data
     * @return VirtualCard
     */
    public function updateCard(string $id, array $data): VirtualCard
    {
        $card = VirtualCard::on('core')->findOrFail($id);
        $card->update($data);
        return $card->fresh();
    }

    // ─── Transactions ─────────────────────────────────────────────────────────

    /**
     * Create a new card transaction record.
     *
     * @param  array $data
     * @return VirtualCardTransaction
     */
    public function createTransaction(array $data): VirtualCardTransaction
    {
        return VirtualCardTransaction::on('core')->create($data);
    }

    /**
     * Find a transaction by the client-generated reference.
     *
     * @param  string $clientReference
     * @return VirtualCardTransaction|null
     */
    public function findTransactionByClientRef(string $clientReference): ?VirtualCardTransaction
    {
        return VirtualCardTransaction::on('core')
            ->where('client_transaction_reference', $clientReference)
            ->first();
    }

    /**
     * Update a card transaction record.
     *
     * @param  string $id
     * @param  array  $data
     * @return VirtualCardTransaction
     */
    public function updateTransaction(string $id, array $data): VirtualCardTransaction
    {
        $transaction = VirtualCardTransaction::on('core')->findOrFail($id);
        $transaction->update($data);
        return $transaction->fresh();
    }

    /**
     * Get paginated transactions for a card, newest first.
     *
     * @param  string $cardId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function getCardTransactions(string $cardId, int $perPage = 20): LengthAwarePaginator
    {
        return VirtualCardTransaction::on('core')
            ->where('virtual_card_id', $cardId)
            ->orderByDesc('transaction_date')
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }
}
