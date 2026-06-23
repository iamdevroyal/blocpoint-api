<?php

namespace App\Modules\GiftCard\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GiftCard\Http\Requests\PurchaseGiftCardRequest;
use App\Modules\GiftCard\Http\Resources\GiftCardOrderResource;
use App\Modules\GiftCard\Http\Resources\GiftCardResource;
use App\Modules\GiftCard\Services\GiftCardService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GiftCardController extends Controller
{
    public function __construct(protected GiftCardService $giftCardService) {}

    /**
     * Return the active gift card catalog for agents.
     *
     * GET /api/v1/gift-cards
     */
    public function index(): JsonResponse
    {
        $cards = $this->giftCardService->getActiveCatalog();

        return response()->json([
            'status' => 'success',
            'data'   => GiftCardResource::collection($cards),
        ]);
    }

    /**
     * Purchase a gift card.
     *
     * POST /api/v1/gift-cards/purchase
     */
    public function store(PurchaseGiftCardRequest $request): JsonResponse
    {
        try {
            $result = $this->giftCardService->order(
                $request->user(),
                $request->validated('gift_card_id'),
                (int) $request->validated('quantity', 1),
                $request->validated('custom_amount') ? (float) $request->validated('custom_amount') : null
            );

            return response()->json([
                'status'  => 'success',
                'message' => 'Gift card purchased successfully.',
                'data'    => [
                    'order' => new GiftCardOrderResource($result['order']),
                    'codes' => $result['codes'],
                ],
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gift card purchase failed.',
                'error'   => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Return the authenticated agent's order history.
     *
     * GET /api/v1/gift-cards/orders
     */
    public function myOrders(Request $request): JsonResponse
    {
        $orders = $this->giftCardService->getUserOrders($request->user()->id);

        return response()->json([
            'status' => 'success',
            'data'   => GiftCardOrderResource::collection($orders),
        ]);
    }
}
