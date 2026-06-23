<?php

namespace App\Modules\GiftCard\Repositories;

use App\Modules\GiftCard\Models\GiftCard;
use App\Modules\GiftCard\Models\GiftCardOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface GiftCardRepositoryInterface
{
    public function getActiveCatalog(): Collection;

    /**
     * Admin catalog listing including inactive cards and inventory counts.
     *
     * @return Collection
     */
    public function getAdminCatalog(): Collection;
    
    public function findCardById(string $cardId): ?GiftCard;
    
    public function createCard(array $data): GiftCard;

    /**
     * Upload inventory codes for a gift card, returning added and skipped counts.
     *
     * @param  string $cardId
     * @param  array  $codes
     * @return array{added:int,skipped:int}
     */
    public function uploadInventory(string $cardId, array $codes): array;

    /**
     * Toggle the active flag for a gift card.
     *
     * @param  string $cardId
     * @return GiftCard
     */
    public function toggleStatus(string $cardId): GiftCard;
    
    public function allocateInventory(string $cardId, int $quantity, string $orderId): array;
    
    public function getAvailableInventoryCount(string $cardId): int;
    
    public function createOrder(array $data): GiftCardOrder;
    
    public function updateOrderStatus(string $orderId, string $status): bool;
    
    public function getUserOrders(string $agentId, int $perPage = 15): LengthAwarePaginator;

    /**
     * Admin listing of orders with filters.
     *
     * Supported filters:
     * - agent_id
     * - status
     * - from (date)
     * - to   (date)
     *
     * @param  array $filters
     * @param  int   $perPage
     * @return LengthAwarePaginator
     */
    public function listOrders(array $filters = [], int $perPage = 25): LengthAwarePaginator;
}
