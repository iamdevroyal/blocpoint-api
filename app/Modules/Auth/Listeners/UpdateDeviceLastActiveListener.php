<?php

namespace App\Modules\Auth\Listeners;

use App\Modules\Auth\Events\AgentLoggedIn;
use App\Modules\Auth\Models\Device;

class UpdateDeviceLastActiveListener
{
    /**
     * Update the device's last_active_at timestamp after a successful login.
     *
     * This keeps accurate records of when each bound device was last used,
     * which is useful for security auditing and inactive device cleanup.
     *
     * @param  AgentLoggedIn  $event
     * @return void
     */
    public function handle(AgentLoggedIn $event): void
    {
        Device::where('device_id', $event->deviceId)
            ->where('agent_id', $event->agent->id)
            ->update(['last_active_at' => now()]);
    }
}
