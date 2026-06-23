<?php

namespace App\Modules\Wallet\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Wallet\Http\Requests\AdjustWalletRequest;
use App\Modules\Wallet\Http\Resources\WalletResource;
use App\Modules\Wallet\Services\WalletService;
use App\Modules\Admin\Events\WalletAdjusted;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AdminWalletController — admin-facing wallet operations.
 *
 * Read-only for now: listing and viewing wallets across agents.
 * Any mutating operations (manual adjustments) must go through
 * dedicated services with strict RBAC (to be added separately).
 */
class AdminWalletController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected WalletRepositoryInterface $walletRepository,
        protected WalletService             $walletService,
    ) {}

    /**
     * List wallets with optional filters.
     *
     * Query params:
     * - agent_id (string, optional)
     * - currency (string, optional)
     * - status (string, optional)
     * - per_page (int, optional, default 25)
     */
    public function index(Request $request): JsonResponse
    {
        $query = $this->walletRepository->query();

        if ($agentId = $request->query('agent_id')) {
            $query->where('agent_id', $agentId);
        }

        if ($currency = $request->query('currency')) {
            $query->where('currency', strtoupper($currency));
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage   = (int) $request->query('per_page', 25);
        $paginator = $query->orderByDesc('created_at')->paginate($perPage);

        return $this->paginated(WalletResource::collection($paginator));
    }

    /**
     * Show a specific wallet by ID.
     */
    public function show(string $id): JsonResponse
    {
        $wallet = $this->walletRepository->findOrFail($id);

        return $this->success(new WalletResource($wallet));
    }

    /**
     * Perform a manual wallet adjustment (credit or debit).
     *
     * POST /api/v1/admin/wallets/{id}/adjust
     */
    public function adjust(AdjustWalletRequest $request, string $id): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin     = $request->user('admin');
        $direction = $request->validated('direction');
        $amount    = (float) $request->validated('amount');
        $reason    = $request->validated('reason');

        $wallet = $this->walletService->adjustBalance(
            walletId: $id,
            direction: $direction,
            amount: $amount,
            reason: $reason,
            adminId: $admin->id,
        );

        // Bridge into Admin audit logging
        WalletAdjusted::dispatch($admin, $wallet, $amount, $direction, $reason);

        return $this->success(new WalletResource($wallet));
    }
}


