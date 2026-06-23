<?php

namespace App\Modules\Agent\Listeners;

use App\Modules\Admin\Services\AuditService;
use App\Modules\Agent\Events\KycApproved;
use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Notify the agent when their KYC submission is approved.
 * Also activates the account and writes an audit log.
 *
 * Uses NotificationJob for both email and in-app delivery.
 */
class SendKycApprovedNotificationListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * @param  AuditService  $auditService
     */
    public function __construct(
        protected AuditService $auditService
    ) {}

    /**
     * Handle the KycApproved event.
     *
     * @param  KycApproved  $event
     * @return void
     */
    public function handle(KycApproved $event): void
    {
        $agent   = $event->agent;
        $kycCase = $event->kycCase;

        // ─ Activate the agent if they were still pending KYC ─────────────────
        if ($agent->status === 'pending_kyc') {
            $agent->update(['status' => 'active']);
        }

        Log::info('KYC approved — agent activated', [
            'agent_id' => $agent->id,
            'case_id'  => $kycCase->id,
        ]);

        // ─ Email + in-app notification ────────────────────────────────────────
        try {
            $subject = '✅ BlocPoint: KYC Approved!';
            $body    = "Congratulations {$agent->first_name}!\n\nYour identity verification (KYC) has been approved. Your BlocPoint account is now fully active and you can access all features.\n\nWelcome aboard!";

            if ($agent->email) {
                NotificationJob::dispatch($agent, 'kyc_approved', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'kyc_approved', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendKycApprovedNotificationListener: notification failed', [
                'agent_id' => $agent->id, 'error' => $e->getMessage(),
            ]);
        }

        // ─ Audit log ──────────────────────────────────────────────────────────
        try {
            $this->auditService->log(
                action: 'KycApproved',
                actor: null,
                subject: $kycCase,
                newValues: [
                    'agent_id'    => $agent->id,
                    'case_id'     => $kycCase->id,
                    'approved_at' => now()->toIso8601String(),
                ],
            );
        } catch (\Throwable $e) {
            Log::error('SendKycApprovedNotificationListener: audit log failed', [
                'agent_id' => $agent->id, 'error' => $e->getMessage(),
            ]);
        }
    }
}
