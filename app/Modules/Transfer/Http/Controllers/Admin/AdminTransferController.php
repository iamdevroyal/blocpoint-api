<?php

namespace App\Modules\Transfer\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Transfer\Http\Resources\TransferResource;
use App\Modules\Transfer\Repositories\TransferRepositoryInterface;
use App\Modules\Transfer\Services\TransferService;
use App\Modules\Admin\Models\AdminUser;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AdminTransferController — admin-facing transfer views.
 *
 * Read-only for now (inspect transfers across agents).
 */
class AdminTransferController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected TransferRepositoryInterface $transferRepository,
        protected TransferService             $transferService,
    ) {}

    /**
     * List transfers with optional filters.
     *
     * Query params:
     * - agent_id
     * - bank_code
     * - account_number
     * - status   (transaction.status)
     * - type     (transaction.type)
     * - per_page
     */
    public function index(Request $request): JsonResponse
    {
        $filters = array_filter([
            'agent_id'       => $request->query('agent_id'),
            'bank_code'      => $request->query('bank_code'),
            'account_number' => $request->query('account_number'),
            'status'         => $request->query('status'),
            'type'           => $request->query('type'),
        ], fn ($v) => $v !== null && $v !== '');

        $perPage    = (int) $request->query('per_page', 25);
        $paginator  = $this->transferRepository->filter($filters, $perPage);

        return $this->paginated(TransferResource::collection($paginator));
    }

    /**
     * Show a specific transfer by ID (admin scope).
     */
    public function show(string $id): JsonResponse
    {
        $transfer = $this->transferRepository->findOrFail($id);

        // Ensure transaction relation is available for the resource
        $transfer->load('transaction');

        return $this->success(new TransferResource($transfer));
    }

    /**
     * Admin-triggered reversal for a transfer.
     *
     * POST /api/v1/admin/transfers/{id}/reverse
     */
    public function reverse(Request $request, string $id): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        if (!$admin || !$admin->can('transactions.reverse')) {
            return $this->error('Forbidden', 403);
        }

        $transfer = $this->transferRepository->findOrFail($id);

        $this->transferService->requestReversal($transfer);

        return $this->success(['message' => 'Transfer reversal processed.']);
    }
}


