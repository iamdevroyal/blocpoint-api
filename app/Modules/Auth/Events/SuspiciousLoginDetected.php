<?php

namespace App\Modules\Auth\Events;

use App\Modules\Agent\Models\Agent;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SuspiciousLoginDetected
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public readonly Agent $agent,
        public readonly string $deviceId,
        public readonly string $ip
    ) {
    }
}
