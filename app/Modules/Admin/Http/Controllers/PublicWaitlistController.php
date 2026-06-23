<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Requests\WaitlistJoinRequest;
use App\Modules\Admin\Services\WaitlistService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class PublicWaitlistController extends Controller
{
    use ApiResponse;

    /**
     * PublicWaitlistController constructor.
     *
     * @param  WaitlistService  $waitlistService
     */
    public function __construct(
        protected WaitlistService $waitlistService
    ) {
    }

    /**
     * Handle a public request to join the waitlist.
     *
     * @param  WaitlistJoinRequest  $request
     * @return JsonResponse
     */
    public function join(WaitlistJoinRequest $request): JsonResponse
    {
        $waitlist = $this->waitlistService->join($request->validated());

        return $this->success(
            $waitlist,
            201,
            'You have successfully joined the waitlist! We will notify you when we are ready.'
        );
    }
}
