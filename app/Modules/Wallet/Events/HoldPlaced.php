<?php

namespace App\Modules\Wallet\Events;

use App\Modules\Wallet\Models\WalletHold;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a hold is placed on a wallet balance.
 */
class HoldPlaced
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly WalletHold $hold
    ) {}
}
