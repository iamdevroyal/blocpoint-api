<?php

namespace App\Modules\Payment\Repositories;

use App\Modules\Payment\Models\Payment;
use App\Repositories\RepositoryInterface;

/**
 * Contract for payment data access.
 */
interface PaymentRepositoryInterface extends RepositoryInterface
{
    /**
     * Find a payment by its SoftPOS intent ID.
     *
     * @param  string $intentId
     * @return Payment|null
     */
    public function findByIntentId(string $intentId): ?Payment;

    /**
     * Find a payment by its parent transaction ID.
     *
     * @param  string $transactionId
     * @return Payment|null
     */
    public function findByTransactionId(string $transactionId): ?Payment;
}
