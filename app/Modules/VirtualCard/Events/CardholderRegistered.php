<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCardholder;

class CardholderRegistered
{
    public function __construct(public readonly VirtualCardholder $cardholder) {}
}
