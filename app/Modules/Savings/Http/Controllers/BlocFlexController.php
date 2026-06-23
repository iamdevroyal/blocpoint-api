<?php

namespace App\Modules\Savings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Savings\Http\Requests\FundBlocFlexRequest;
use App\Modules\Savings\Http\Requests\WithdrawBlocFlexRequest;
use App\Modules\Savings\Http\Resources\SavingsTransactionResource;
use App\Modules\Savings\Http\Resources\SavingsVaultResource;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Savings\Services\SavingsOrchestrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * BlocFlex Controller
 *
 * Handles liquid savings (BlocFlex) fund/withdraw operations.
 * Zero business logic — delegates to SavingsOrchestrator.
 */
class BlocFlexController extends Controller
{
    public function __construct(
        private readonly SavingsOrchestrator $orchestrator,
        private readonly SavingsRepositoryInterface $repository,
    ) {}

    /**
     * GET /savings/blocflex
     *
     * Returns the agent's BlocFlex vault snapshot.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function show(Request $request): JsonResponse
    {
        $vault = $this->repository->findVaultByAgent($request->user()->id, 'blocflex');

        return response()->json([
            'data' => $vault ? new SavingsVaultResource($vault) : null,
        ]);
    }

    /**
     * POST /savings/blocflex/fund
     *
     * @param  FundBlocFlexRequest $request
     * @return JsonResponse
     */
    public function fund(FundBlocFlexRequest $request): JsonResponse
    {
        $ref    = $request->header('Idempotency-Key') ?? \Illuminate\Support\Str::uuid();
        $wallet = $request->user()->wallet;

        abort_unless($wallet, 422, 'No active NGN wallet found. Please contact support.');

        $vault = $this->orchestrator->fundBlocFlex(
            $request->user()->id,
            (float) $request->amount,
            $ref,
            $wallet->id,
        );

        return response()->json(['data' => new SavingsVaultResource($vault)], 200);
    }

    /**
     * POST /savings/blocflex/withdraw
     *
     * @param  WithdrawBlocFlexRequest $request
     * @return JsonResponse
     */
    public function withdraw(WithdrawBlocFlexRequest $request): JsonResponse
    {
        $ref    = $request->header('Idempotency-Key') ?? \Illuminate\Support\Str::uuid();
        $wallet = $request->user()->wallet;

        abort_unless($wallet, 422, 'No active NGN wallet found. Please contact support.');

        $vault = $this->orchestrator->withdrawBlocFlex(
            $request->user()->id,
            (float) $request->amount,
            $ref,
            $wallet->id,
        );

        return response()->json(['data' => new SavingsVaultResource($vault)], 200);
    }

    /**
     * GET /savings/blocflex/history
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function history(Request $request): JsonResponse
    {
        $paginator = $this->orchestrator->getTransactionHistory(
            $request->user()->id,
            ['product_code' => 'blocflex'],
            (int) $request->get('per_page', 20)
        );

        return response()->json([
            'data' => SavingsTransactionResource::collection($paginator->items()),
            'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage()],
        ]);
    }
}
