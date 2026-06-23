<?php

namespace App\Modules\Dispute\Repositories;

use App\Modules\Dispute\Models\Dispute;
use App\Modules\Dispute\Models\DisputeMessage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * DisputeRepositoryInterface — data access contract for the Dispute module.
 *
 * Implementing this interface against Eloquent means the service layer
 * is fully decoupled from the persistence mechanism. If the module is
 * ever extracted to a microservice, swap in an HttpDisputeRepository.
 */
interface DisputeRepositoryInterface
{
    /**
     * Persist a new dispute record.
     *
     * @param  array  $data  Keys: transaction_id, agent_id, dispute_type, description
     * @return Dispute
     */
    public function create(array $data): Dispute;

    /**
     * Find a dispute by its UUID. Throws ModelNotFoundException if absent.
     *
     * @param  string  $id
     * @return Dispute
     */
    public function find(string $id): Dispute;

    /**
     * Paginated dispute list for an agent with optional filters.
     *
     * @param  string  $agentId
     * @param  array   $filters  status, dispute_type
     * @param  int     $perPage
     * @return LengthAwarePaginator
     */
    public function findForAgent(string $agentId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Paginated dispute list for admin with optional filters.
     *
     * @param  array  $filters  status, agent_id, dispute_type, assigned_to
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function findAll(array $filters = [], int $perPage = 25): LengthAwarePaginator;

    /**
     * Update a dispute's attributes.
     *
     * @param  string  $id
     * @param  array   $data
     * @return Dispute
     */
    public function update(string $id, array $data): Dispute;

    /**
     * Append a message to the dispute's communication log.
     *
     * @param  string  $disputeId
     * @param  array   $data  Keys: sender_type, sender_id, body, attachments
     * @return DisputeMessage
     */
    public function addMessage(string $disputeId, array $data): DisputeMessage;

    /**
     * Retrieve all messages for a dispute in chronological order.
     *
     * @param  string  $disputeId
     * @return Collection<int, DisputeMessage>
     */
    public function getMessages(string $disputeId): Collection;

    /**
     * Check whether an open dispute already exists for this transaction.
     *
     * @param  string  $transactionId
     * @return bool
     */
    public function hasOpenDisputeForTransaction(string $transactionId): bool;
}
