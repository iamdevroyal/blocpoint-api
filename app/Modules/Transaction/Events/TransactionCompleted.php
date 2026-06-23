<?php

namespace App\Modules\Transaction\Events;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a transaction completes successfully.
 *
 * Listeners:
 * - Ledger module: PostLedgerEntryListener (pending from Ledger module)
 * - Notification module: SendCompletedNotificationListener (pending from Notification module)
 */
class TransactionCompleted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Transaction $transaction
    ) {}
}
