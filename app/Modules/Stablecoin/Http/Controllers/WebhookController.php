<?php

namespace App\Modules\Stablecoin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Stablecoin\Services\HmacService;
use App\Modules\Stablecoin\Services\RemittanceService;
use App\Modules\Stablecoin\Services\StablecoinService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Handles incoming Yellow Card webhook events.
 * Public route — signature verified via HmacService.
 *
 * Event routing:
 *   COLLECTION.*            → StablecoinService (buy orders / USD funding)
 *   PAYMENT.COMPLETE        → RemittanceService::onPaymentComplete()
 *   PAYMENT.FAILED          → RemittanceService::onPaymentFailed()
 *   PAYMENT.SETTLEMENT_PROCESSING → RemittanceService::onPaymentProcessing()
 *   (other PAYMENT.*        → StablecoinService for sell orders)
 *   SETTLEMENT.COMPLETE     → StablecoinService
 */
class WebhookController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected StablecoinService $stablecoinService,
        protected RemittanceService $remittanceService,
        protected HmacService       $hmacService
    ) {}

    /**
     * Process a Yellow Card webhook.
     * POST /webhooks/yellowcard
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function yellowcard(Request $request): JsonResponse
    {
        // Optional IP allowlisting for production environments
        $allowedIps = config('services.yellowcard.webhook_ips', []);
        $requestIp  = $request->ip();

        if (!app()->environment('local', 'testing') && !empty($allowedIps) && !in_array($requestIp, $allowedIps, true)) {
            return $this->error('Forbidden.', 403);
        }

        $timestamp = $request->header('X-YC-Timestamp', '');
        $signature = $request->header('X-YC-Signature', '');
        $rawBody   = $request->getContent();

        // Verify HMAC signature with 5-minute replay window
        if (!$this->hmacService->verifyYellowCard($timestamp, $rawBody, $signature)) {
            return $this->error('Invalid signature.', 401);
        }

        $eventType = $request->input('event', $request->input('type', ''));
        $payload   = $request->all();

        Log::info('YC Webhook received', ['event' => $eventType, 'id' => $payload['id'] ?? null]);

        $this->dispatch($eventType, $payload);

        return $this->success(['received' => true]);
    }

    /**
     * Route the event to the correct service handler.
     *
     * COLLECTION.COMPLETE / COLLECTION.FAILED:
     *   → If YC id matches a USD_FUNDING transaction → StablecoinService USD funding handlers
     *   → Otherwise → StablecoinService processWebhook() (stablecoin buy orders)
     *
     * PAYMENT.*:
     *   → PAYMENT.COMPLETE / FAILED / SETTLEMENT_PROCESSING → RemittanceService
     *   → All others → StablecoinService (sell orders)
     *
     * @param  string $event
     * @param  array  $payload
     * @return void
     */
    private function dispatch(string $event, array $payload): void
    {
        $ycId = $payload['id'] ?? null;

        // ── Route COLLECTION events ──────────────────────────────────────────
        if ($event === 'COLLECTION.COMPLETE') {
            // Check if this is a USD funding collection first
            if ($ycId && $this->stablecoinService->isUsdFundingCollection($ycId)) {
                $this->stablecoinService->handleUsdFundingComplete($ycId, $payload);
            } else {
                $this->stablecoinService->processWebhook($event, $payload);
            }
            return;
        }

        if ($event === 'COLLECTION.FAILED') {
            if ($ycId && $this->stablecoinService->isUsdFundingCollection($ycId)) {
                $this->stablecoinService->handleUsdFundingFailed($ycId, $payload);
            } else {
                $this->stablecoinService->processWebhook($event, $payload);
            }
            return;
        }

        // ── Route PAYMENT events ─────────────────────────────────────────────
        match ($event) {
            'PAYMENT.COMPLETE'              => $this->remittanceService->onPaymentComplete($payload),
            'PAYMENT.FAILED'               => $this->remittanceService->onPaymentFailed($payload),
            'PAYMENT.SETTLEMENT_PROCESSING' => $this->remittanceService->onPaymentProcessing($payload),

            // All remaining (SETTLEMENT.*, unrecognised) → stablecoin handler
            default => $this->stablecoinService->processWebhook($event, $payload),
        };
    }
}



