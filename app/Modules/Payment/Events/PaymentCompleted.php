<?php

namespace App\Modules\Payment\Events;

use App\Modules\Payment\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a SoftPOS payment is confirmed and wallet is credited.
 *
 * Listeners:
 * - Notification module: SendTransactionReceiptListener (pending)
 */
class PaymentCompleted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Payment $payment
    ) {}
}
