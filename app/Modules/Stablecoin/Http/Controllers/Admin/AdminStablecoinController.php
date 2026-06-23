<?php

namespace App\Modules\Stablecoin\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Stablecoin\Http\Resources\StablecoinOrderResource;
use App\Modules\Stablecoin\Repositories\StablecoinRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AdminStablecoinController — admin-facing stablecoin order views.
 */
class AdminStablecoinController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected StablecoinRepositoryInterface $orderRepository
    ) {}

    /**
     * List stablecoin orders with optional filters.
     *
     * Query params:
     * - agent_id (string, optional; via transaction.agent_id)
     * - order_type (string, optional; 'buy'|'sell')
     * - status (string, optional)
     * - per_page (int, optional; default 25)
     */
    public function index(Request $request): JsonResponse
    {
        $query = $this->orderRepository->query()->with('transaction');

        if ($agentId = $request->query('agent_id')) {
            $query->whereHas('transaction', fn ($q) => $q->where('agent_id', $agentId));
        }

        if ($orderType = $request->query('order_type')) {
            $query->where('order_type', $orderType);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage   = (int) $request->query('per_page', 25);
        $paginator = $query->orderByDesc('created_at')->paginate($perPage);

        return $this->paginated(StablecoinOrderResource::collection($paginator));
    }

    /**
     * Show a specific stablecoin order by ID.
     */
    public function show(string $id): JsonResponse
    {
        $order = $this->orderRepository->findOrFail($id);
        $order->load('transaction');

        return $this->success(new StablecoinOrderResource($order));
    }
}


