<?php

namespace App\Modules\Dispute\Events;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Dispute\Models\Dispute;

/**
 * DisputeClosed — fired when an admin hard-closes a dispute.
 *
 * Listeners:
 * - WriteDisputeAuditLogListener  (AuditService persistence)
 */
class DisputeClosed
{
    /**
     * @param  Dispute    $dispute
     * @param  AdminUser  $admin   The admin who closed it
     */
    public function __construct(
        public readonly Dispute   $dispute,
        public readonly AdminUser $admin,
    ) {}
}
