<?php

namespace App\Modules\Notification\Repositories;

use App\Modules\Notification\Models\AppNotification;
use App\Repositories\RepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Contract for notification data access.
 */
interface NotificationRepositoryInterface extends RepositoryInterface
{
    /**
     * Create a notification record.
     *
     * @param  array $data
     * @return AppNotification
     */
    public function create(array $data): AppNotification;

    /**
     * Mark a notification as read.
     *
     * @param  string $id
     * @return AppNotification
     */
    public function markRead(string $id): AppNotification;

    /**
     * List notifications for an agent (newest first, paginated).
     *
     * @param  string $agentId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function listForAgent(string $agentId, int $perPage = 20): LengthAwarePaginator;

    /**
     * Delete a notification that belongs to the given agent.
     *
     * @param  string $agentId
     * @param  string $id
     * @return bool
     */
    public function deleteForAgent(string $agentId, string $id): bool;
}
