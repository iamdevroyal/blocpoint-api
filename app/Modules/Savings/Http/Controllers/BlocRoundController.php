<?php

namespace App\Modules\Savings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Savings\Http\Requests\CreateBlocRoundRuleRequest;
use App\Modules\Savings\Http\Requests\ToggleTriggerRequest;
use App\Modules\Savings\Http\Requests\UpdateBlocRoundRuleRequest;
use App\Modules\Savings\Http\Resources\BlocRoundRuleResource;
use App\Modules\Savings\Http\Resources\SavingsTransactionResource;
use App\Modules\Savings\Services\SavingsOrchestrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * BlocRound Controller
 *
 * Handles round-up savings rule management and toggle of individual trigger types.
 */
class BlocRoundController extends Controller
{
    public function __construct(
        private readonly SavingsOrchestrator $orchestrator,
    ) {}

    /**
     * GET /savings/blocround/rules
     */
    public function rules(Request $request): JsonResponse
    {
        $rule = $this->orchestrator->getBlocRoundRule($request->user()->id);

        return response()->json(['data' => new BlocRoundRuleResource($rule)]);
    }

    /**
     * POST /savings/blocround/rules
     */
    public function create(CreateBlocRoundRuleRequest $request): JsonResponse
    {
        $rule = $this->orchestrator->updateBlocRoundRule(
            $request->user()->id,
            $request->validated(),
        );

        return response()->json(['data' => new BlocRoundRuleResource($rule)], 201);
    }

    /**
     * PUT /savings/blocround/rules/{ruleRef}
     */
    public function update(UpdateBlocRoundRuleRequest $request): JsonResponse
    {
        $rule = $this->orchestrator->updateBlocRoundRule(
            $request->user()->id,
            $request->validated(),
        );

        return response()->json(['data' => new BlocRoundRuleResource($rule)]);
    }

    /**
     * POST /savings/blocround/toggle
     *
     * Toggle the BlocRound rule globally on/off.
     */
    public function toggle(Request $request): JsonResponse
    {
        $rule = $this->orchestrator->toggleBlocRound($request->user()->id);

        return response()->json(['data' => new BlocRoundRuleResource($rule)]);
    }

    /**
     * POST /savings/blocround/toggle-trigger
     *
     * Toggle a specific trigger type (transfer_out, bill_payment, etc.)
     */
    public function toggleTrigger(ToggleTriggerRequest $request): JsonResponse
    {
        $rule = $this->orchestrator->toggleBlocRoundTrigger(
            $request->user()->id,
            $request->trigger_type,
        );

        return response()->json(['data' => new BlocRoundRuleResource($rule)]);
    }

    /**
     * GET /savings/blocround/history
     */
    public function history(Request $request): JsonResponse
    {
        $paginator = $this->orchestrator->getTransactionHistory(
            $request->user()->id,
            ['product_code' => 'blocround'],
            (int) $request->get('per_page', 20)
        );

        return response()->json([
            'data' => SavingsTransactionResource::collection($paginator->items()),
            'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage()],
        ]);
    }
}
