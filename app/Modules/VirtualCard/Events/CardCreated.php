<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;

class CardCreated
{
    public function __construct(public readonly VirtualCard $card) {}
}
