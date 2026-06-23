<?php

namespace App\Modules\Wallet\Events;

use App\Modules\Wallet\Models\WalletHold;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a hold is released or converted.
 */
class HoldReleased
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly WalletHold $hold
    ) {}
}
