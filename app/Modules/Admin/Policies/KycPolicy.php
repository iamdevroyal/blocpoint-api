<?php

namespace App\Modules\Admin\Policies;

use App\Modules\Admin\Models\AdminUser;

class KycPolicy
{
    /**
     * Super admins can always approve/reject KYC.
     */
    public function before(AdminUser $actor): ?bool
    {
        return $actor->hasSuperAdminRole() ? true : null;
    }

    /**
     * Only kyc_reviewer and super_admin can approve KYC cases.
     */
    public function approve(AdminUser $actor): bool
    {
        return $actor->hasPermission('kyc.approve');
    }

    /**
     * Only kyc_reviewer and super_admin can reject KYC cases.
     */
    public function reject(AdminUser $actor): bool
    {
        return $actor->hasPermission('kyc.reject');
    }

    /**
     * Any admin can view the KYC queue.
     */
    public function viewAny(AdminUser $actor): bool
    {
        return $actor->hasPermission('kyc.view');
    }
}
