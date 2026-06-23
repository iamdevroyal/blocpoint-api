<?php

namespace App\Modules\Auth\Listeners;

use App\Modules\Auth\Events\DeviceRegistered;
use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Alert the agent when a new device is linked to their account.
 *
 * Critical security notification — always sends email + in-app regardless
 * of routine preference settings (users should always know about new devices).
 * Uses NotificationJob for non-blocking delivery.
 */
class SendDeviceRegistrationAlertListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the DeviceRegistered event.
     *
     * @param  DeviceRegistered  $event
     * @return void
     */
    public function handle(DeviceRegistered $event): void
    {
        $agent  = $event->agent->loadMissing('profile');
        $device = $event->device;

        Log::info('New device registered for agent', [
            'agent_id'     => $agent->id,
            'device_id'    => $device->device_id,
            'device_model' => $device->device_model,
            'at'           => now()->toIso8601String(),
        ]);

        try {
            $model   = $device->device_model ?? 'Unknown Device';
            $subject = '🔐 BlocPoint: New Device Registered';
            $body    = "Hello {$agent->first_name},\n\nA new device has been linked to your BlocPoint account.\n\nDevice: {$model}\nRegistered At: " . now()->format('d M Y, g:ia') . " WAT\n\nIf you registered this device, no action is needed.\n\nIf you did NOT register this device, contact support@blocpoint.app immediately.";

            $email = $agent->email ?? $agent->profile?->email;

            if ($email) {
                NotificationJob::dispatch($agent, 'device_registered', AppNotification::CHANNEL_EMAIL, $email, $body, $subject);
            }
            NotificationJob::dispatch($agent, 'device_registered', AppNotification::CHANNEL_IN_APP, $agent->id, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendDeviceRegistrationAlertListener: notification failed', [
                'agent_id' => $agent->id,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
