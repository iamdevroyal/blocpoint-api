<?php

namespace App\Modules\Auth\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Auth\Events\DeviceRegistered;
use App\Modules\Auth\Models\Device;
use Illuminate\Validation\ValidationException;

class DeviceService
{
    /**
     * Register a new device or update an existing one for an agent.
     *
     * @param  Agent   $agent
     * @param  string  $deviceId   Unique device fingerprint from the mobile app
     * @param  array   $info       Optional device metadata (model, os_version)
     * @return Device
     */
    public function registerOrUpdate(Agent $agent, string $deviceId, array $info = []): Device
    {
        $existing = Device::where('device_id', $deviceId)->first();

        // Prevent device fingerprint re-binding across accounts (security critical)
        if ($existing && $existing->agent_id !== $agent->id) {
            throw ValidationException::withMessages([
                'device_id' => ['This device is already linked to another account. Please contact support.'],
            ]);
        }

        $isNew = !$existing;

        $device = Device::updateOrCreate(
            ['device_id' => $deviceId],
            [
                'agent_id'     => $agent->id,
                'device_model' => $info['model'] ?? null,
                'os_version'   => $info['os_version'] ?? null,
                'last_active_at' => now(),
            ]
        );

        // Dispatch event only for brand-new device registrations
        if ($isNew) {
            DeviceRegistered::dispatch($device, $agent);
        }

        return $device;
    }

    /**
     * Determine whether a device fingerprint is already linked to this agent.
     *
     * @param  Agent   $agent
     * @param  string  $deviceId
     * @return bool
     */
    public function isKnownDevice(Agent $agent, string $deviceId): bool
    {
        return Device::where('agent_id', $agent->id)
            ->where('device_id', $deviceId)
            ->exists();
    }

    /**
     * Mark a device as verified (e.g., after Play Integrity passes).
     *
     * @param  string  $deviceId
     * @return void
     */
    public function markVerified(string $deviceId): void
    {
        Device::where('device_id', $deviceId)
            ->update(['is_verified' => true]);
    }
}
