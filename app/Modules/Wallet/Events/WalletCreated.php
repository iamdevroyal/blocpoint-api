<?php

namespace App\Modules\Wallet\Events;

use App\Modules\Wallet\Models\Wallet;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a new wallet is created (e.g. during agent registration).
 */
class WalletCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Wallet $wallet
    ) {}
}
