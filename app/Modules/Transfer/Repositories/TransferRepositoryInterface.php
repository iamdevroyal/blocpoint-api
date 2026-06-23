<?php

namespace App\Modules\Transfer\Repositories;

use App\Modules\Transfer\Models\Transfer;
use App\Repositories\RepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Contract for transfer data access.
 */
interface TransferRepositoryInterface extends RepositoryInterface
{
    /**
     * Find a transfer by its parent transaction ID.
     *
     * @param  string $transactionId
     * @return Transfer|null
     */
    public function findByTransactionId(string $transactionId): ?Transfer;

    /**
     * Find a transfer by its NIP session ID.
     *
     * @param  string $sessionId
     * @return Transfer|null
     */
    public function findBySessionId(string $sessionId): ?Transfer;

    /**
     * Filter transfers for admin listing.
     *
     * Supported filters:
     * - agent_id     (via related transaction)
     * - bank_code
     * - account_number
     * - status       (transaction.status)
     * - type         (transaction.type)
     *
     * @param  array $filters
     * @param  int   $perPage
     * @return LengthAwarePaginator
     */
    public function filter(array $filters = [], int $perPage = 25): LengthAwarePaginator;
}
