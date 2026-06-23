<?php

namespace App\Modules\Payment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payment\Http\Requests\CreatePaymentIntentRequest;
use App\Modules\Payment\Http\Resources\PaymentResource;
use App\Modules\Payment\Services\PaymentService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles SoftPOS card payment lifecycle.
 */
class PaymentController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected PaymentService $paymentService
    ) {}

    /**
     * Create a payment intent.
     * POST /api/v1/payments/intent
     *
     * @param  CreatePaymentIntentRequest $request
     * @return JsonResponse
     */
    public function createIntent(CreatePaymentIntentRequest $request): JsonResponse
    {
        try {
            $payment = $this->paymentService->createIntent(
                $request->user(),
                (float) $request->amount,
                $request->currency ?? 'NGN'
            );

            return $this->created(new PaymentResource($payment->load('transaction')));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Confirm a payment with SoftPOS result.
     * POST /api/v1/payments/{intentId}/confirm
     *
     * @param  string  $intentId
     * @param  Request $request
     * @return JsonResponse
     */
    public function confirm(string $intentId, Request $request): JsonResponse
    {
        try {
            $payment = $this->paymentService->getStatus($intentId);

            // Ensure the authenticated agent owns this payment intent
            if (!$payment || $payment->transaction?->agent_id !== $request->user()->id) {
                return $this->error('Payment intent not found.', 404);
            }

            $confirmed = $this->paymentService->confirm($payment, $request->all());

            return $this->success(new PaymentResource($confirmed->load('transaction')));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Cancel a pending payment intent.
     * POST /api/v1/payments/{intentId}/cancel
     *
     * @param  string $intentId
     * @return JsonResponse
     */
    public function cancel(string $intentId): JsonResponse
    {
        try {
            $payment = $this->paymentService->getStatus($intentId);

            // Ensure the authenticated agent owns this payment intent
            if (!$payment || $payment->transaction?->agent_id !== request()->user()->id) {
                return $this->error('Payment intent not found.', 404);
            }

            $cancelled = $this->paymentService->cancel($payment);

            return $this->success(new PaymentResource($cancelled->load('transaction')));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Show payment details.
     * GET /api/v1/payments/{intentId}
     *
     * @param  string $intentId
     * @return JsonResponse
     */
    public function show(string $intentId): JsonResponse
    {
        $payment = $this->paymentService->getStatus($intentId);

        if (!$payment || $payment->transaction?->agent_id !== request()->user()->id) {
            return $this->error('Payment intent not found.', 404);
        }

        return $this->success(new PaymentResource($payment->load('transaction')));
    }
}
