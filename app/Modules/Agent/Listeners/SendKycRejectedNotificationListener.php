<?php

namespace App\Modules\Agent\Listeners;

use App\Modules\Admin\Services\AuditService;
use App\Modules\Agent\Events\KycRejected;
use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Notify the agent when their KYC submission is rejected, with rejection reason.
 * Also writes an immutable audit log entry.
 *
 * Uses NotificationJob for both email and in-app delivery.
 */
class SendKycRejectedNotificationListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * @param  AuditService  $auditService
     */
    public function __construct(
        protected AuditService $auditService
    ) {}

    /**
     * Handle the KycRejected event.
     *
     * @param  KycRejected  $event
     * @return void
     */
    public function handle(KycRejected $event): void
    {
        $agent   = $event->agent;
        $kycCase = $event->kycCase;
        $reason  = $event->reason;

        Log::info('KYC rejected — sending notification', [
            'agent_id' => $agent->id,
            'case_id'  => $kycCase->id,
            'reason'   => $reason,
        ]);

        // ─ Email + in-app notification ────────────────────────────────────────
        try {
            $subject = 'BlocPoint: KYC Application Not Approved';
            $body    = "Hello {$agent->first_name},\n\nUnfortunately, your KYC application could not be approved.\n\nReason: {$reason}\n\nYou are welcome to resubmit with the correct documents. If you believe this is an error, contact support@blocpoint.app.";

            if ($agent->email) {
                NotificationJob::dispatch($agent, 'kyc_rejected', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'kyc_rejected', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendKycRejectedNotificationListener: notification failed', [
                'agent_id' => $agent->id, 'error' => $e->getMessage(),
            ]);
        }

        // ─ Audit log ──────────────────────────────────────────────────────────
        try {
            $this->auditService->log(
                action: 'KycRejected',
                actor: null,
                subject: $kycCase,
                newValues: [
                    'agent_id'    => $agent->id,
                    'reason'      => $reason,
                    'rejected_at' => now()->toIso8601String(),
                ],
            );
        } catch (\Throwable $e) {
            Log::error('SendKycRejectedNotificationListener: audit log failed', [
                'agent_id' => $agent->id, 'error' => $e->getMessage(),
            ]);
        }
    }
}
