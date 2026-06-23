<?php

namespace App\Modules\Dispute\Events;

use App\Modules\Agent\Models\Agent;
use App\Modules\Dispute\Models\Dispute;

/**
 * DisputeOpened — fired when an agent opens a new dispute case.
 *
 * Listeners:
 * - NotifyAgentDisputeOpenedListener  (mail acknowledgement to agent)
 * - WriteDisputeAuditLogListener      (AuditService persistence)
 */
class DisputeOpened
{
    /**
     * @param  Dispute  $dispute
     * @param  Agent    $agent
     */
    public function __construct(
        public readonly Dispute $dispute,
        public readonly Agent   $agent,
    ) {}
}
