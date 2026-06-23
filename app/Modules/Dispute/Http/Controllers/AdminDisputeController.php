<?php

namespace App\Modules\Dispute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Dispute\Http\Requests\AddDisputeMessageRequest;
use App\Modules\Dispute\Http\Requests\AssignDisputeRequest;
use App\Modules\Dispute\Http\Requests\ResolveDisputeRequest;
use App\Modules\Dispute\Http\Resources\DisputeMessageResource;
use App\Modules\Dispute\Http\Resources\DisputeResource;
use App\Modules\Dispute\Services\DisputeService;
use App\Modules\Dispute\Services\ResolutionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AdminDisputeController — Admin operations for managing disputes.
 */
class AdminDisputeController extends Controller
{
    /**
     * @param  ResolutionService  $resolutionService
     * @param  DisputeService     $disputeService
     */
    public function __construct(
        protected ResolutionService $resolutionService,
        protected DisputeService    $disputeService
    ) {}

    /**
     * Display a paginated list of all disputes (with optional filters).
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $disputes = $this->resolutionService->listAll(
            filters: $request->only(['status', 'agent_id', 'dispute_type', 'assigned_to'])
        );

        return response()->json([
            'data' => DisputeResource::collection($disputes)->items(),
            'meta' => [
                'current_page' => $disputes->currentPage(),
                'last_page'    => $disputes->lastPage(),
                'per_page'     => $disputes->perPage(),
                'total'        => $disputes->total(),
            ],
        ]);
    }

    /**
     * Display a specific dispute with full message log.
     *
     * @param  string  $id
     * @return JsonResponse
     */
    public function show(string $id): JsonResponse
    {
        // passing agentId=null skips the ownership check
        $dispute = $this->disputeService->getDispute($id, null);

        return response()->json([
            'data' => new DisputeResource($dispute->load(['messages', 'agent'])),
        ]);
    }

    /**
     * Assign a dispute to an admin operator.
     *
     * @param  AssignDisputeRequest  $request
     * @param  string                $id
     * @return JsonResponse
     */
    public function assign(AssignDisputeRequest $request, string $id): JsonResponse
    {
        $dispute = $this->disputeService->getDispute($id, null);
        
        // In a real scenario you'd load the AdminUser from the ID.
        // For simplicity, we use the logged-in admin (or mock it if session is simple).
        // The implementation_plan uses admin_user_id from the request.
        $admin = \App\Modules\Admin\Models\AdminUser::findOrFail($request->input('admin_user_id'));

        $assigned = $this->resolutionService->assign($dispute, $admin);

        return response()->json([
            'message' => 'Dispute assigned successfully.',
            'data'    => new DisputeResource($assigned),
        ]);
    }

    /**
     * Resolve a dispute.
     *
     * @param  ResolveDisputeRequest  $request
     * @param  string                 $id
     * @return JsonResponse
     */
    public function resolve(ResolveDisputeRequest $request, string $id): JsonResponse
    {
        $dispute = $this->disputeService->getDispute($id, null);
        $admin   = $request->user('admin');

        $resolved = $this->resolutionService->resolve(
            dispute: $dispute,
            admin: $admin,
            resolution: $request->input('resolution'),
            resolutionNotes: $request->input('resolution_notes')
        );

        return response()->json([
            'message' => 'Dispute resolved successfully.',
            'data'    => new DisputeResource($resolved),
        ]);
    }

    /**
     * Hard close a dispute.
     *
     * @param  Request  $request
     * @param  string   $id
     * @return JsonResponse
     */
    public function close(Request $request, string $id): JsonResponse
    {
        $dispute = $this->disputeService->getDispute($id, null);
        $admin   = $request->user('admin');

        $closed = $this->resolutionService->close($dispute, $admin);

        return response()->json([
            'message' => 'Dispute closed successfully.',
            'data'    => new DisputeResource($closed),
        ]);
    }

    /**
     * Append an admin message to the dispute thread.
     *
     * @param  AddDisputeMessageRequest  $request
     * @param  string                    $id
     * @return JsonResponse
     */
    public function addMessage(AddDisputeMessageRequest $request, string $id): JsonResponse
    {
        $dispute = $this->disputeService->getDispute($id, null);
        $admin   = $request->user('admin_api');

        $message = $this->resolutionService->addAdminMessage(
            dispute: $dispute,
            admin: $admin,
            body: $request->input('body'),
            attachments: $request->input('attachments', [])
        );

        return response()->json([
            'message' => 'Admin message added to dispute log.',
            'data'    => new DisputeMessageResource($message),
        ], 201);
    }
}
