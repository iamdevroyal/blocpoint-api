<?php

namespace App\Modules\Transfer\Events;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when an external NIP transfer completes successfully.
 *
 * Listeners:
 * - Notification module: SendTransferReceiptListener (pending)
 */
class TransferCompleted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Transaction $transaction,
        public readonly string      $sessionId
    ) {}
}
