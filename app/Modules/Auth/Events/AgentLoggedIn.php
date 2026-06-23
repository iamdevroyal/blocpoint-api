<?php

namespace App\Modules\Auth\Events;

use App\Modules\Agent\Models\Agent;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AgentLoggedIn
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  Agent   $agent     The authenticated agent
     * @param  string  $deviceId  The device fingerprint used for this session
     * @param  string  $ip        The client IP address for audit purposes
     */
    public function __construct(
        public readonly Agent $agent,
        public readonly string $deviceId,
        public readonly string $ip = ''
    ) {
    }
}
