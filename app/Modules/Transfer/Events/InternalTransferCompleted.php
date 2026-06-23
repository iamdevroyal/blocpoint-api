<?php

namespace App\Modules\Transfer\Events;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when an internal P2P transfer completes.
 *
 * Listeners: (pending from Notification module — notify sender + recipient)
 */
class InternalTransferCompleted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Transaction $senderTransaction,
        public readonly string      $senderWalletId,
        public readonly string      $recipientWalletId,
        public readonly float       $amount
    ) {}
}
