<?php

namespace App\Modules\Dispute\Repositories;

use App\Modules\Dispute\Models\Dispute;
use App\Modules\Dispute\Models\DisputeMessage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * EloquentDisputeRepository — Eloquent implementation of DisputeRepositoryInterface.
 *
 * All queries use the 'core' database connection via the Dispute model.
 */
class EloquentDisputeRepository implements DisputeRepositoryInterface
{
    /**
     * Persist a new dispute record.
     *
     * @param  array  $data
     * @return Dispute
     */
    public function create(array $data): Dispute
    {
        return Dispute::create($data);
    }

    /**
     * Find a dispute by UUID. Eager-loads messages for detail views.
     *
     * @param  string  $id
     * @return Dispute
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function find(string $id): Dispute
    {
        return Dispute::with('messages')->findOrFail($id);
    }

    /**
     * Paginated dispute list for an agent with optional filters.
     *
     * @param  string  $agentId
     * @param  array   $filters  Optional: status, dispute_type
     * @param  int     $perPage
     * @return LengthAwarePaginator
     */
    public function findForAgent(string $agentId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Dispute::forAgent($agentId)->orderByDesc('created_at');

        if (!empty($filters['status'])) {
            $query->byStatus($filters['status']);
        }

        if (!empty($filters['dispute_type'])) {
            $query->where('dispute_type', $filters['dispute_type']);
        }

        return $query->paginate($perPage);
    }

    /**
     * Paginated full dispute list for admin with optional filters.
     *
     * @param  array  $filters  Optional: status, agent_id, dispute_type, assigned_to
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function findAll(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Dispute::with('agent')->orderByDesc('created_at');

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['agent_id'])) {
            $query->where('agent_id', $filters['agent_id']);
        }

        if (!empty($filters['dispute_type'])) {
            $query->where('dispute_type', $filters['dispute_type']);
        }

        if (!empty($filters['assigned_to'])) {
            $query->where('assigned_to', $filters['assigned_to']);
        }

        return $query->paginate($perPage);
    }

    /**
     * Update a dispute's attributes and return the refreshed model.
     *
     * @param  string  $id
     * @param  array   $data
     * @return Dispute
     */
    public function update(string $id, array $data): Dispute
    {
        $dispute = Dispute::findOrFail($id);
        $dispute->update($data);
        return $dispute->refresh();
    }

    /**
     * Append a message to the dispute communication log.
     *
     * @param  string  $disputeId
     * @param  array   $data  Keys: sender_type, sender_id, body, attachments
     * @return DisputeMessage
     */
    public function addMessage(string $disputeId, array $data): DisputeMessage
    {
        return DisputeMessage::create(array_merge($data, ['dispute_id' => $disputeId]));
    }

    /**
     * Retrieve all messages for a dispute in chronological order.
     *
     * @param  string  $disputeId
     * @return Collection<int, DisputeMessage>
     */
    public function getMessages(string $disputeId): Collection
    {
        return DisputeMessage::where('dispute_id', $disputeId)
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Check if an open dispute already exists for a transaction.
     *
     * @param  string  $transactionId
     * @return bool
     */
    public function hasOpenDisputeForTransaction(string $transactionId): bool
    {
        return Dispute::where('transaction_id', $transactionId)
            ->whereIn('status', ['open', 'under_review'])
            ->exists();
    }
}
