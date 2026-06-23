<?php

namespace App\Modules\Auth\Listeners;

use App\Modules\Admin\Services\AuditService;
use App\Modules\Auth\Events\AdminLoggedIn;
use Illuminate\Support\Facades\Log;

/**
 * LogAdminLoginListener — persist an immutable audit log entry for every admin login.
 *
 * Writes to the Admin module's AuditLog model via AuditService, providing
 * a tamper-evident record of who logged in, from which IP, and when.
 */
class LogAdminLoginListener
{
    /**
     * @param  AuditService  $auditService  Injected by the service container
     */
    public function __construct(
        protected AuditService $auditService
    ) {}

    /**
     * Handle the AdminLoggedIn event.
     *
     * Writes both a structured log line AND a database audit record.
     * The database record is the authoritative immutable audit trail.
     *
     * @param  AdminLoggedIn  $event
     * @return void
     */
    public function handle(AdminLoggedIn $event): void
    {
        // Structured application log for observability (Datadog, ELK, etc.)
        Log::channel('admin')->info('Admin login', [
            'admin_id' => $event->adminUser->id,
            'email'    => $event->adminUser->email,
            'ip'       => $event->ip,
            'at'       => now()->toIso8601String(),
        ]);

        // Immutable database audit record via Admin module's AuditService
        try {
            $this->auditService->log(
                action: 'AdminLoggedIn',
                actor: $event->adminUser,         // admin is both actor and subject
                subject: $event->adminUser,
                newValues: [
                    'ip'         => $event->ip,
                    'logged_at'  => now()->toIso8601String(),
                ],
            );
        } catch (\Throwable $e) {
            // Never block a login because audit logging failed
            Log::error('LogAdminLoginListener: failed to write audit record', [
                'admin_id' => $event->adminUser->id,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
