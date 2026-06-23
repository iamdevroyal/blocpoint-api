<?php

namespace App\Modules\Admin\Policies;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\SystemConfig;

class ConfigPolicy
{
    /**
     * Only super_admin can read or update system configuration.
     */
    public function before(AdminUser $actor): ?bool
    {
        return $actor->hasSuperAdminRole() ? true : null;
    }

    public function viewAny(AdminUser $actor): bool { return false; }
    public function update(AdminUser $actor, SystemConfig $config): bool { return false; }
}
