<?php

namespace App\Modules\GiftCard\Repositories;

use App\Modules\GiftCard\Models\GiftCard;
use App\Modules\GiftCard\Models\GiftCardInventory;
use App\Modules\GiftCard\Models\GiftCardOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class EloquentGiftCardRepository implements GiftCardRepositoryInterface
{
    /**
     * Return all active gift cards with their available inventory count.
     */
    public function getActiveCatalog(): Collection
    {
        return GiftCard::where('is_active', true)
            ->withCount(['inventory as available_count' => function ($query) {
                $query->where('status', 'available');
            }])
            ->orderBy('name')
            ->get();
    }

    /**
     * {@inheritdoc}
     */
    public function getAdminCatalog(): Collection
    {
        return GiftCard::withCount([
                'inventory as available_count' => function ($query) {
                    $query->where('status', 'available');
                },
                'inventory as sold_count'      => function ($query) {
                    $query->where('status', 'sold');
                },
            ])
            ->latest()
            ->get();
    }

    /**
     * Find an active gift card by its UUID.
     *
     * @param  string $cardId
     * @return GiftCard|null
     */
    public function findCardById(string $cardId): ?GiftCard
    {
        return GiftCard::where('id', $cardId)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Return the number of available inventory items for a card.
     *
     * @param  string $cardId
     * @return int
     */
    public function getAvailableInventoryCount(string $cardId): int
    {
        return GiftCardInventory::where('gift_card_id', $cardId)
            ->where('status', 'available')
            ->count();
    }

    /**
     * Atomically allocate `$quantity` inventory items for an order,
     * marking them as 'sold' and linking them to the transaction.
     *
     * @param  string $cardId
     * @param  int    $quantity
     * @param  string $orderId   The gift_card_order's UUID
     * @return array  Array of ['code' => ..., 'pin' => ...]
     *
     * @throws \Exception  When not enough available inventory
     */
    public function allocateInventory(string $cardId, int $quantity, string $orderId): array
    {
        // Lock rows for the allocation to prevent double-allocation
        $items = GiftCardInventory::where('gift_card_id', $cardId)
            ->where('status', 'available')
            ->lockForUpdate()
            ->limit($quantity)
            ->get();

        if ($items->count() < $quantity) {
            throw new \Exception("Inventory allocation race condition: could not allocate {$quantity} codes.");
        }

        $codes = [];
        foreach ($items as $item) {
            $item->update([
                'status'         => 'sold',
                'transaction_id' => $orderId,
            ]);
            $codes[] = [
                'code' => $item->card_code,
                'pin'  => $item->pin,
            ];
        }

        return $codes;
    }

    /**
     * Create a new gift card product.
     *
     * @param  array $data
     * @return GiftCard
     */
    public function createCard(array $data): GiftCard
    {
        return GiftCard::create($data);
    }

    /**
     * Upload inventory codes for a gift card, returning added and skipped counts.
     *
     * @param  string $cardId
     * @param  array  $codes
     * @return array{added:int,skipped:int}
     */
    public function uploadInventory(string $cardId, array $codes): array
    {
        $card   = GiftCard::findOrFail($cardId);
        $added  = 0;
        $skipped = 0;

        DB::transaction(function () use ($codes, $card, &$added, &$skipped) {
            foreach ($codes as $item) {
                $exists = GiftCardInventory::where('card_code', $item['code'])->exists();

                if ($exists) {
                    $skipped++;
                    continue;
                }

                GiftCardInventory::create([
                    'gift_card_id' => $card->id,
                    'card_code'    => $item['code'],
                    'pin'          => $item['pin'] ?? null,
                    'status'       => 'available',
                ]);

                $added++;
            }
        });

        return ['added' => $added, 'skipped' => $skipped];
    }

    /**
     * Toggle the active flag for a gift card.
     *
     * @param  string $cardId
     * @return GiftCard
     */
    public function toggleStatus(string $cardId): GiftCard
    {
        $card = GiftCard::findOrFail($cardId);
        $card->update(['is_active' => !$card->is_active]);

        return $card->fresh();
    }

    /**
     * Create a new gift card order record.
     *
     * @param  array $data
     * @return GiftCardOrder
     */
    public function createOrder(array $data): GiftCardOrder
    {
        return GiftCardOrder::create($data);
    }

    /**
     * Update the status of a gift card order.
     *
     * @param  string $orderId
     * @param  string $status
     * @return bool
     */
    public function updateOrderStatus(string $orderId, string $status): bool
    {
        return (bool) GiftCardOrder::where('id', $orderId)
            ->update(['status' => $status]);
    }

    /**
     * Return paginated order history for a specific agent.
     *
     * @param  string $agentId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function getUserOrders(string $agentId, int $perPage = 15): LengthAwarePaginator
    {
        return GiftCardOrder::where('agent_id', $agentId)
            ->with(['giftCard'])
            ->latest()
            ->paginate($perPage);
    }

    /**
     * {@inheritdoc}
     */
    public function listOrders(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = GiftCardOrder::query()->with(['giftCard', 'agent']);

        if (!empty($filters['agent_id'])) {
            $query->where('agent_id', $filters['agent_id']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['from'])) {
            $from = Carbon::parse($filters['from'])->startOfDay();
            $query->where('created_at', '>=', $from);
        }

        if (!empty($filters['to'])) {
            $to = Carbon::parse($filters['to'])->endOfDay();
            $query->where('created_at', '<=', $to);
        }

        return $query->orderByDesc('created_at')->paginate($perPage);
    }
}
