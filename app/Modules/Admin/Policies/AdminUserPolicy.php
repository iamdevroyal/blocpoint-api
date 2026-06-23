<?php

namespace App\Modules\Admin\Policies;

use App\Modules\Admin\Models\AdminUser;

class AdminUserPolicy
{
    /**
     * Only super_admin can view/manage other admin users.
     */
    public function before(AdminUser $actor): ?bool
    {
        return $actor->hasSuperAdminRole() ? true : null;
    }

    public function viewAny(AdminUser $actor): bool  { return false; }
    public function view(AdminUser $actor, AdminUser $target): bool { return false; }
    public function create(AdminUser $actor): bool { return false; }
    public function update(AdminUser $actor, AdminUser $target): bool { return false; }
    public function suspend(AdminUser $actor, AdminUser $target): bool { return false; }
}
