<?php

namespace App\Modules\Risk\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Risk\Models\AmlAlert;
use App\Modules\Risk\Services\AmlService;
use App\Modules\Risk\Services\FraudService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AmlAlertController extends Controller
{
    public function __construct(
        protected AmlService $amlService,
        protected FraudService $fraudService
    ) {}

    public function index(Request $request): JsonResponse
    {
        // Direct repo access just for listing (simplification)
        $alerts = app(\App\Modules\Risk\Repositories\AmlRepositoryInterface::class)->listAll(
            $request->only(['status', 'severity', 'per_page'])
        );

        return response()->json($alerts);
    }

    public function show(AmlAlert $alert): JsonResponse
    {
        return response()->json([
            'data' => $alert->load(['agent', 'transaction'])
        ]);
    }

    public function resolve(Request $request, AmlAlert $alert): JsonResponse
    {
        $validated = $request->validate([
            'notes' => 'required|string|max:1000',
        ]);

        $resolved = $this->amlService->resolveAlert(
            $alert, 
            $validated['notes'],
            $request->user('admin')->id ?? null
        );

        return response()->json([
            'data' => $resolved
        ]);
    }

    public function escalate(Request $request, AmlAlert $alert): JsonResponse
    {
        $validated = $request->validate([
            'fraud_type' => 'required|string|max:50',
            'evidence'   => 'nullable|array',
        ]);

        $fraudCase = $this->fraudService->escalateAlertToFraud(
            $alert,
            $validated['fraud_type'],
            $validated['evidence'] ?? []
        );

        return response()->json([
            'data' => clone $fraudCase
        ], 201);
    }
}
