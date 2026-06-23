<?php

namespace App\Modules\Stablecoin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Stablecoin\Services\RemittanceService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles cross-border remittance operations via Yellow Card Payments API.
 *
 * Routes:
 *   GET  /api/v1/remittance/channels?country=     → available payment rails
 *   GET  /api/v1/remittance/rates?currency=        → live exchange rates
 *   POST /api/v1/remittance/send                   → submit quote (Step 1)
 *   POST /api/v1/remittance/{id}/accept            → accept quote after PIN (Step 2)
 *   GET  /api/v1/remittance/orders                 → order history
 *   GET  /api/v1/remittance/orders/{id}            → single order
 */
class RemittanceController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected RemittanceService $remittanceService
    ) {}

    /**
     * Get the list of supported remittance countries.
     * GET /api/v1/remittance/countries
     *
     * @return JsonResponse
     */
    public function countries(): JsonResponse
    {
        return $this->success(['countries' => $this->remittanceService->getCountries()]);
    }

    /**
     * Get active payment channels for a destination country.
     * GET /api/v1/remittance/channels?country=KE
     *
     * @param  Request $request  (country: ISO 3166-2 required)
     * @return JsonResponse
     */
    public function channels(Request $request): JsonResponse
    {
        $request->validate(['country' => 'required|string|size:2']);

        try {
            $channels = $this->remittanceService->getChannels(
                strtoupper($request->country)
            );
            return $this->success(['channels' => $channels]);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Get live exchange rates for all supported corridors.
     * GET /api/v1/remittance/rates?currency=KES
     *
     * @param  Request $request  (currency: optional ISO 4217)
     * @return JsonResponse
     */
    public function rates(Request $request): JsonResponse
    {
        $request->validate(['currency' => 'nullable|string|max:5']);

        try {
            $rates = $this->remittanceService->getRates($request->currency);
            return $this->success(['rates' => $rates]);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Submit a remittance quote (Step 1 — rate locked, not yet debited).
     * POST /api/v1/remittance/send
     *
     * @param  Request $request
     * @return JsonResponse  201 with order + expires_at
     */
    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel_id'           => 'required|string',
            'channel_type'         => 'required|string|in:bank_transfer,mobile_money',
            'destination_country'  => 'required|string|size:2',
            'destination_currency' => 'required|string|max:5',
            'usd_amount'           => 'required|numeric|min:1',
            'reason'               => 'nullable|string|max:100',
            'recipient.name'       => 'required|string',
            'recipient.phone'      => 'required_if:channel_type,mobile_money|nullable|string',
            'recipient.network_id' => 'required_if:channel_type,mobile_money|nullable|string',
            'recipient.account_number' => 'required_if:channel_type,bank_transfer|nullable|string',
            'recipient.bank_code'  => 'required_if:channel_type,bank_transfer|nullable|string',
        ]);

        try {
            $result = $this->remittanceService->submit($request->user(), $data);

            return $this->created([
                'order'      => $result['order'],
                'expires_at' => $result['expires_at'],
            ]);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Accept a pending remittance quote (Step 2 — debit + YC accept).
     * POST /api/v1/remittance/{id}/accept
     * Called after user confirms transaction PIN on the frontend.
     *
     * @param  Request $request
     * @param  string  $id       RemittanceOrder UUID
     * @return JsonResponse
     */
    public function accept(Request $request, string $id): JsonResponse
    {
        try {
            $order = $this->remittanceService->accept($request->user(), $id);
            return $this->success(['order' => $order]);
        } catch (\Exception $e) {
            $status = str_contains($e->getMessage(), 'Insufficient') ? 422 : 400;
            return $this->error($e->getMessage(), $status);
        }
    }

    /**
     * Get remittance order history for the authenticated agent.
     * GET /api/v1/remittance/orders
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $orders = $this->remittanceService->getHistory(
            $request->user()->id,
            (int) $request->get('per_page', 15)
        );

        return $this->success($orders);
    }

    /**
     * Get a single remittance order.
     * GET /api/v1/remittance/orders/{id}
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function show(Request $request, string $id): JsonResponse
    {
        try {
            $order = $this->remittanceService->findForAgent($request->user()->id, $id);
            return $this->success(['order' => $order]);
        } catch (\Exception $e) {
            return $this->error('Order not found.', 404);
        }
    }
}
