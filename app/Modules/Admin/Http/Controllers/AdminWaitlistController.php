<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\Waitlist;
use App\Modules\Admin\Services\WaitlistService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminWaitlistController extends Controller
{
    use ApiResponse;

    /**
     * AdminWaitlistController constructor.
     *
     * @param  WaitlistService  $waitlistService
     */
    public function __construct(
        protected WaitlistService $waitlistService
    ) {
    }

    /**
     * List all waitlist entries with optional filters and pagination.
     *
     * Query params:
     *  - search   string   Filter by email or name
     *  - status   string   pending|contacted|invited
     *  - platform string   web|ios|android
     *  - role     string   user|agent
     *  - per_page int      Default 25
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $entries = $this->waitlistService->list($request->only([
            'search',
            'status',
            'platform',
            'role',
            'per_page',
        ]));

        return $this->success($entries);
    }

    /**
     * Update the status of a waitlist entry.
     *
     * @param  Request   $request
     * @param  Waitlist  $waitlist
     * @return JsonResponse
     */
    public function update(Request $request, Waitlist $waitlist): JsonResponse
    {
        $request->validate([
            'status' => ['required', 'string', 'in:pending,contacted,invited,rejected'],
        ]);

        $updated = $this->waitlistService->updateStatus($waitlist, $request->input('status'));

        return $this->success($updated, 200, 'Waitlist entry updated successfully.');
    }

    /**
     * Delete a waitlist entry.
     *
     * @param  Waitlist  $waitlist
     * @return JsonResponse
     */
    public function destroy(Waitlist $waitlist): JsonResponse
    {
        $waitlist->delete();

        return $this->noContent();
    }
}
