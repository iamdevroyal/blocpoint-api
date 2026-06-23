<?php

namespace App\Modules\Transfer\Events;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a NIP transfer is initiated.
 *
 * Listeners: (pending from Notification module — send transfer notification)
 */
class TransferInitiated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Transaction $transaction,
        public readonly string      $bankCode,
        public readonly string      $accountNumber
    ) {}
}
