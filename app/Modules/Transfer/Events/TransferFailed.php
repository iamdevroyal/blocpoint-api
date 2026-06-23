<?php

namespace App\Modules\Transfer\Events;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when an external NIP transfer fails.
 *
 * Listeners:
 * - Notification module: SendTransferFailedAlertListener (pending)
 */
class TransferFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Transaction $transaction,
        public readonly string      $reason
    ) {}
}
