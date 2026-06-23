<?php

namespace App\Modules\Auth\Listeners;

use App\Modules\Admin\Services\AuditService;
use App\Modules\Auth\Events\SuspiciousLoginDetected;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as NotificationFacade;

/**
 * LogSuspiciousLoginListener — alert the agent and write an audit record.
 *
 * Triggered when a login succeeds from a device this agent hasn't used before.
 * Delivers an email security alert (the Notification module will supersede this
 * with SMS once built) and creates an immutable audit record.
 */
class LogSuspiciousLoginListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * @param  AuditService  $auditService
     */
    public function __construct(
        protected AuditService $auditService
    ) {}

    /**
     * Handle the SuspiciousLoginDetected event.
     *
     * @param  SuspiciousLoginDetected  $event
     * @return void
     */
    public function handle(SuspiciousLoginDetected $event): void
    {
        $agent = $event->agent->loadMissing('profile');

        Log::warning('Suspicious login detected', [
            'agent_id'  => $agent->id,
            'phone'     => $agent->phone,
            'device_id' => $event->deviceId,
            'ip'        => $event->ip,
            'at'        => now()->toIso8601String(),
        ]);

        // ── Security alert email to agent ──────────────────────────────────
        // Uses mail notification until the Notification module (SMS) is built.
        // The agent model must use the Notifiable trait.
        try {
            if ($agent->profile?->email) {
                $agent->notify(new class($event->ip, $event->deviceId) extends Notification {
                    use Queueable;

                    public function __construct(
                        private readonly string $ip,
                        private readonly string $deviceId
                    ) {}

                    public function via(mixed $notifiable): array
                    {
                        return ['mail'];
                    }

                    public function toMail(mixed $notifiable): MailMessage
                    {
                        return (new MailMessage)
                            ->subject('⚠️ Security Alert — New Device Login on Your BlocPoint Account')
                            ->greeting("Hello {$notifiable->phone}!")
                            ->line('A login was detected from a **new device** on your account.')
                            ->line("**IP Address:** {$this->ip}")
                            ->line('**Time:** ' . now()->toDateTimeString() . ' WAT')
                            ->line('If this was you, no action is needed.')
                            ->line('**If this was NOT you**, please contact support immediately and change your PIN.')
                            ->action('Contact Support', url('/support'));
                    }
                });
            }
        } catch (\Throwable $e) {
            Log::error('LogSuspiciousLoginListener: email notification failed', [
                'agent_id' => $agent->id,
                'error'    => $e->getMessage(),
            ]);
        }

        // ── Audit log entry ────────────────────────────────────────────────
        try {
            $this->auditService->log(
                action: 'SuspiciousLoginDetected',
                actor: null,            // system-generated flag
                subject: $agent,
                newValues: [
                    'device_id' => $event->deviceId,
                    'ip'        => $event->ip,
                    'detected_at' => now()->toIso8601String(),
                ],
            );
        } catch (\Throwable $e) {
            Log::error('LogSuspiciousLoginListener: audit log write failed', [
                'agent_id' => $agent->id,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
