<?php

namespace App\Modules\Stablecoin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Stablecoin\Http\Requests\BuyOrderRequest;
use App\Modules\Stablecoin\Http\Requests\SellOrderRequest;
use App\Modules\Stablecoin\Http\Resources\StablecoinOrderResource;
use App\Modules\Stablecoin\Repositories\StablecoinRepositoryInterface;
use App\Modules\Stablecoin\Services\StablecoinService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles stablecoin buy/sell operations and order viewing.
 */
class StablecoinController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected StablecoinService              $stablecoinService,
        protected StablecoinRepositoryInterface  $orderRepository
    ) {}

    /**
     * Get a rate quote.
     * POST /api/v1/stablecoins/quote
     */
    public function getQuote(Request $request): JsonResponse
    {
        $request->validate([
            'crypto_currency' => 'required|string|in:USDT,USDC',
            'fiat_amount'     => 'required|numeric|min:100',
            'order_type'      => 'nullable|string|in:buy,sell',
        ]);

        try {
            $quote = $this->stablecoinService->getQuote(
                $request->crypto_currency,
                (float) $request->fiat_amount,
                $request->order_type ?? 'buy'
            );

            return $this->success($quote);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Place a buy order.
     * POST /api/v1/stablecoins/buy
     */
    public function placeBuyOrder(BuyOrderRequest $request): JsonResponse
    {
        try {
            $order = $this->stablecoinService->placeBuyOrder(
                $request->user(),
                $request->validated()
            );

            return $this->created(new StablecoinOrderResource($order->load('transaction')));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Place a sell order.
     * POST /api/v1/stablecoins/sell
     */
    public function placeSellOrder(SellOrderRequest $request): JsonResponse
    {
        try {
            $order = $this->stablecoinService->placeSellOrder(
                $request->user(),
                $request->validated()
            );

            return $this->created(new StablecoinOrderResource($order->load('transaction')));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Show a specific order.
     * GET /api/v1/stablecoins/orders/{id}
     */
    public function show(string $id): JsonResponse
    {
        $order = $this->orderRepository->find($id);

        if (!$order) {
            return $this->error('Order not found.', 404);
        }

        return $this->success(new StablecoinOrderResource($order->load('transaction')));
    }

    /**
     * List orders for the authenticated agent.
     * GET /api/v1/stablecoins/orders
     */
    public function index(Request $request): JsonResponse
    {
        $orders = $this->orderRepository->listForAgent($request->user()->id);

        return $this->success(StablecoinOrderResource::collection($orders));
    }
}
