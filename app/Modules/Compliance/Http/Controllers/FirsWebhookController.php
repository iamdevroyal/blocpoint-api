<?php

namespace App\Modules\Compliance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * FirsWebhookController — Handles incoming webhooks from the FIRS tax API.
 *
 * Security:
 * - IP allowlisting via config('services.firs.webhook_ips')
 * - HMAC-SHA256 signature verification using FIRS_HMAC_SECRET
 *
 * Expected headers:
 * - X-Timestamp: ISO-8601 timestamp
 * - X-HMAC-Signature: hex-encoded HMAC over "{timestamp}.{sorted-json-payload}"
 *
 * Expected payload (MVP):
 * - submission_id: UUID of FIRSSubmission
 * - status: 'submitted' | 'confirmed' | 'failed'
 * - reference: FIRS reference string (optional)
 */
class FirsWebhookController extends Controller
{
    public function __construct(
        protected TaxRepositoryInterface $taxRepository
    ) {
    }

    /**
     * Handle FIRS webhook callback.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function handle(Request $request): JsonResponse
    {
        // 1. IP allowlisting (if configured)
        $allowedIps = config('services.firs.webhook_ips', []);
        $requestIp  = $request->ip();

        if (!empty($allowedIps) && !in_array($requestIp, $allowedIps, true)) {
            Log::warning('FIRS webhook rejected due to IP not allowlisted', ['ip' => $requestIp]);

            return response()->json(['message' => 'Forbidden'], 403);
        }

        // 2. Signature verification (skipped in local/testing for DX)
        if (!app()->environment('local', 'testing')) {
            $timestamp = (string) $request->header('X-Timestamp', '');
            $signature = (string) $request->header('X-HMAC-Signature', '');

            if ($timestamp === '' || $signature === '') {
                Log::warning('FIRS webhook missing HMAC headers');

                return response()->json(['message' => 'Invalid signature'], 400);
            }

            // Basic replay protection: accept timestamps within ±5 minutes of now
            try {
                $ts = now()->parse($timestamp);
            } catch (\Throwable) {
                return response()->json(['message' => 'Invalid timestamp'], 400);
            }

            if ($ts->lt(now()->subMinutes(5)) || $ts->gt(now()->addMinutes(5))) {
                Log::warning('FIRS webhook timestamp outside allowed window', ['timestamp' => $timestamp]);

                return response()->json(['message' => 'Stale or invalid timestamp'], 400);
            }

            $payload      = $request->all();
            $computedSign = $this->buildHmacSignature($payload, $timestamp);

            if (!hash_equals($computedSign, $signature)) {
                Log::warning('FIRS webhook signature mismatch');

                return response()->json(['message' => 'Invalid signature'], 400);
            }
        }

        $payload      = $request->all();
        $submissionId = $payload['submission_id'] ?? null;
        $status       = strtolower((string) ($payload['status'] ?? ''));
        $reference    = $payload['reference'] ?? null;

        if (!$submissionId || !Str::isUuid($submissionId)) {
            // Gracefully accept unknown or malformed payloads
            return response()->json(['message' => 'Ignored (no submission_id)'], 202);
        }

        $submission = $this->taxRepository->findSubmissionById($submissionId);
        if ($submission === null) {
            return response()->json(['message' => 'Ignored (unknown submission)'], 202);
        }

        $update = [
            'response_payload' => $payload,
        ];

        if ($reference !== null) {
            $update['firs_reference'] = $reference;
        }

        if (in_array($status, ['confirmed', 'success', 'completed'], true)) {
            $update['status']       = 'confirmed';
            $update['confirmed_at'] = now();

            $submission->update($update);

            $summary = $submission->summary;
            if ($summary !== null && $summary->payment_status !== 'paid') {
                $summary->update(['payment_status' => 'paid']);
            }
        } elseif (in_array($status, ['failed', 'error'], true)) {
            $update['status'] = 'failed';
            $submission->update($update);
        } else {
            // Other intermediate states: just store payload/reference
            $submission->update($update);
        }

        return response()->json(['message' => 'OK'], 200);
    }

    /**
     * Build an HMAC-SHA256 signature for webhook verification.
     *
     * @param  array<string, mixed>  $payload
     * @param  string                $timestamp
     * @return string
     */
    protected function buildHmacSignature(array $payload, string $timestamp): string
    {
        ksort($payload);

        $signingString = $timestamp . '.' . json_encode($payload, JSON_UNESCAPED_UNICODE);

        return hash_hmac('sha256', $signingString, (string) config('services.firs.hmac_secret', ''));
    }
}


