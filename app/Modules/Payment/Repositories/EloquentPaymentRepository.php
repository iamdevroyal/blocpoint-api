<?php

namespace App\Modules\Payment\Repositories;

use App\Modules\Payment\Models\Payment;
use App\Repositories\BaseRepository;

/**
 * Eloquent implementation of PaymentRepositoryInterface.
 */
class EloquentPaymentRepository extends BaseRepository implements PaymentRepositoryInterface
{
    public function __construct(Payment $model)
    {
        parent::__construct($model);
    }

    /**
     * Find a payment by its SoftPOS intent ID.
     *
     * @param  string $intentId
     * @return Payment|null
     */
    public function findByIntentId(string $intentId): ?Payment
    {
        return $this->model->where('intent_id', $intentId)->first();
    }

    /**
     * Find a payment by its parent transaction ID.
     *
     * @param  string $transactionId
     * @return Payment|null
     */
    public function findByTransactionId(string $transactionId): ?Payment
    {
        return $this->model->where('transaction_id', $transactionId)->first();
    }
}
