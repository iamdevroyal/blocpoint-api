<?php

namespace App\Modules\Savings\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Savings\Http\Resources\SavingsProductResource;
use App\Modules\Savings\Http\Resources\SavingsTransactionResource;
use App\Modules\Savings\Http\Resources\SavingsVaultResource;
use App\Modules\Savings\Models\SavingsProduct;
use App\Modules\Savings\Models\SavingsTransaction;
use App\Modules\Savings\Models\SavingsVault;
use App\Modules\Savings\Models\SavingsYieldLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin Savings Controller
 *
 * Read-heavy admin endpoints for the Savings Intelligence dashboard.
 * Provides aggregated stats, product management, vault registry, transaction log,
 * and yield ledger views.
 */
class AdminSavingsController extends Controller
{
    /**
     * GET /admin/savings/dashboard
     *
     * Returns aggregated KPIs: total AUM, active users, interest paid MTD, BlocRound adoption.
     *
     * @return JsonResponse
     */
    public function dashboard(): JsonResponse
    {
        $totalAUM    = SavingsVault::on('core')->where('status', 'active')->sum('available_balance');
        $activeUsers = SavingsVault::on('core')->where('status', 'active')->distinct('agent_id')->count('agent_id');
        $interestMTD = SavingsTransaction::on('core')
            ->where('type', 'interest_credit')
            ->where('status', 'completed')
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->sum('amount');
        $interestYTD = SavingsTransaction::on('core')
            ->where('type', 'interest_credit')
            ->where('status', 'completed')
            ->whereYear('created_at', now()->year)
            ->sum('amount');
        $blocRoundAgents = SavingsVault::on('core')
            ->where('product_code', 'blocround')
            ->where('status', 'active')
            ->distinct('agent_id')
            ->count('agent_id');

        // AUM breakdown per product
        $breakdown = SavingsVault::on('core')
            ->selectRaw('product_code, SUM(available_balance) as total, COUNT(DISTINCT agent_id) as users')
            ->where('status', 'active')
            ->groupBy('product_code')
            ->get();

        // Growth trend (last 7 days)
        $growth = SavingsTransaction::on('core')
            ->selectRaw("DATE(created_at) as date, SUM(CASE WHEN direction = 'credit' THEN amount ELSE 0 END) as inflow")
            ->where('status', 'completed')
            ->where('created_at', '>=', now()->subDays(6))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return response()->json([
            'data' => [
                'total_aum'               => $totalAUM,
                'active_vaults_count'     => $activeUsers,  // alias kept for backward compat
                'active_users'            => $activeUsers,
                'interest_paid_mtd'       => $interestMTD,
                'interest_paid_ytd'       => $interestYTD,
                'blocround_users'         => $blocRoundAgents,
                'blocround_adoption'      => $activeUsers > 0 ? round(($blocRoundAgents / $activeUsers) * 100, 1) : 0,
                'blocround_adoption_rate' => $activeUsers > 0 ? round(($blocRoundAgents / $activeUsers) * 100, 1) : 0,
                'product_breakdown'       => $breakdown,
                'growth_trend'            => $growth,
            ],
        ]);
    }

    /**
     * GET /admin/savings/products
     *
     * @return JsonResponse
     */
    public function products(): JsonResponse
    {
        $products = SavingsProduct::on('core')->get();

        return response()->json(['data' => SavingsProductResource::collection($products)]);
    }

    /**
     * PUT /admin/savings/products/{code}
     *
     * Allows admins to update a product's interest rate or status.
     *
     * @param  Request $request
     * @param  string  $code
     * @return JsonResponse
     */
    public function updateProduct(Request $request, string $code): JsonResponse
    {
        $request->validate([
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'status'        => ['nullable', 'in:active,inactive'],
        ]);

        $product = SavingsProduct::on('core')->where('code', $code)->firstOrFail();
        $product->update($request->only(['interest_rate', 'status']));

        return response()->json(['data' => new SavingsProductResource($product->fresh())]);
    }

    /**
     * GET /admin/savings/vaults
     *
     * Returns paginated vault list with optional filters.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function vaults(Request $request): JsonResponse
    {
        $query = SavingsVault::on('core')->orderBy('created_at', 'desc');

        if ($request->filled('product_code')) {
            $query->where('product_code', $request->product_code);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('agent_id')) {
            $query->where('agent_id', $request->agent_id);
        }

        $paginator = $query->paginate((int) $request->get('per_page', 25));

        return response()->json([
            'data' => SavingsVaultResource::collection($paginator->items()),
            'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()],
        ]);
    }

    /**
     * POST /admin/savings/vaults/{vaultRef}/freeze
     *
     * Freezes a savings vault, blocking all deposits and withdrawals.
     * Intended for compliance holds or fraud investigation.
     *
     * @param  string $vaultRef
     * @return JsonResponse
     */
    public function freezeVault(string $vaultRef): JsonResponse
    {
        $vault = SavingsVault::on('core')->where('vault_ref', $vaultRef)->firstOrFail();

        if ($vault->status === 'frozen') {
            return response()->json(['message' => 'Vault is already frozen.'], 422);
        }

        $vault->update(['status' => 'frozen']);

        return response()->json([
            'data'    => new SavingsVaultResource($vault->fresh()),
            'message' => "Vault {$vaultRef} has been frozen.",
        ]);
    }

    /**
     * POST /admin/savings/vaults/{vaultRef}/unfreeze
     *
     * Restores a frozen vault to active status.
     *
     * @param  string $vaultRef
     * @return JsonResponse
     */
    public function unfreezeVault(string $vaultRef): JsonResponse
    {
        $vault = SavingsVault::on('core')->where('vault_ref', $vaultRef)->firstOrFail();

        if ($vault->status !== 'frozen') {
            return response()->json(['message' => 'Vault is not frozen.'], 422);
        }

        $vault->update(['status' => 'active']);

        return response()->json([
            'data'    => new SavingsVaultResource($vault->fresh()),
            'message' => "Vault {$vaultRef} has been unfrozen and restored to active.",
        ]);
    }

    /**
     * GET /admin/savings/transactions
     *
     * Returns paginated savings transactions with filters.
     * Accepts both date_from/date_to (frontend convention) and start_date/end_date (legacy).
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function transactions(Request $request): JsonResponse
    {
        $query = SavingsTransaction::on('core')->with('vault')->orderBy('created_at', 'desc');

        if ($request->filled('product_code')) $query->where('product_code', $request->product_code);
        if ($request->filled('type'))         $query->where('type', $request->type);
        if ($request->filled('direction'))    $query->where('direction', $request->direction);
        if ($request->filled('agent_id'))     $query->where('agent_id', $request->agent_id);
        if ($request->filled('vault_ref'))    $query->whereHas('vault', fn ($q) => $q->where('vault_ref', $request->vault_ref));

        // Accept both naming conventions
        $dateFrom = $request->input('date_from') ?? $request->input('start_date');
        $dateTo   = $request->input('date_to')   ?? $request->input('end_date');
        if ($dateFrom) $query->whereDate('created_at', '>=', $dateFrom);
        if ($dateTo)   $query->whereDate('created_at', '<=', $dateTo);

        $paginator = $query->paginate((int) $request->get('per_page', 25));

        return response()->json([
            'data' => SavingsTransactionResource::collection($paginator->items()),
            'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()],
        ]);
    }

    /**
     * GET /admin/savings/yield-ledger
     *
     * Returns treasury yield ledger entries with date range filtering.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function yieldLedger(Request $request): JsonResponse
    {
        $query = SavingsYieldLedger::on('core')->orderBy('allocation_date', 'desc');

        if ($request->filled('product_code')) {
            $query->where('product_code', $request->product_code);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('allocation_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('allocation_date', '<=', $request->date_to);
        }

        $paginator = $query->paginate((int) $request->get('per_page', 25));

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }
}
