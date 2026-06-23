<?php

namespace App\Modules\Transaction\Events;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a transaction fails.
 *
 * Listeners:
 * - Notification module: SendFailedNotificationListener (pending from Notification module)
 */
class TransactionFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Transaction $transaction,
        public readonly string      $reason
    ) {}
}
