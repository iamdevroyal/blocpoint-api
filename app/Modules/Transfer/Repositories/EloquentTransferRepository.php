<?php

namespace App\Modules\Transfer\Repositories;

use App\Modules\Transfer\Models\Transfer;
use App\Repositories\BaseRepository;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Eloquent implementation of TransferRepositoryInterface.
 */
class EloquentTransferRepository extends BaseRepository implements TransferRepositoryInterface
{
    public function __construct(Transfer $model)
    {
        parent::__construct($model);
    }

    /**
     * Find a transfer by its parent transaction ID.
     *
     * @param  string $transactionId
     * @return Transfer|null
     */
    public function findByTransactionId(string $transactionId): ?Transfer
    {
        return $this->model->where('transaction_id', $transactionId)->first();
    }

    /**
     * Find a transfer by its NIP session ID.
     *
     * @param  string $sessionId
     * @return Transfer|null
     */
    public function findBySessionId(string $sessionId): ?Transfer
    {
        return $this->model->where('session_id', $sessionId)->first();
    }

    /**
     * {@inheritdoc}
     */
    public function filter(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = $this->model->newQuery()->with('transaction');

        if (!empty($filters['agent_id'])) {
            $agentId = $filters['agent_id'];
            $query->whereHas('transaction', fn ($q) => $q->where('agent_id', $agentId));
        }

        if (!empty($filters['bank_code'])) {
            $query->where('bank_code', $filters['bank_code']);
        }

        if (!empty($filters['account_number'])) {
            $query->where('account_number', $filters['account_number']);
        }

        if (!empty($filters['status'])) {
            $status = $filters['status'];
            $query->whereHas('transaction', fn ($q) => $q->where('status', $status));
        }

        if (!empty($filters['type'])) {
            $type = $filters['type'];
            $query->whereHas('transaction', fn ($q) => $q->where('type', $type));
        }

        return $query->orderByDesc('created_at')->paginate($perPage);
    }
}
