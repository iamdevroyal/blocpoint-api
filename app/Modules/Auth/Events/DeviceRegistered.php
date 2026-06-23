<?php

namespace App\Modules\Auth\Events;

use App\Modules\Agent\Models\Agent;
use App\Modules\Auth\Models\Device;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DeviceRegistered
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public readonly Device $device,
        public readonly Agent $agent
    ) {
    }
}
