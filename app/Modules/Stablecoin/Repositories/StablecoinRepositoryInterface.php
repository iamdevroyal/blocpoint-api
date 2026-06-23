<?php

namespace App\Modules\Stablecoin\Repositories;

use App\Modules\Stablecoin\Models\StablecoinOrder;
use App\Repositories\RepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Contract for stablecoin order data access.
 */
interface StablecoinRepositoryInterface extends RepositoryInterface
{
    /**
     * Find an order by its Yellow Card order ID.
     *
     * @param  string $ycOrderId
     * @return StablecoinOrder|null
     */
    public function findByYcOrderId(string $ycOrderId): ?StablecoinOrder;

    /**
     * Find an order by its parent transaction ID.
     *
     * @param  string $transactionId
     * @return StablecoinOrder|null
     */
    public function findByTransactionId(string $transactionId): ?StablecoinOrder;

    /**
     * Get all orders for an agent.
     *
     * @param  string $agentId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function listForAgent(string $agentId, int $perPage = 20): LengthAwarePaginator;
}
