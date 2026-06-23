<?php

namespace App\Modules\Admin\Events;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AdminUserCreated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  AdminUser  $adminUser  The newly created admin user
     */
    public function __construct(
        public readonly AdminUser $adminUser
    ) {
    }
}
