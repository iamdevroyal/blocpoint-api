<?php

namespace App\Modules\GiftCard\Events;

use App\Modules\GiftCard\Models\GiftCardOrder;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GiftCardOrdered
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public GiftCardOrder $order,
        public array $codes
    ) {}
}
