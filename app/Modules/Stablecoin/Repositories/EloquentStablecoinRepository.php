<?php

namespace App\Modules\Stablecoin\Repositories;

use App\Modules\Stablecoin\Models\StablecoinOrder;
use App\Repositories\BaseRepository;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Eloquent implementation of StablecoinRepositoryInterface.
 */
class EloquentStablecoinRepository extends BaseRepository implements StablecoinRepositoryInterface
{
    public function __construct(StablecoinOrder $model)
    {
        parent::__construct($model);
    }

    /**
     * Find an order by its Yellow Card order ID.
     *
     * @param  string $ycOrderId
     * @return StablecoinOrder|null
     */
    public function findByYcOrderId(string $ycOrderId): ?StablecoinOrder
    {
        return $this->model->where('yellow_card_order_id', $ycOrderId)->first();
    }

    /**
     * Find an order by its parent transaction ID.
     *
     * @param  string $transactionId
     * @return StablecoinOrder|null
     */
    public function findByTransactionId(string $transactionId): ?StablecoinOrder
    {
        return $this->model->where('transaction_id', $transactionId)->first();
    }

    /**
     * Get all orders for an agent, newest first.
     *
     * @param  string $agentId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function listForAgent(string $agentId, int $perPage = 20): LengthAwarePaginator
    {
        return $this->model
            ->whereHas('transaction', fn ($q) => $q->where('agent_id', $agentId))
            ->latest()
            ->paginate($perPage);
    }
}
