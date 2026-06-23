<?php

namespace App\Modules\Agent\Listeners;

use App\Modules\Admin\Services\AuditService;
use App\Modules\Agent\Events\KycSubmitted;
use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Acknowledge KYC submission to the agent and write audit log.
 * Uses NotificationJob for both email and in-app delivery.
 */
class SendKycSubmittedNotificationListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * @param  AuditService  $auditService
     */
    public function __construct(
        protected AuditService $auditService
    ) {}

    /**
     * Handle the KycSubmitted event.
     *
     * @param  KycSubmitted  $event
     * @return void
     */
    public function handle(KycSubmitted $event): void
    {
        $agent   = $event->agent;
        $kycCase = $event->kycCase;

        Log::info('KYC submitted — sending acknowledgement', [
            'agent_id' => $agent->id,
            'case_id'  => $kycCase->id,
        ]);

        // ─ Email + in-app acknowledgement ──────────────────────────────────────
        try {
            $subject = 'BlocPoint: KYC Documents Received';
            $body    = "Hello {$agent->first_name},\n\nWe have received your KYC documents (Case: {$kycCase->id}). Your application is now under review.\n\nOur team will process your application within 1-3 business days. You will receive a notification once a decision has been made.";

            if ($agent->email) {
                NotificationJob::dispatch($agent, 'kyc_submitted', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'kyc_submitted', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendKycSubmittedNotificationListener: notification failed', [
                'agent_id' => $agent->id, 'error' => $e->getMessage(),
            ]);
        }

        // ─ Audit log ──────────────────────────────────────────────────────────
        try {
            $this->auditService->log(
                action: 'KycSubmitted',
                actor: null,
                subject: $kycCase,
                newValues: [
                    'agent_id'     => $agent->id,
                    'submitted_at' => now()->toIso8601String(),
                ],
            );
        } catch (\Throwable $e) {
            Log::error('SendKycSubmittedNotificationListener: audit log failed', [
                'agent_id' => $agent->id, 'error' => $e->getMessage(),
            ]);
        }
    }
}
