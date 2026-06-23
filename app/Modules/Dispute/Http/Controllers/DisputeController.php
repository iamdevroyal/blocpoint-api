<?php

namespace App\Modules\Dispute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Dispute\Http\Requests\AddDisputeMessageRequest;
use App\Modules\Dispute\Http\Requests\OpenDisputeRequest;
use App\Modules\Dispute\Http\Resources\DisputeMessageResource;
use App\Modules\Dispute\Http\Resources\DisputeResource;
use App\Modules\Dispute\Services\DisputeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DisputeController — Agent-facing API endpoints for disputes.
 */
class DisputeController extends Controller
{
    /**
     * @param  DisputeService  $disputeService
     */
    public function __construct(
        protected DisputeService $disputeService
    ) {}

    /**
     * Display a paginated list of the agent's disputes.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $disputes = $this->disputeService->listForAgent(
            agentId: $request->user()->id,
            filters: $request->only(['status', 'dispute_type'])
        );

        return ResourceCollectionResponse(DisputeResource::collection($disputes));
    }

    /**
     * Open a new dispute.
     *
     * @param  OpenDisputeRequest  $request
     * @return JsonResponse
     */
    public function store(OpenDisputeRequest $request): JsonResponse
    {
        $dispute = $this->disputeService->openDispute(
            agent: $request->user(),
            data: $request->validated()
        );

        return response()->json([
            'message' => 'Dispute opened successfully.',
            'data'    => new DisputeResource($dispute),
        ], 201);
    }

    /**
     * Display a specific dispute entirely owned by the requesting agent.
     *
     * @param  Request  $request
     * @param  string   $id
     * @return JsonResponse
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $dispute = $this->disputeService->getDispute($id, $request->user()->id);

        return response()->json([
            'data' => new DisputeResource($dispute->load('messages')),
        ]);
    }

    /**
     * Append a new message to an open dispute's communication log.
     *
     * @param  AddDisputeMessageRequest  $request
     * @param  string                    $id
     * @return JsonResponse
     */
    public function addMessage(AddDisputeMessageRequest $request, string $id): JsonResponse
    {
        // getDispute ensures the agent actually owns the dispute
        $dispute = $this->disputeService->getDispute($id, $request->user()->id);

        $message = $this->disputeService->addAgentMessage(
            dispute: $dispute,
            agent: $request->user(),
            body: $request->input('body'),
            attachments: $request->input('attachments', [])
        );

        return response()->json([
            'message' => 'Message added to dispute.',
            'data'    => new DisputeMessageResource($message),
        ], 201);
    }
}

/**
 * Helper since we aren't using a dedicated collection class.
 */
function ResourceCollectionResponse($collection): JsonResponse {
    return response()->json([
        'data' => $collection->items(),
        'meta' => [
            'current_page' => $collection->currentPage(),
            'last_page'    => $collection->lastPage(),
            'per_page'     => $collection->perPage(),
            'total'        => $collection->total(),
        ],
    ]);
}
