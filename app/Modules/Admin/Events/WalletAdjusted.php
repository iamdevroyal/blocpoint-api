<?php

namespace App\Modules\Admin\Events;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Wallet\Models\Wallet;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * WalletAdjusted — bridges WalletAdjustmentPerformed into the Admin audit domain.
 */
class WalletAdjusted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly AdminUser $admin,
        public readonly Wallet    $wallet,
        public readonly float     $amount,
        public readonly string    $direction,
        public readonly string    $reason,
    ) {}
}


