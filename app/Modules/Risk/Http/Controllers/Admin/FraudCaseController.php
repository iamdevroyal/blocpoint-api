<?php

namespace App\Modules\Risk\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Risk\Models\FraudCase;
use App\Modules\Risk\Services\FraudService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FraudCaseController extends Controller
{
    public function __construct(
        protected FraudService $fraudService
    ) {}

    public function index(Request $request): JsonResponse
    {
        // Direct repo access just for listing (simplification)
        $cases = app(\App\Modules\Risk\Repositories\FraudRepositoryInterface::class)->listAll(
            $request->only(['status', 'fraud_type', 'per_page'])
        );

        return response()->json($cases);
    }

    public function show(FraudCase $case): JsonResponse
    {
        return response()->json([
            'data' => $case->load(['agent', 'transaction'])
        ]);
    }

    public function updateStatus(Request $request, FraudCase $case): JsonResponse
    {
        $validated = $request->validate([
            'status'   => 'required|string|in:investigating,confirmed,dismissed',
            'evidence' => 'nullable|array',
        ]);

        $updated = $this->fraudService->updateStatus(
            $case,
            $validated['status'],
            $validated['evidence'] ?? null
        );

        return response()->json([
            'data' => $updated
        ]);
    }
}
