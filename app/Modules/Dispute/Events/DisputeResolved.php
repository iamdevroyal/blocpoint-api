<?php

namespace App\Modules\Dispute\Events;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Dispute\Models\Dispute;

/**
 * DisputeResolved — fired when an admin resolves a dispute.
 *
 * Listeners:
 * - NotifyAgentDisputeResolvedListener  (mail outcome to agent)
 * - WriteDisputeAuditLogListener        (AuditService persistence)
 */
class DisputeResolved
{
    /**
     * @param  Dispute    $dispute
     * @param  AdminUser  $admin       The admin who resolved it
     * @param  string     $resolution  refunded | rejected | no_action
     */
    public function __construct(
        public readonly Dispute   $dispute,
        public readonly AdminUser $admin,
        public readonly string    $resolution,
    ) {}
}
