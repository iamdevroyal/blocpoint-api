<?php

namespace App\Modules\Payment\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Payment\Http\Resources\PaymentResource;
use App\Modules\Payment\Repositories\PaymentRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AdminPaymentController — admin-facing payment views.
 *
 * Read-only listing and detail of SoftPOS payments across agents.
 */
class AdminPaymentController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected PaymentRepositoryInterface $paymentRepository
    ) {}

    /**
     * List payments with optional filters.
     *
     * Query params:
     * - status (string, optional)
     * - card_scheme (string, optional)
     * - last_four (string, optional)
     * - agent_id (string, optional — via transaction relation)
     * - per_page (int, optional; default 25)
     */
    public function index(Request $request): JsonResponse
    {
        $query = $this->paymentRepository->query()->with('transaction');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($scheme = $request->query('card_scheme')) {
            $query->where('card_scheme', $scheme);
        }

        if ($lastFour = $request->query('last_four')) {
            $query->where('last_four', $lastFour);
        }

        if ($agentId = $request->query('agent_id')) {
            $query->whereHas('transaction', fn ($q) => $q->where('agent_id', $agentId));
        }

        $perPage    = (int) $request->query('per_page', 25);
        $paginator  = $query->orderByDesc('created_at')->paginate($perPage);

        return $this->paginated(PaymentResource::collection($paginator));
    }

    /**
     * Show a specific payment by ID.
     */
    public function show(string $id): JsonResponse
    {
        $payment = $this->paymentRepository->findOrFail($id);
        $payment->load('transaction');

        return $this->success(new PaymentResource($payment));
    }
}


