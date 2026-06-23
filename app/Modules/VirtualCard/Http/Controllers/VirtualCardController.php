<?php

namespace App\Modules\VirtualCard\Http\Controllers;

use App\Modules\VirtualCard\Http\Requests\CreateVirtualCardRequest;
use App\Modules\VirtualCard\Http\Requests\FundCardRequest;
use App\Modules\VirtualCard\Http\Requests\UnloadCardRequest;
use App\Modules\VirtualCard\Http\Resources\CardTokenResource;
use App\Modules\VirtualCard\Http\Resources\VirtualCardResource;
use App\Modules\VirtualCard\Http\Resources\VirtualCardTransactionResource;
use App\Modules\VirtualCard\Models\VirtualCard;
use App\Modules\VirtualCard\Repositories\VirtualCardRepositoryInterface;
use App\Modules\VirtualCard\Services\CardholderService;
use App\Modules\VirtualCard\Services\FxRateService;
use App\Modules\VirtualCard\Services\VirtualCardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Virtual Card Controller.
 *
 * Full card lifecycle: list, create, masked view, secure token, fund, unload,
 * freeze, unfreeze, delete, transaction history, live FX rate.
 *
 * PCI DSS NOTICE: PAN, CVV, and expiry are NEVER returned by any endpoint.
 * Card details are exposed only via the /token endpoint paired with the Evervault relay.
 *
 * Endpoints:
 *   GET    /api/v1/cards                     — List all agent cards
 *   POST   /api/v1/cards                     — Create a new card
 *   GET    /api/v1/cards/{card}              — Masked card details + synced balance
 *   POST   /api/v1/cards/{card}/token        — Generate Evervault reveal token
 *   PATCH  /api/v1/cards/{card}/fund         — Fund card from NGN wallet
 *   PATCH  /api/v1/cards/{card}/unload       — Return card funds to NGN wallet
 *   PATCH  /api/v1/cards/{card}/freeze       — Freeze card
 *   PATCH  /api/v1/cards/{card}/unfreeze     — Unfreeze card
 *   DELETE /api/v1/cards/{card}              — Permanently terminate card
 *   GET    /api/v1/cards/{card}/transactions — Paginated transaction history
 *   GET    /api/v1/cards/fx-rate             — Current live NGN/USD rate (60s cached)
 */
class VirtualCardController extends Controller
{
    public function __construct(
        private readonly VirtualCardService           $cardService,
        private readonly CardholderService            $cardholderService,
        private readonly VirtualCardRepositoryInterface $repository,
        private readonly FxRateService                $fxRateService,
    ) {}

    /**
     * List all virtual cards for the authenticated agent.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $cards = $this->repository->findCardsByAgent($request->user()->id);

        return response()->json([
            'data' => VirtualCardResource::collection($cards),
        ]);
    }

    /**
     * Create a new virtual USD Mastercard.
     *
     * Flow:
     *   1. Verify the agent has a verified cardholder profile
     *   2. Encrypt PIN with AES-256
     *   3. Debit agent NGN wallet for initial funding amount
     *   4. Call Bridgecard to create card
     *   5. Persist card record and emit CardCreated event
     *
     * @param  CreateVirtualCardRequest $request
     * @return JsonResponse
     */
    public function store(CreateVirtualCardRequest $request): JsonResponse
    {
        $agent      = $request->user();
        $validated  = $request->validated();

        // Ensure the agent is KYC-verified
        $cardholder = $this->cardholderService->getCardholderForAgent($agent->id);
        if (! $cardholder || ! $cardholder->isVerified()) {
            return response()->json([
                'message' => 'KYC verification is required before creating a virtual card.',
            ], 422);
        }

        // Resolve the agent's primary NGN wallet ID
        $walletId = $agent->wallet?->id;
        if (! $walletId) {
            return response()->json([
                'message' => 'No NGN wallet found. Please set up your wallet first.',
            ], 422);
        }

        $card = $this->cardService->createCard(
            $cardholder,
            $agent->id,
            $walletId,
            (int) $validated['card_limit'],
            $validated['pin'],
            (float) $validated['funding_amount_ngn'],
        );

        return response()->json([
            'data'    => new VirtualCardResource($card),
            'message' => 'Virtual card created successfully. Your NGN wallet has been debited.',
        ], 201);
    }

    /**
     * Get masked details for a specific card.
     * Syncs balance from Bridgecard before returning.
     *
     * @param  Request     $request
     * @param  VirtualCard $card
     * @return JsonResponse
     */
    public function show(Request $request, VirtualCard $card): JsonResponse
    {
        $this->authorizeCard($request, $card);

        // Sync live balance from provider
        $this->cardService->getCardDetails($card);
        $card = $this->repository->findCard($card->id);

        return response()->json([
            'data' => new VirtualCardResource($card),
        ]);
    }

    /**
     * Generate a one-time Evervault token for the frontend to reveal PAN/CVV/expiry.
     *
     * Token is valid for 5 minutes. The backend NEVER sees the sensitive fields —
     * they are decrypted entirely within the Evervault relay environment.
     *
     * Frontend flow:
     *   1. POST /cards/{card}/token  → receive token
     *   2. Call Evervault relay URL with token header  → receive PAN/CVV/expiry
     *   3. Display to user for 10 seconds, then clear
     *
     * @param  Request     $request
     * @param  VirtualCard $card
     * @return JsonResponse
     */
    public function generateToken(Request $request, VirtualCard $card): JsonResponse
    {
        $this->authorizeCard($request, $card);

        $token = $this->cardService->generateCardToken($card);

        return response()->json([
            'data' => new CardTokenResource(['token' => $token]),
        ]);
    }

    /**
     * Fund a card using the agent's NGN wallet balance.
     *
     * The NGN equivalent is debited immediately. USD is credited to the card
     * once Bridgecard confirms via webhook. If the webhook reports failure,
     * the held NGN is automatically refunded.
     *
     * @param  FundCardRequest $request
     * @param  VirtualCard     $card
     * @return JsonResponse
     */
    public function fund(FundCardRequest $request, VirtualCard $card): JsonResponse
    {
        $this->authorizeCard($request, $card);

        $walletId = $request->user()->wallet?->id;
        if (! $walletId) {
            return response()->json(['message' => 'No NGN wallet found.'], 422);
        }

        $this->cardService->fundCard($card, $walletId, (float) $request->validated('amount_ngn'));

        return response()->json([
            'message' => 'Funding request submitted. Your card balance will update once confirmed.',
        ], 202);
    }

    /**
     * Unload USD cents from a card back to the agent's NGN wallet.
     *
     * Unloading is asynchronous — the NGN credit happens after Bridgecard
     * confirms via webhook. This endpoint does NOT debit the card synchronously.
     *
     * @param  UnloadCardRequest $request
     * @param  VirtualCard       $card
     * @return JsonResponse
     */
    public function unload(UnloadCardRequest $request, VirtualCard $card): JsonResponse
    {
        $this->authorizeCard($request, $card);

        $this->cardService->unloadCard($card, (int) $request->validated('amount_cents'));

        return response()->json([
            'message' => 'Unload request submitted. Funds will be credited to your NGN wallet once confirmed.',
        ], 202);
    }

    /**
     * Freeze a card, preventing all transactions.
     * Only active cards can be frozen.
     *
     * @param  Request     $request
     * @param  VirtualCard $card
     * @return JsonResponse
     */
    public function freeze(Request $request, VirtualCard $card): JsonResponse
    {
        $this->authorizeCard($request, $card);

        if ($card->status === VirtualCard::STATUS_FROZEN) {
            return response()->json(['message' => 'Card is already frozen.'], 422);
        }

        $updated = $this->cardService->freezeCard($card);

        return response()->json([
            'data'    => new VirtualCardResource($updated),
            'message' => 'Card frozen. All transactions are now blocked.',
        ]);
    }

    /**
     * Unfreeze a previously frozen card, re-enabling transactions.
     * Only frozen cards can be unfrozen.
     *
     * @param  Request     $request
     * @param  VirtualCard $card
     * @return JsonResponse
     */
    public function unfreeze(Request $request, VirtualCard $card): JsonResponse
    {
        $this->authorizeCard($request, $card);

        if ($card->status !== VirtualCard::STATUS_FROZEN) {
            return response()->json(['message' => 'Card is not frozen.'], 422);
        }

        $updated = $this->cardService->unfreezeCard($card);

        return response()->json([
            'data'    => new VirtualCardResource($updated),
            'message' => 'Card unfrozen successfully.',
        ]);
    }

    /**
     * Permanently delete (terminate) a virtual card.
     *
     * The card must have a zero balance. If the card still has funds,
     * the agent must unload them first. Returns 204 on success.
     *
     * @param  Request     $request
     * @param  VirtualCard $card
     * @return JsonResponse
     */
    public function destroy(Request $request, VirtualCard $card): JsonResponse
    {
        $this->authorizeCard($request, $card);

        if ($card->available_balance > 0) {
            $balanceDollars = number_format($card->available_balance / 100, 2);
            return response()->json([
                'message' => "Card has a remaining balance of \${$balanceDollars}. Please unload all funds before deleting.",
            ], 422);
        }

        $this->cardService->deleteCard($card);

        return response()->json(null, 204);
    }

    /**
     * Get paginated card transaction history (local DB records).
     *
     * @param  Request     $request
     * @param  VirtualCard $card
     * @return JsonResponse
     */
    public function transactions(Request $request, VirtualCard $card): JsonResponse
    {
        $this->authorizeCard($request, $card);

        $transactions = $this->cardService->getTransactions($card, $request->integer('per_page', 20));

        return response()->json([
            'data' => VirtualCardTransactionResource::collection($transactions),
        ]);
    }

    /**
     * Get the current live NGN/USD FX rate (60-second Redis cache).
     *
     * Returned rate is in kobo (1/100 of a Naira) per cent — matching
     * Bridgecard's own representation.
     *
     * @return JsonResponse
     */
    public function fxRate(): JsonResponse
    {
        $info = $this->cardService->getFxRateInfo();

        return response()->json([
            'data' => $info,
        ]);
    }

    /**
     * Enforce card ownership — abort 403 if the card does not belong to the current agent.
     *
     * @param  Request     $request
     * @param  VirtualCard $card
     * @return void
     */
    private function authorizeCard(Request $request, VirtualCard $card): void
    {
        if ($card->agent_id !== $request->user()->id) {
            abort(403, 'This card does not belong to your account.');
        }
    }
}
