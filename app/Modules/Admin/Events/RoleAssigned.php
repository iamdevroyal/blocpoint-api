<?php

namespace App\Modules\Admin\Events;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RoleAssigned
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  AdminUser  $adminUser  The admin user receiving the role
     * @param  Role       $role       The role being assigned
     */
    public function __construct(
        public readonly AdminUser $adminUser,
        public readonly Role $role
    ) {
    }
}
