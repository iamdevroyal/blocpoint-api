<?php

namespace App\Modules\Transaction\Events;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a transaction is created (status: pending).
 *
 * Listeners: (pending from Notification module — send pending notification)
 */
class TransactionCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Transaction $transaction
    ) {}
}
