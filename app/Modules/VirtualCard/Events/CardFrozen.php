<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;

class CardFrozen
{
    public function __construct(public readonly VirtualCard $card) {}
}
