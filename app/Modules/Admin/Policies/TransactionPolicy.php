<?php

namespace App\Modules\Admin\Policies;

use App\Modules\Admin\Models\AdminUser;

class TransactionPolicy
{
    public function before(AdminUser $actor): ?bool
    {
        return $actor->hasSuperAdminRole() ? true : null;
    }

    /**
     * Any admin with transactions.view permission can see the transaction list.
     */
    public function viewAny(AdminUser $actor): bool
    {
        return $actor->hasPermission('transactions.view');
    }

    /**
     * Only finance or super_admin can trigger a reversal.
     * This is high-risk and requires 2FA confirmation upstream.
     */
    public function reverse(AdminUser $actor): bool
    {
        return $actor->hasPermission('transactions.reverse');
    }
}
