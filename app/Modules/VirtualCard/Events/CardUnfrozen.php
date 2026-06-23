<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;

class CardUnfrozen
{
    public function __construct(public readonly VirtualCard $card) {}
}
