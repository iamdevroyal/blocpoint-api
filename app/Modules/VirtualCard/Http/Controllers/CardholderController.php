<?php

namespace App\Modules\VirtualCard\Http\Controllers;

use App\Modules\VirtualCard\Http\Requests\RegisterCardholderRequest;
use App\Modules\VirtualCard\Http\Resources\VirtualCardholderResource;
use App\Modules\VirtualCard\Services\CardholderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * Cardholder Controller.
 *
 * Handles KYC registration and cardholder profile retrieval.
 * A verified cardholder profile is required before any virtual card can be issued.
 *
 * Endpoints:
 *   POST  /api/v1/cards/cardholder/register  — Submit KYC + register cardholder
 *   GET   /api/v1/cards/cardholder/details   — Get cardholder profile and KYC status
 */
class CardholderController extends Controller
{
    public function __construct(
        private readonly CardholderService $cardholderService,
    ) {}

    /**
     * Register the authenticated agent as a Bridgecard cardholder and submit KYC.
     *
     * If the agent already has a verified cardholder, returns the existing record.
     * The registration call is synchronous and may take up to 45 seconds (Bridgecard SLA).
     *
     * @param  RegisterCardholderRequest $request
     * @return JsonResponse
     */
    public function register(RegisterCardholderRequest $request): JsonResponse
    {
        $cardholder = $this->cardholderService->registerCardholder(
            $request->user(),
            $request->validated()
        );

        return response()->json([
            'data'    => new VirtualCardholderResource($cardholder),
            'message' => 'Cardholder registered successfully. Identity verification complete.',
        ], 201);
    }

    /**
     * Get the authenticated agent's cardholder profile and KYC status.
     *
     * Returns 404 if the agent has not yet registered as a cardholder.
     * The `kyc_status` field reflects current verification state:
     *   - `pending`        — Registration submitted, awaiting provider confirmation
     *   - `verified`       — KYC passed, card issuance is allowed
     *   - `failed`         — KYC rejected; agent must re-submit
     *   - `manual_review`  — Under manual review by Bridgecard compliance team
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function show(Request $request): JsonResponse
    {
        Log::info('Cardholder show request for agent: ' . $request->user()->id);
        $cardholder = $this->cardholderService->getCardholderForAgent($request->user()->id);

        if (! $cardholder) {
            return response()->json([
                'data'    => null,
                'message' => 'No cardholder profile found. Please complete KYC registration.',
            ], 404);
        }

        return response()->json([
            'data' => new VirtualCardholderResource($cardholder),
        ]);
    }
}
