<?php

namespace App\Modules\VirtualCard\Http\Controllers;

use App\Modules\VirtualCard\Services\CardholderService;
use App\Modules\VirtualCard\Services\CardTransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * Card Webhook Controller.
 *
 * Receives and routes all Bridgecard webhook events.
 *
 * Security:
 *   - This endpoint is CSRF-exempt (configured in bootstrap/app.php)
 *   - No API token required — protected by AES-256 webhook signature verification
 *   - Signature is verified before ANY processing occurs
 *
 * Webhook event routing:
 *   KYC events                → CardholderService
 *   Funding/Debit/Unload/Fee  → CardTransactionService
 *   Freeze/Unfreeze           → CardTransactionService (DB update only)
 *   Card deletion             → CardTransactionService
 *   Fraud flags               → CardTransactionService
 *
 * All unrecognised events are logged and ignored (returns 200 to avoid Bridgecard retries).
 */
class CardWebhookController extends Controller
{
    public function __construct(
        private readonly CardTransactionService $transactionService,
        private readonly CardholderService      $cardholderService,
    ) {}

    /**
     * Handle incoming Bridgecard webhook event.
     *
     * Always returns 200 to prevent Bridgecard from retrying — even for
     * events we do not recognise. We return 401 only when the signature
     * is invalid (genuine forgery/misconfiguration).
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function handle(Request $request): JsonResponse
    {
        // ── Verify webhook signature ───────────────────────────────────────────
        $signature = (string) $request->header('x-webhook-signature', '');
        if (! $this->verifySignature($signature)) {
            Log::warning('VirtualCard webhook: invalid signature', [
                'ip'        => $request->ip(),
                'signature' => substr($signature, 0, 20) . '…',
            ]);
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $payload = $request->all();
        $event   = (string) ($payload['event'] ?? '');
        $data    = (array)  ($payload['data']  ?? []);

        Log::info("VirtualCard webhook received: [{$event}]", [
            'card_id'   => $data['card_id'] ?? null,
            'reference' => $data['transaction_reference'] ?? null,
        ]);

        // ── Route to correct handler ──────────────────────────────────────────
        match (true) {

            // ── KYC / Cardholder events ───────────────────────────────────────
            $event === 'issuance.cardholder_kyc_successful'
                => $this->cardholderService->handleVerificationSuccess($data),

            $event === 'issuance.cardholder_kyc_failed'
                => $this->cardholderService->handleVerificationFailed($data),

            $event === 'issuance.cardholder_kyc_manual_review'
                => $this->cardholderService->handleManualReview($data),

            // ── Card funding events ───────────────────────────────────────────
            $event === 'issuance.card_funded'
                => $this->transactionService->handleFundingSuccess($data),

            in_array($event, [
                'issuance.card_fund_failed',
                'issuance.card_credit_reversal',
            ])
                => $this->transactionService->handleFundingFailed($data),

            // ── Card debit (merchant spend) events ────────────────────────────
            $event === 'issuance.card_debit'
                => $this->transactionService->handleDebitSuccess($data),

            $event === 'issuance.card_debit_declined'
                => $this->transactionService->handleDebitDeclined($data),

            $event === 'issuance.card_reversal'
                => $this->transactionService->handleReversal($data),

            // ── Card unload events ────────────────────────────────────────────
            $event === 'issuance.card_unload'
                => $this->transactionService->handleUnloadSuccess($data),

            $event === 'issuance.card_unload_failed'
                => $this->transactionService->handleUnloadFailed($data),

            // ── Card lifecycle events ─────────────────────────────────────────
            $event === 'issuance.card_deleted'
                => $this->transactionService->handleCardDeleted($data),

            // ── Maintenance fee events ────────────────────────────────────────
            $event === 'issuance.card_maintenance_fee'
                => $this->transactionService->handleMaintenanceFee($data),

            // ── Fraud events ──────────────────────────────────────────────────
            $event === 'issuance.card_fraud_flag'
                => $this->transactionService->handleFraudFlag($data),

            // ── Unknown event — log and ignore ────────────────────────────────
            default => Log::info("VirtualCard webhook: unhandled event [{$event}]", $data),

        };

        return response()->json(['message' => 'Webhook processed'], 200);
    }

    /**
     * Verify the Bridgecard webhook signature.
     *
     * Bridgecard signs webhooks by AES-256 encrypting the payload with the
     * BRIDGECARD_WEBHOOK_SECRET. We decrypt the x-webhook-signature header
     * and compare to the known secret value to confirm authenticity.
     *
     * @param  string $signature  Value of the x-webhook-signature header
     * @return bool
     */
    private function verifySignature(string $signature): bool
    {
        if (empty($signature)) {
            return false;
        }

        $secret = (string) config('services.bridgecard.webhook_secret', '');
        if (empty($secret)) {
            Log::warning('VirtualCard webhook: BRIDGECARD_WEBHOOK_SECRET is not set — skipping verification in dev');
            return app()->isLocal(); // Allow unverified in local dev only
        }

        try {
            $decrypted = \Mervick\Aes\Aes::decrypt($signature, $secret);
            return $decrypted === $secret;
        } catch (\Throwable $e) {
            Log::error('VirtualCard webhook: signature decryption failed', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}
