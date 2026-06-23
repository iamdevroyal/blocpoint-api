<?php

namespace App\Modules\Savings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Savings\Http\Resources\SavingsOverviewResource;
use App\Modules\Savings\Http\Resources\SavingsProductResource;
use App\Modules\Savings\Http\Resources\SavingsTransactionResource;
use App\Modules\Savings\Http\Resources\SavingsVaultResource;
use App\Modules\Savings\Models\SavingsProduct;
use App\Modules\Savings\Models\SavingsVault;
use App\Modules\Savings\Services\SavingsOrchestrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Savings Controller
 *
 * Handles cross-product overview, product listing, vault listing, and transaction history.
 * Contains zero business logic — delegates entirely to SavingsOrchestrator.
 */
class SavingsController extends Controller
{
    /**
     * @param  SavingsOrchestrator $orchestrator
     */
    public function __construct(
        private readonly SavingsOrchestrator $orchestrator,
    ) {}

    /**
     * GET /savings/overview
     *
     * Returns aggregated savings summary (total_balance, total_locked, interest, breakdown[]).
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function overview(Request $request): JsonResponse
    {
        $overview = $this->orchestrator->getOverview($request->user()->id);

        return response()->json([
            'data' => new SavingsOverviewResource($overview),
        ]);
    }

    /**
     * GET /savings/products
     *
     * Returns all active savings products with their rates and configuration.
     *
     * @return JsonResponse
     */
    public function products(): JsonResponse
    {
        $products = SavingsProduct::on('core')->where('status', 'active')->get();

        return response()->json([
            'data' => SavingsProductResource::collection($products),
        ]);
    }

    /**
     * GET /savings/vaults
     *
     * Returns all active savings vaults for the authenticated agent, ordered by product code.
     * Used by the frontend store's refreshAll() to get the full vault list.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function vaults(Request $request): JsonResponse
    {
        $vaults = SavingsVault::on('core')
            ->where('agent_id', $request->user()->id)
            ->where('status', 'active')
            ->orderBy('product_code')
            ->get();

        return response()->json([
            'data' => SavingsVaultResource::collection($vaults),
        ]);
    }

    /**
     * GET /savings/transactions
     *
     * Returns paginated cross-product savings transactions for the authenticated agent.
     * Supports filters: product_code, type, direction, start_date, end_date.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function transactions(Request $request): JsonResponse
    {
        $filters = $request->only(['product_code', 'type', 'direction', 'start_date', 'end_date']);

        $paginator = $this->orchestrator->getTransactionHistory(
            $request->user()->id,
            $filters,
            (int) $request->get('per_page', 20)
        );

        return response()->json([
            'data' => SavingsTransactionResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }
}
