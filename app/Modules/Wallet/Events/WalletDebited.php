<?php

namespace App\Modules\Wallet\Events;

use App\Modules\Wallet\Models\Wallet;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired after a wallet is debited.
 * Listeners: PostLedgerEntryOnWalletDebitedListener
 */
class WalletDebited
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Wallet $wallet,
        public readonly float  $amount,
        public readonly string $reason
    ) {}
}
