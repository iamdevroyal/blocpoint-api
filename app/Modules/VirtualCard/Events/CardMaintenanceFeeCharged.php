<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;

class CardMaintenanceFeeCharged
{
    public function __construct(
        public readonly VirtualCard $card,
        public readonly int $amountCents,
    ) {}
}
