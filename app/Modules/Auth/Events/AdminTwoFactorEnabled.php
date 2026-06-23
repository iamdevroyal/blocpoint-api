<?php

namespace App\Modules\Auth\Events;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AdminTwoFactorEnabled
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public readonly AdminUser $adminUser
    ) {
    }
}
