<?php

namespace App\Modules\Transaction\Repositories;

use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Models\TransactionState;
use App\Repositories\RepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Contract for transaction data access.
 */
interface TransactionRepositoryInterface extends RepositoryInterface
{
    /**
     * Find a transaction by its unique reference.
     *
     * @param  string $reference
     * @return Transaction|null
     */
    public function findByReference(string $reference): ?Transaction;

    /**
     * Get paginated transaction history for an agent.
     *
     * @param  string $agentId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function getAgentHistory(string $agentId, int $perPage = 15): LengthAwarePaginator;

    /**
     * Get paginated transactions by type and/or status.
     *
     * @param  array  $filters  ['type' => ..., 'status' => ..., 'agent_id' => ...]
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function filter(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Transition a transaction to a new status and record the state change.
     *
     * @param  Transaction  $transaction
     * @param  string       $newStatus
     * @param  string|null  $reason
     * @param  string|null  $actorId
     * @param  string       $actorType  agent|admin|system
     * @return Transaction
     */
    public function transition(
        Transaction $transaction,
        string $newStatus,
        ?string $reason = null,
        ?string $actorId = null,
        string $actorType = 'system'
    ): Transaction;
}
