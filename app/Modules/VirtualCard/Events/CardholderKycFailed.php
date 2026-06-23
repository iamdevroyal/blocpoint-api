<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCardholder;

class CardholderKycFailed
{
    public function __construct(
        public readonly VirtualCardholder $cardholder,
        public readonly string            $reason,
    ) {}
}
