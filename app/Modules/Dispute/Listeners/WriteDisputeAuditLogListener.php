<?php

namespace App\Modules\Dispute\Listeners;

use App\Modules\Admin\Services\AuditService;
use App\Modules\Dispute\Events\DisputeClosed;
use App\Modules\Dispute\Events\DisputeOpened;
use App\Modules\Dispute\Events\DisputeResolved;
use Illuminate\Support\Facades\Log;

/**
 * WriteDisputeAuditLogListener — persists an immutable audit record for every dispute lifecycle event.
 *
 * Handles three events: DisputeOpened, DisputeResolved, DisputeClosed.
 * Uses Admin module's AuditService for the actual persistence.
 */
class WriteDisputeAuditLogListener
{
    /**
     * @param  AuditService  $auditService
     */
    public function __construct(
        protected AuditService $auditService
    ) {}

    /**
     * Handle DisputeOpened — log the case creation.
     *
     * @param  DisputeOpened  $event
     * @return void
     */
    public function handleDisputeOpened(DisputeOpened $event): void
    {
        $this->writeLog(
            action: 'DisputeOpened',
            dispute: $event->dispute,
            newValues: [
                'agent_id'     => $event->agent->id,
                'dispute_type' => $event->dispute->dispute_type,
                'opened_at'    => now()->toIso8601String(),
            ],
        );
    }

    /**
     * Handle DisputeResolved — log the resolution outcome.
     *
     * @param  DisputeResolved  $event
     * @return void
     */
    public function handleDisputeResolved(DisputeResolved $event): void
    {
        $this->writeLog(
            action: 'DisputeResolved',
            dispute: $event->dispute,
            newValues: [
                'resolved_by'      => $event->admin->id,
                'resolution'       => $event->resolution,
                'resolution_notes' => $event->dispute->resolution_notes,
                'resolved_at'      => now()->toIso8601String(),
            ],
        );
    }

    /**
     * Handle DisputeClosed — log the hard-close action.
     *
     * @param  DisputeClosed  $event
     * @return void
     */
    public function handleDisputeClosed(DisputeClosed $event): void
    {
        $this->writeLog(
            action: 'DisputeClosed',
            dispute: $event->dispute,
            newValues: [
                'closed_by' => $event->admin->id,
                'closed_at' => now()->toIso8601String(),
            ],
        );
    }

    /**
     * Write an audit log entry via AuditService, swallowing any errors.
     *
     * @param  string                              $action
     * @param  \App\Modules\Dispute\Models\Dispute $dispute
     * @param  array                               $newValues
     * @return void
     */
    private function writeLog(string $action, \App\Modules\Dispute\Models\Dispute $dispute, array $newValues): void
    {
        try {
            $this->auditService->log(
                action: $action,
                actor: null,
                subject: $dispute,
                newValues: $newValues,
            );
        } catch (\Throwable $e) {
            Log::error("WriteDisputeAuditLogListener ({$action}): audit write failed", [
                'dispute_id' => $dispute->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}
