<?php

namespace App\Modules\Transaction\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Transaction\Http\Resources\TransactionResource;
use App\Modules\Transaction\Repositories\TransactionRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AdminTransactionController — admin-facing transaction queries.
 *
 * Read-only listing and detail views across all agents.
 */
class AdminTransactionController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected TransactionRepositoryInterface $transactionRepository
    ) {}

    /**
     * List transactions with filters.
     *
     * Query params:
     * - agent_id (string, optional)
     * - type (string, optional)
     * - status (string, optional)
     * - per_page (int, optional; default 25)
     */
    public function index(Request $request): JsonResponse
    {
        $filters = array_filter([
            'agent_id' => $request->query('agent_id'),
            'type'     => $request->query('type'),
            'status'   => $request->query('status'),
        ], fn ($v) => $v !== null && $v !== '');

        $perPage = (int) $request->query('per_page', 25);

        $transactions = $this->transactionRepository->filter($filters, $perPage);

        return $this->paginated(TransactionResource::collection($transactions));
    }

    /**
     * Show a specific transaction by ID.
     */
    public function show(string $id): JsonResponse
    {
        $transaction = $this->transactionRepository->findOrFail($id);

        return $this->success(new TransactionResource($transaction));
    }
}


