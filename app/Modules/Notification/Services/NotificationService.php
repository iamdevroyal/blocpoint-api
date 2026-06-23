<?php

namespace App\Modules\Notification\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\AgentSettings;
use App\Mail\BlocPointMail;
use App\Modules\Notification\Events\NotificationFailed;
use App\Modules\Notification\Events\NotificationSent;
use App\Modules\Notification\Models\AppNotification;
use App\Modules\Notification\Repositories\NotificationRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Unified notification service.
 * Routes messages through SMS, Email, or Push based on channel.
 * Persists every attempt in the notifications table.
 */
class NotificationService
{
    public function __construct(
        protected NotificationRepositoryInterface $notificationRepository,
        protected SmsService                      $smsService,
        protected PushService                     $pushService
    ) {}

    /**
     * Send a notification and persist the record.
     *
     * Respects agent notification preferences from AgentSettings:
     * - in_app  → always delivered (no opt-out; it is the in-app inbox)
     * - email   → gated on notif_email (defaults to TRUE when no settings row)
     * - push    → gated on notif_push
     * - sms     → only used by OtpService; always bypasses preference check
     * - any channel with type containing 'marketing' also gates on notif_marketing
     *
     * The DB record is always created first so every notification attempt is
     * traceable. If the user has opted out, the record is marked 'skipped'.
     *
     * @param  Agent  $agent
     * @param  string $type      e.g. 'transaction_receipt', 'transfer_alert'
     * @param  string $channel   'sms' | 'email' | 'push' | 'in_app'
     * @param  string $recipient Phone, email, or device token
     * @param  string $body      Message body
     * @param  string $subject   Subject/title (for email and push)
     * @return AppNotification
     */
    public function send(
        Agent  $agent,
        string $type,
        string $channel,
        string $recipient,
        string $body,
        string $subject = ''
    ): AppNotification {
        // Always persist — gives an audit trail even for skipped notifications
        $notification = $this->notificationRepository->create([
            'agent_id'  => $agent->id,
            'type'      => $type,
            'channel'   => $channel,
            'recipient' => $recipient,
            'subject'   => $subject,
            'body'      => $body,
            'status'    => AppNotification::STATUS_PENDING,
        ]);

        // ── Preference gate ───────────────────────────────────────────────────
        // in_app is always delivered; SMS is OTP-only and bypasses user prefs.
        if (!in_array($channel, [AppNotification::CHANNEL_IN_APP, AppNotification::CHANNEL_SMS])) {
            if (!$this->isAllowedByPreferences($agent, $channel, $type)) {
                $notification->update(['status' => 'skipped']);
                Log::debug('Notification skipped by agent preference', [
                    'agent_id' => $agent->id,
                    'channel'  => $channel,
                    'type'     => $type,
                ]);
                return $notification->fresh();
            }
        }

        // Deliver
        try {
            $result = match ($channel) {
                AppNotification::CHANNEL_SMS    => $this->smsService->send($recipient, $body),
                AppNotification::CHANNEL_EMAIL  => $this->sendEmail($recipient, $subject, $body),
                AppNotification::CHANNEL_PUSH   => $this->pushService->send($recipient, $subject, $body),
                AppNotification::CHANNEL_IN_APP => ['success' => true, 'message_id' => 'in_app'],
                default                         => ['success' => false, 'message_id' => null],
            };

            $status = ($result['success'] ?? false)
                ? AppNotification::STATUS_SENT
                : AppNotification::STATUS_FAILED;

            $notification->update([
                'status'        => $status,
                'sent_at'       => $status === AppNotification::STATUS_SENT ? now() : null,
                'error_message' => $status === AppNotification::STATUS_FAILED ? 'Delivery failed' : null,
            ]);

            if ($status === AppNotification::STATUS_SENT) {
                event(new NotificationSent($notification));
            } else {
                event(new NotificationFailed($notification, 'Delivery failed'));
            }
        } catch (\Exception $e) {
            $notification->update([
                'status'        => AppNotification::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);
            event(new NotificationFailed($notification, $e->getMessage()));
            Log::error('Notification delivery error', ['id' => $notification->id, 'error' => $e->getMessage()]);
        }

        return $notification->fresh();
    }

    /**
     * Bust the notification list cache for an agent.
     * Called after a new notification is sent or one is deleted.
     *
     * @param  string $agentId
     * @return void
     */
    public function bustNotificationCache(string $agentId): void
    {
        Cache::forget("agent:{$agentId}:notifications:10");
        Cache::forget("agent:{$agentId}:notifications:20");
    }

    /**
     * Convenience: notify agent about a transaction event.
     * Sends email (branded Mailable) + in-app record.
     * SMS is reserved for OTP-only (Auth module).
     *
     * @param  Agent  $agent
     * @param  string $txnType  e.g. 'transfer', 'card_payment'
     * @param  float  $amount
     * @param  string $status   'completed' | 'failed'
     * @return AppNotification
     */
    public function notifyTransaction(Agent $agent, string $txnType, float $amount, string $status): AppNotification
    {
        $formatted = number_format($amount, 2);
        $label     = ucwords(str_replace('_', ' ', $txnType));
        $subject   = "BlocPoint: {$label} " . ucfirst($status);
        $body      = "Your {$label} of ₦{$formatted} has {$status}.\n\nIf you did not initiate this, please contact support@blocpoint.app immediately.";

        return $this->send(
            $agent,
            'transaction_receipt',
            AppNotification::CHANNEL_EMAIL,
            $agent->email,
            $body,
            $subject
        );
    }

    /**
     * Mark a notification as read.
     *
     * @param  string $id
     * @return AppNotification
     */
    public function markRead(string $id): AppNotification
    {
        return $this->notificationRepository->markRead($id);
    }

    /**
     * List notifications for an agent (paginated, newest first).
     * Cached for 3 minutes per agent.
     * Bust with bustNotificationCache() after send or delete.
     *
     * @param  string $agentId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function listForAgent(string $agentId, int $perPage = 20): LengthAwarePaginator
    {
        return Cache::remember(
            "agent:{$agentId}:notifications:{$perPage}",
            180, // 3 minutes
            fn () => $this->notificationRepository->listForAgent($agentId, $perPage)
        );
    }

    /**
     * Delete a notification for the given agent.
     * Busts the notification cache for the agent.
     *
     * @param  string $agentId
     * @param  string $id
     * @return bool
     */
    public function deleteForAgent(string $agentId, string $id): bool
    {
        $result = $this->notificationRepository->deleteForAgent($agentId, $id);
        $this->bustNotificationCache($agentId);
        return $result;
    }

    /**
     * Send a branded email using BlocPointMail Mailable.
     * Queues the Mailable for non-blocking delivery.
     *
     * @param  string $to
     * @param  string $subject
     * @param  string $body
     * @param  string $type
     * @return array
     */
    private function sendEmail(string $to, string $subject, string $body, string $type = 'general'): array
    {
        try {
            Mail::to($to)->queue(new BlocPointMail($subject, $body, $type));
            return ['success' => true, 'message_id' => 'MAIL-QUEUED-' . uniqid()];
        } catch (\Exception $e) {
            Log::error('Email queue error', ['to' => $to, 'error' => $e->getMessage()]);
            return ['success' => false, 'message_id' => null];
        }
    }
    /**
     * Check whether the agent has opted in to receive a notification
     * on the given channel, according to their AgentSettings preferences.
     *
     * Channel rules:
     *  - email  → gated on notif_email  (platform default: TRUE when no row)
     *  - push   → gated on notif_push   (platform default: TRUE when no row)
     *  - sms    → bypassed (OTP-only; caller must not pass sms for domain events)
     *  - in_app → bypassed (always delivered — no opt-out on in-app inbox)
     *
     * Marketing gate:
     *  If $type contains the word 'marketing', notif_marketing must also be true.
     *
     * Cache: uses the same 10-min Redis key written by AgentService::getSettings()
     * so we never hit the DB on every single notification delivery.
     *
     * @param  Agent  $agent
     * @param  string $channel  'email' | 'push'
     * @param  string $type     Notification type slug
     * @return bool
     */
    private function isAllowedByPreferences(Agent $agent, string $channel, string $type): bool
    {
        /** @var \App\Modules\Agent\Models\AgentSettings|null $settings */
        $settings = Cache::remember(
            "agent:{$agent->id}:settings",
            600,
            fn () => AgentSettings::on('core')->where('agent_id', $agent->id)->first()
        );

        // Marketing gate — applies to any channel if type slug contains 'marketing'
        if (str_contains(strtolower($type), 'marketing')) {
            if (!($settings?->notif_marketing ?? false)) {
                return false;
            }
        }

        // Per-channel gate (default true when no settings row: email is always on)
        return match ($channel) {
            AppNotification::CHANNEL_EMAIL => (bool) ($settings?->notif_email ?? true),
            AppNotification::CHANNEL_PUSH  => (bool) ($settings?->notif_push  ?? true),
            default                        => true,
        };
    }
}
