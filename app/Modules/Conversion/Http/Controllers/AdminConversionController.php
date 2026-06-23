<?php

namespace App\Modules\Conversion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Conversion\Http\Resources\ConversionResource;
use App\Modules\Conversion\Models\ConversionTransaction;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin-facing controller for querying conversion history.
 *
 * All routes require the 'auth:admin' middleware which must be applied at the route level.
 */
class AdminConversionController extends Controller
{
    use ApiResponse;

    /**
     * List all conversions with optional filters and pagination.
     *
     * GET /admin/conversions
     *
     * Supported query params:
     *  - from_currency  string
     *  - to_currency    string
     *  - status         string  (completed|failed)
     *  - agent_id       uuid
     *  - date_from      Y-m-d
     *  - date_to        Y-m-d
     *  - per_page       int (default 15, max 100)
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'from_currency' => ['nullable', 'string', 'size:3'],
            'to_currency'   => ['nullable', 'string', 'size:3'],
            'status'        => ['nullable', 'string', 'in:completed,failed'],
            'agent_id'      => ['nullable', 'uuid'],
            'date_from'     => ['nullable', 'date'],
            'date_to'       => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page'      => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = min((int) $request->get('per_page', 15), 100);

        $conversions = ConversionTransaction::on('core')
            ->with('agent:id,first_name,last_name,phone')
            ->when($request->from_currency, fn ($q) => $q->where('from_currency', strtoupper($request->from_currency)))
            ->when($request->to_currency,   fn ($q) => $q->where('to_currency',   strtoupper($request->to_currency)))
            ->when($request->status,        fn ($q) => $q->where('status',        $request->status))
            ->when($request->agent_id,      fn ($q) => $q->where('agent_id',      $request->agent_id))
            ->when($request->date_from,     fn ($q) => $q->whereDate('created_at', '>=', $request->date_from))
            ->when($request->date_to,       fn ($q) => $q->whereDate('created_at', '<=', $request->date_to))
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return $this->success(
            ConversionResource::collection($conversions)->response()->getData(true)
        );
    }

    /**
     * List all conversions for a specific agent.
     *
     * GET /admin/conversions/agent/{agentId}
     *
     * @param  Request $request
     * @param  string  $agentId
     * @return JsonResponse
     */
    public function byAgent(Request $request, string $agentId): JsonResponse
    {
        $perPage = min((int) $request->get('per_page', 15), 100);

        $conversions = ConversionTransaction::on('core')
            ->where('agent_id', $agentId)
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return $this->success(
            ConversionResource::collection($conversions)->response()->getData(true)
        );
    }

    /**
     * Get a single conversion by its reference.
     *
     * GET /admin/conversions/ref/{reference}
     *
     * @param  string $reference  e.g. BPC-XXXXXXXX
     * @return JsonResponse
     */
    public function show(string $reference): JsonResponse
    {
        $conversion = ConversionTransaction::on('core')
            ->with('agent:id,first_name,last_name,phone')
            ->where('reference', $reference)
            ->firstOrFail();

        return $this->success(new ConversionResource($conversion));
    }
}
