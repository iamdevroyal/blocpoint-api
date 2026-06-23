<?php

namespace App\Modules\Dispute\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Dispute\Events\DisputeOpened;
use App\Modules\Dispute\Models\Dispute;
use App\Modules\Dispute\Models\DisputeMessage;
use App\Modules\Dispute\Repositories\DisputeRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

/**
 * DisputeService — core dispute lifecycle management.
 *
 * Handles case creation and the agent-facing communication log.
 * Admin resolution workflow is in ResolutionService.
 */
class DisputeService
{
    /**
     * @param  DisputeRepositoryInterface  $repository
     */
    public function __construct(
        protected DisputeRepositoryInterface $repository
    ) {}

    /**
     * Open a new dispute for a transaction.
     *
     * Validates:
     * - The transaction belongs to the agent
     * - There is no existing open/under_review dispute for this transaction
     *
     * @param  Agent   $agent
     * @param  array   $data  Keys: transaction_id, dispute_type, description
     * @return Dispute
     *
     * @throws ValidationException If a duplicate open dispute exists
     * @throws ValidationException If the transaction does not belong to the agent
     */
    public function openDispute(Agent $agent, array $data): Dispute
    {
        // Guard: transaction must belong to this agent
        $transactionBelongsToAgent = \Illuminate\Support\Facades\DB::connection('core')
            ->table('transactions')
            ->where('id', $data['transaction_id'])
            ->where('agent_id', $agent->id)
            ->exists();

        if (!$transactionBelongsToAgent) {
            throw ValidationException::withMessages([
                'transaction_id' => ['This transaction does not belong to your account.'],
            ]);
        }

        // Guard: no duplicate open dispute on the same transaction
        if ($this->repository->hasOpenDisputeForTransaction($data['transaction_id'])) {
            throw ValidationException::withMessages([
                'transaction_id' => ['An open dispute already exists for this transaction.'],
            ]);
        }

        $dispute = $this->repository->create([
            'transaction_id' => $data['transaction_id'],
            'agent_id'       => $agent->id,
            'dispute_type'   => $data['dispute_type'],
            'description'    => $data['description'],
            'status'         => 'open',
        ]);

        // Initial agent message — the description becomes the first log entry
        $this->repository->addMessage($dispute->id, [
            'sender_type' => 'agent',
            'sender_id'   => $agent->id,
            'body'        => $data['description'],
            'attachments' => $data['attachments'] ?? null,
        ]);

        // Notify listeners (mail confirmation to agent, audit log)
        event(new DisputeOpened($dispute, $agent));

        return $dispute->load('messages');
    }

    /**
     * Retrieve a single dispute with its message thread.
     * Ensures the dispute belongs to the requesting agent.
     *
     * @param  string  $disputeId
     * @param  string  $agentId   Pass null to skip agent ownership check (admin use)
     * @return Dispute
     *
     * @throws ValidationException If the dispute does not belong to the agent
     */
    public function getDispute(string $disputeId, ?string $agentId = null): Dispute
    {
        $dispute = $this->repository->find($disputeId);

        if ($agentId !== null && $dispute->agent_id !== $agentId) {
            throw ValidationException::withMessages([
                'dispute_id' => ['You do not have access to this dispute.'],
            ]);
        }

        return $dispute;
    }

    /**
     * Paginated list of disputes for an agent.
     *
     * @param  string  $agentId
     * @param  array   $filters  Optional: status, dispute_type
     * @return LengthAwarePaginator
     */
    public function listForAgent(string $agentId, array $filters = []): LengthAwarePaginator
    {
        return $this->repository->findForAgent($agentId, $filters);
    }

    /**
     * Append a message from an agent to the dispute communication log.
     *
     * @param  Dispute  $dispute
     * @param  Agent    $agent
     * @param  string   $body
     * @param  array    $attachments  Optional file URLs
     * @return DisputeMessage
     *
     * @throws ValidationException If the dispute is already resolved/closed
     */
    public function addAgentMessage(Dispute $dispute, Agent $agent, string $body, array $attachments = []): DisputeMessage
    {
        if ($dispute->isResolved()) {
            throw ValidationException::withMessages([
                'dispute_id' => ['This dispute has already been resolved and cannot receive new messages.'],
            ]);
        }

        return $this->repository->addMessage($dispute->id, [
            'sender_type' => 'agent',
            'sender_id'   => $agent->id,
            'body'        => $body,
            'attachments' => empty($attachments) ? null : $attachments,
        ]);
    }
}
