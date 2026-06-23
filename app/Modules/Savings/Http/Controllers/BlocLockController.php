<?php

namespace App\Modules\Savings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Savings\Http\Requests\BreakBlocLockRequest;
use App\Modules\Savings\Http\Requests\CreateBlocLockRequest;
use App\Modules\Savings\Http\Resources\BlocLockPlanResource;
use App\Modules\Savings\Models\BlocLockPlan;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Savings\Services\SavingsOrchestrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * BlocLock Controller
 *
 * Handles time-locked savings plan creation, detail, and early-break.
 */
class BlocLockController extends Controller
{
    public function __construct(
        private readonly SavingsOrchestrator $orchestrator,
        private readonly SavingsRepositoryInterface $repository,
    ) {}

    /**
     * GET /savings/bloclock/plans
     */
    public function plans(Request $request): JsonResponse
    {
        $plans = BlocLockPlan::on('core')
            ->where('agent_id', $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['data' => BlocLockPlanResource::collection($plans)]);
    }

    /**
     * POST /savings/bloclock/create
     */
    public function create(CreateBlocLockRequest $request): JsonResponse
    {
        $ref    = $request->header('Idempotency-Key') ?? \Illuminate\Support\Str::uuid();
        $wallet = $request->user()->wallet;

        abort_unless($wallet, 422, 'No active NGN wallet found. Please contact support.');

        $plan = $this->orchestrator->createBlocLock(
            $request->user()->id,
            (float) $request->amount,
            (int) $request->tenure_days,
            $ref,
            $wallet->id,
        );

        return response()->json(['data' => new BlocLockPlanResource($plan)], 201);
    }

    /**
     * POST /savings/bloclock/break
     */
    public function breakPlan(BreakBlocLockRequest $request): JsonResponse
    {
        $walletId = $request->user()->wallet?->id;

        $plan = $this->orchestrator->breakBlocLock(
            $request->plan_ref,
            $request->user()->id,
            $walletId,
        );

        return response()->json(['data' => new BlocLockPlanResource($plan)]);
    }

    /**
     * GET /savings/bloclock/{planRef}
     */
    public function show(string $planRef, Request $request): JsonResponse
    {
        $plan = $this->repository->findOrFailLockPlan($planRef);

        if ($plan->agent_id !== $request->user()->id) {
            abort(403, 'Unauthorized');
        }

        return response()->json(['data' => new BlocLockPlanResource($plan)]);
    }
}
