<?php

namespace App\Modules\Dispute\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Dispute\Events\DisputeClosed;
use App\Modules\Dispute\Events\DisputeResolved;
use App\Modules\Dispute\Models\Dispute;
use App\Modules\Dispute\Models\DisputeMessage;
use App\Modules\Dispute\Repositories\DisputeRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

/**
 * ResolutionService — admin-facing dispute workflow.
 *
 * Handles assignment, resolution, and closure.
 * When resolution = 'refunded', delegates to RefundService.
 */
class ResolutionService
{
    /**
     * @param  DisputeRepositoryInterface  $repository
     * @param  RefundService               $refundService
     */
    public function __construct(
        protected DisputeRepositoryInterface $repository,
        protected RefundService $refundService
    ) {}

    /**
     * Assign a dispute to an admin operator and mark it as under_review.
     *
     * @param  Dispute    $dispute
     * @param  AdminUser  $admin
     * @return Dispute
     *
     * @throws ValidationException If the dispute is already resolved/closed
     */
    public function assign(Dispute $dispute, AdminUser $admin): Dispute
    {
        if ($dispute->isResolved()) {
            throw ValidationException::withMessages([
                'dispute_id' => ['Cannot assign a resolved or closed dispute.'],
            ]);
        }

        return $this->repository->update($dispute->id, [
            'assigned_to' => $admin->id,
            'status'      => 'under_review',
        ]);
    }

    /**
     * Resolve a dispute with an outcome.
     *
     * Sets resolution, resolution_notes, resolved_at, and status → resolved.
     * If resolution = 'refunded', triggers RefundService::processRefund().
     * Dispatches DisputeResolved event after commit.
     *
     * @param  Dispute    $dispute
     * @param  AdminUser  $admin
     * @param  string     $resolution       One of: refunded | rejected | no_action
     * @param  string     $resolutionNotes  Human-readable explanation
     * @return Dispute
     *
     * @throws ValidationException If the dispute is already resolved/closed
     */
    public function resolve(Dispute $dispute, AdminUser $admin, string $resolution, string $resolutionNotes): Dispute
    {
        if ($dispute->isResolved()) {
            throw ValidationException::withMessages([
                'dispute_id' => ['This dispute has already been resolved.'],
            ]);
        }

        $dispute = $this->repository->update($dispute->id, [
            'status'           => 'resolved',
            'resolution'       => $resolution,
            'resolution_notes' => $resolutionNotes,
            'resolved_at'      => now(),
            'assigned_to'      => $admin->id,
        ]);

        // Append an admin message summarising the resolution
        $this->repository->addMessage($dispute->id, [
            'sender_type' => 'admin',
            'sender_id'   => $admin->id,
            'body'        => "Dispute resolved. Outcome: {$resolution}. {$resolutionNotes}",
            'attachments' => null,
        ]);

        // Process wallet refund if applicable
        if ($resolution === 'refunded') {
            $this->refundService->processRefund($dispute);
        }

        event(new DisputeResolved($dispute, $admin, $resolution));

        return $dispute->load('messages');
    }

    /**
     * Hard-close a dispute (no further action possible).
     *
     * Typically used for disputes that were already resolved or withdrawn.
     *
     * @param  Dispute    $dispute
     * @param  AdminUser  $admin
     * @return Dispute
     */
    public function close(Dispute $dispute, AdminUser $admin): Dispute
    {
        $dispute = $this->repository->update($dispute->id, [
            'status'      => 'closed',
            'assigned_to' => $admin->id,
        ]);

        event(new DisputeClosed($dispute, $admin));

        return $dispute;
    }

    /**
     * Paginated full dispute list for admin with optional filters.
     *
     * @param  array  $filters  Optional: status, agent_id, dispute_type, assigned_to
     * @return LengthAwarePaginator
     */
    public function listAll(array $filters = []): LengthAwarePaginator
    {
        return $this->repository->findAll($filters);
    }

    /**
     * Append an admin message to the dispute communication log.
     *
     * @param  Dispute    $dispute
     * @param  AdminUser  $admin
     * @param  string     $body
     * @param  array      $attachments
     * @return DisputeMessage
     *
     * @throws ValidationException If the dispute is closed/resolved
     */
    public function addAdminMessage(Dispute $dispute, AdminUser $admin, string $body, array $attachments = []): DisputeMessage
    {
        if ($dispute->status === 'closed') {
            throw ValidationException::withMessages([
                'dispute_id' => ['This dispute is closed and cannot receive new messages.'],
            ]);
        }

        return $this->repository->addMessage($dispute->id, [
            'sender_type' => 'admin',
            'sender_id'   => $admin->id,
            'body'        => $body,
            'attachments' => empty($attachments) ? null : $attachments,
        ]);
    }
}
