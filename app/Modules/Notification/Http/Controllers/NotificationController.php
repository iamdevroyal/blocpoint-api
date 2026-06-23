<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notification\Http\Resources\NotificationResource;
use App\Modules\Notification\Services\NotificationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles notification listing, mark-read, and deletion.
 */
class NotificationController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * List notifications for the authenticated agent.
     * GET /api/v1/notifications
     */
    public function index(Request $request): JsonResponse
    {
        $notifications = $this->notificationService->listForAgent($request->user()->id);

        return $this->success(NotificationResource::collection($notifications));
    }

    /**
     * Mark a notification as read.
     * PATCH /api/v1/notifications/{id}/read
     */
    public function markRead(string $id, Request $request): JsonResponse
    {
        try {
            $notification = $this->notificationService->markRead($id);

            // Verify ownership
            if ($notification->agent_id !== $request->user()->id) {
                return $this->error('Notification not found.', 404);
            }

            return $this->success(new NotificationResource($notification));
        } catch (\Exception $e) {
            return $this->error('Notification not found.', 404);
        }
    }

    /**
     * Delete a notification.
     * DELETE /api/v1/notifications/{id}
     */
    public function destroy(string $id, Request $request): JsonResponse
    {
        $deleted = $this->notificationService->deleteForAgent($request->user()->id, $id);

        if (!$deleted) {
            return $this->error('Notification not found.', 404);
        }

        return $this->noContent();
    }
}
