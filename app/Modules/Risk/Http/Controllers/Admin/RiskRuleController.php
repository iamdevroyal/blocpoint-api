<?php

namespace App\Modules\Risk\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Risk\Models\RiskRule;
use App\Modules\Risk\Repositories\RiskRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RiskRuleController extends Controller
{
    public function __construct(
        protected RiskRepositoryInterface $riskRepository
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->riskRepository->getActiveRules()
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'required|string|unique:core.risk_rules,name',
            'description' => 'nullable|string',
            'criteria'    => 'required|array',
            'weight'      => 'required|integer|min:1|max:100',
            'is_active'   => 'boolean',
        ]);

        $rule = $this->riskRepository->create($validated);

        return response()->json([
            'data' => $rule
        ], 201);
    }
    
    public function update(Request $request, RiskRule $rule): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'string|unique:core.risk_rules,name,' . $rule->id,
            'description' => 'nullable|string',
            'criteria'    => 'array',
            'weight'      => 'integer|min:1|max:100',
            'is_active'   => 'boolean',
        ]);

        $updated = $this->riskRepository->update($rule, $validated);

        return response()->json([
            'data' => $updated
        ]);
    }

    public function destroy(RiskRule $rule): JsonResponse
    {
        $this->riskRepository->delete($rule);

        return response()->json([], 204);
    }
}
