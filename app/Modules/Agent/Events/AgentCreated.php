<?php

namespace App\Modules\Agent\Events;

use App\Modules\Agent\Models\Agent;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a new agent account is created (triggered by Auth module registration).
 */
class AgentCreated
{
    use Dispatchable, SerializesModels;

    /**
     * @param  Agent  $agent  The newly created agent
     */
    public function __construct(
        public readonly Agent $agent
    ) {}
}
