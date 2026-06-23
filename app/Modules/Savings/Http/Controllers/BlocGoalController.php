<?php

namespace App\Modules\Savings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Savings\Http\Requests\CreateBlocGoalRequest;
use App\Modules\Savings\Http\Requests\FundBlocGoalRequest;
use App\Modules\Savings\Http\Requests\ToggleAutoSaveRequest;
use App\Modules\Savings\Http\Requests\WithdrawBlocGoalRequest;
use App\Modules\Savings\Http\Resources\BlocGoalPlanResource;
use App\Modules\Savings\Models\BlocGoalPlan;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Savings\Services\BlocGoalService;
use App\Modules\Savings\Services\SavingsOrchestrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * BlocGoal Controller
 *
 * Handles goal-based savings plan creation, funding, withdrawal, and auto-save management.
 * Zero business logic — delegates entirely to SavingsOrchestrator.
 */
class BlocGoalController extends Controller
{
    public function __construct(
        private readonly SavingsOrchestrator $orchestrator,
        private readonly SavingsRepositoryInterface $repository,
        private readonly BlocGoalService $blocGoalService,
    ) {}

    /**
     * GET /savings/blocgoal/plans
     *
     * Returns all the authenticated agent's BlocGoal plans.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function plans(Request $request): JsonResponse
    {
        $plans = BlocGoalPlan::on('core')
            ->where('agent_id', $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['data' => BlocGoalPlanResource::collection($plans)]);
    }

    /**
     * POST /savings/blocgoal/create
     *
     * @param  CreateBlocGoalRequest $request
     * @return JsonResponse
     */
    public function create(CreateBlocGoalRequest $request): JsonResponse
    {
        $plan = $this->orchestrator->createBlocGoal($request->user()->id, $request->validated());

        return response()->json(['data' => new BlocGoalPlanResource($plan)], 201);
    }

    /**
     * POST /savings/blocgoal/fund
     *
     * Expects: { goal_ref: "BLG-XXXXXX", amount: 5000 }
     *
     * @param  FundBlocGoalRequest $request
     * @return JsonResponse
     */
    public function fund(FundBlocGoalRequest $request): JsonResponse
    {
        $ref    = $request->header('Idempotency-Key') ?? (string) Str::uuid();
        $wallet = $request->user()->wallet;

        abort_unless($wallet, 422, 'No active NGN wallet found. Please contact support.');

        $plan = $this->orchestrator->fundBlocGoal(
            $request->validated('goal_ref'),
            $request->user()->id,
            (float) $request->validated('amount'),
            $ref,
            $wallet->id,
        );

        return response()->json(['data' => new BlocGoalPlanResource($plan)]);
    }

    /**
     * POST /savings/blocgoal/withdraw
     *
     * Expects: { goal_ref: "BLG-XXXXXX", amount: 2000 }
     *
     * @param  WithdrawBlocGoalRequest $request
     * @return JsonResponse
     */
    public function withdraw(WithdrawBlocGoalRequest $request): JsonResponse
    {
        $ref    = $request->header('Idempotency-Key') ?? (string) Str::uuid();
        $wallet = $request->user()->wallet;

        abort_unless($wallet, 422, 'No active NGN wallet found. Please contact support.');

        $plan = $this->orchestrator->withdrawBlocGoal(
            $request->validated('goal_ref'),
            $request->user()->id,
            (float) $request->validated('amount'),
            $ref,
            $wallet->id,
        );

        return response()->json(['data' => new BlocGoalPlanResource($plan)]);
    }

    /**
     * POST /savings/blocgoal/toggle-autosave
     *
     * Expects: { goal_ref: "BLG-XXXXXX", auto_save_rule?: {...} }
     *
     * @param  ToggleAutoSaveRequest $request
     * @return JsonResponse
     */
    public function toggleAutoSave(ToggleAutoSaveRequest $request): JsonResponse
    {
        $plan = $this->orchestrator->toggleAutoSave(
            $request->validated('goal_ref'),
            $request->user()->id,
            $request->validated('auto_save_rule') ?? [],
        );

        return response()->json(['data' => new BlocGoalPlanResource($plan)]);
    }

    /**
     * GET /savings/blocgoal/{goalRef}
     *
     * Returns details of a specific goal plan (ownership-checked).
     *
     * @param  string  $goalRef
     * @param  Request $request
     * @return JsonResponse
     */
    public function show(string $goalRef, Request $request): JsonResponse
    {
        $plan = $this->repository->findOrFailGoalPlan($goalRef);

        if ($plan->agent_id !== $request->user()->id) {
            abort(403, 'Unauthorized');
        }

        return response()->json(['data' => new BlocGoalPlanResource($plan)]);
    }

    /**
     * POST /savings/blocgoal/extend
     *
     * Extend a goal's target date and optionally raise the target amount.
     * Re-activates expired goals so funding can resume.
     *
     * Expects: { goal_ref: "BLG-XXXXXX", target_date?: "YYYY-MM-DD", target_amount?: 10000 }
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function extendGoal(Request $request): JsonResponse
    {
        $data = $request->validate([
            'goal_ref'      => 'required|string',
            'target_date'   => 'nullable|date|after:today',
            'target_amount' => 'nullable|numeric|min:1',
        ]);

        $plan = $this->blocGoalService->extendGoal(
            $data['goal_ref'],
            $request->user()->id,
            $data['target_date'] ?? null,
            isset($data['target_amount']) ? (float) $data['target_amount'] : null,
        );

        return response()->json(['data' => new BlocGoalPlanResource($plan)]);
    }
}
