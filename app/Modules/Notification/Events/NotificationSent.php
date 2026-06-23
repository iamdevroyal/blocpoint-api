<?php

namespace App\Modules\Notification\Events;

use App\Modules\Notification\Models\AppNotification;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a notification is successfully delivered.
 */
class NotificationSent
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly AppNotification $notification
    ) {}
}
