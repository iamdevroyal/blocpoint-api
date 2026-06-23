<?php

namespace App\Modules\Notification\Repositories;

use App\Modules\Notification\Models\AppNotification;
use App\Repositories\BaseRepository;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Eloquent implementation of NotificationRepositoryInterface.
 */
class EloquentNotificationRepository extends BaseRepository implements NotificationRepositoryInterface
{
    public function __construct(AppNotification $model)
    {
        parent::__construct($model);
    }

    /**
     * Create a notification record.
     *
     * @param  array $data
     * @return AppNotification
     */
    public function create(array $data): AppNotification
    {
        $notification = new AppNotification($data);
        $notification->save();
        return $notification;
    }

    /**
     * Mark a notification as read.
     *
     * @param  string $id
     * @return AppNotification
     */
    public function markRead(string $id): AppNotification
    {
        $notification = $this->model->findOrFail($id);
        $notification->update(['is_read' => true]);
        return $notification->fresh();
    }

    /**
     * List notifications for an agent (newest first, paginated).
     *
     * @param  string $agentId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function listForAgent(string $agentId, int $perPage = 20): LengthAwarePaginator
    {
        return $this->model
            ->where('agent_id', $agentId)
            ->whereIn('status', ['sent', 'skipped'])  // only show delivered/opted-out - not pending/failed
            ->latest()
            ->paginate($perPage);
    }

    /**
     * Delete a notification that belongs to the given agent.
     *
     * @param  string $agentId
     * @param  string $id
     * @return bool
     */
    public function deleteForAgent(string $agentId, string $id): bool
    {
        return (bool) $this->model
            ->where('agent_id', $agentId)
            ->where('id', $id)
            ->delete();
    }
}
