<?php

namespace App\Modules\Admin\Events;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\SystemConfig;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ConfigUpdated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  SystemConfig  $config  The config record that was changed
     * @param  AdminUser     $actor   The admin who changed it
     */
    public function __construct(
        public readonly SystemConfig $config,
        public readonly AdminUser $actor
    ) {
    }
}
