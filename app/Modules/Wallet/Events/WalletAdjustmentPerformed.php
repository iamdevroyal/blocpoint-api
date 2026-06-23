<?php

namespace App\Modules\Wallet\Events;

use App\Modules\Wallet\Models\Wallet;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when an admin performs a manual wallet adjustment.
 *
 * Downstream modules (Compliance/Reporting) can subscribe to this
 * to build audit trails, tax implications, and dashboards.
 */
class WalletAdjustmentPerformed
{
    use Dispatchable, SerializesModels;

    /**
     * @param  Wallet  $wallet
     * @param  float   $amount     Absolute amount adjusted
     * @param  string  $direction  'credit' | 'debit'
     * @param  string  $reason
     * @param  string  $adminId
     */
    public function __construct(
        public readonly Wallet $wallet,
        public readonly float  $amount,
        public readonly string $direction,
        public readonly string $reason,
        public readonly string $adminId,
    ) {}
}


