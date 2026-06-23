<?php

namespace App\Modules\Transaction\Repositories;

use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Models\TransactionState;
use App\Repositories\BaseRepository;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Eloquent implementation of TransactionRepositoryInterface.
 */
class EloquentTransactionRepository extends BaseRepository implements TransactionRepositoryInterface
{
    public function __construct(Transaction $model)
    {
        parent::__construct($model);
    }

    /**
     * Find a transaction by its unique reference.
     *
     * @param  string $reference
     * @return Transaction|null
     */
    public function findByReference(string $reference): ?Transaction
    {
        return $this->model->where('reference', $reference)->first();
    }

    /**
     * Get paginated transaction history for an agent with optional filters.
     *
     * @param  string      $agentId
     * @param  int         $perPage
     * @param  string|null $currency   ISO-4217 code (e.g. 'NGN')
     * @param  string|null $type       Transaction type constant (e.g. 'conversion')
     * @param  string|null $direction  'debit' | 'credit'
     * @param  string|null $dateFrom   YYYY-MM-DD
     * @param  string|null $dateTo     YYYY-MM-DD
     * @return LengthAwarePaginator
     */
    public function getAgentHistory(
        string  $agentId,
        int     $perPage   = 15,
        ?string $currency  = null,
        ?string $type      = null,
        ?string $direction = null,
        ?string $dateFrom  = null,
        ?string $dateTo    = null
    ): LengthAwarePaginator {
        return $this->model
            ->where('agent_id', $agentId)
            ->when($currency,  fn($q) => $q->where('currency',  strtoupper($currency)))
            ->when($type,      fn($q) => $q->where('type',      $type))
            ->when($direction, fn($q) => $q->where('direction', $direction))
            ->when($dateFrom,  fn($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo,    fn($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    /**
     * Return all matching transactions as a flat Collection for CSV export.
     * Same filters as getAgentHistory but without pagination.
     *
     * @param  string      $agentId
     * @param  string|null $currency
     * @param  string|null $type
     * @param  string|null $direction
     * @param  string|null $dateFrom
     * @param  string|null $dateTo
     * @return \Illuminate\Support\Collection
     */
    public function getAgentHistoryForExport(
        string  $agentId,
        ?string $currency  = null,
        ?string $type      = null,
        ?string $direction = null,
        ?string $dateFrom  = null,
        ?string $dateTo    = null
    ): \Illuminate\Support\Collection {
        return $this->model
            ->where('agent_id', $agentId)
            ->when($currency,  fn($q) => $q->where('currency',  strtoupper($currency)))
            ->when($type,      fn($q) => $q->where('type',      $type))
            ->when($direction, fn($q) => $q->where('direction', $direction))
            ->when($dateFrom,  fn($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo,    fn($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Get paginated transactions filtered by type, status, agent, or date range.
     *
     * @param  array  $filters
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function filter(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->model->newQuery();

        if (isset($filters['agent_id'])) {
            $query->where('agent_id', $filters['agent_id']);
        }
        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['from'])) {
            $query->where('created_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->where('created_at', '<=', $filters['to']);
        }

        return $query->orderByDesc('created_at')->paginate($perPage);
    }

    /**
     * Transition a transaction to a new status and record in transaction_states.
     *
     * @param  Transaction  $transaction
     * @param  string       $newStatus
     * @param  string|null  $reason
     * @param  string|null  $actorId
     * @param  string       $actorType
     * @return Transaction
     */
    public function transition(
        Transaction $transaction,
        string $newStatus,
        ?string $reason = null,
        ?string $actorId = null,
        string $actorType = 'system'
    ): Transaction {
        $oldStatus = $transaction->status;

        $transaction->update(['status' => $newStatus]);

        TransactionState::create([
            'transaction_id' => $transaction->id,
            'from_status'    => $oldStatus,
            'to_status'      => $newStatus,
            'reason'         => $reason,
            'actor_id'       => $actorId,
            'actor_type'     => $actorType,
        ]);

        return $transaction->fresh();
    }
}
