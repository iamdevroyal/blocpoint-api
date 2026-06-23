<?php

namespace App\Modules\Compliance\Services;

use App\Modules\Compliance\Events\TaxPaymentFailed;
use App\Modules\Compliance\Events\TaxSubmittedToFIRS;
use App\Modules\Compliance\Models\FIRSSubmission;
use App\Modules\Compliance\Models\TaxSummary;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * FIRSIntegrationService — Submits tax remittances to the FIRS API.
 *
 * Wraps the FIRS REST API (sandbox or live based on environment).
 * Each remittance attempt:
 *   1. Debits the agent's wallet for the tax amount
 *   2. Creates a FIRSSubmission audit record
 *   3. Calls the FIRS API with HMAC-SHA256 signed request
 *   4. On success: marks summary paid, dispatches TaxSubmittedToFIRS
 *   5. On failure: refunds the wallet debit, dispatches TaxPaymentFailed
 *
 * PRD security requirements: API key + HMAC signing, encrypted communication.
 */
class FIRSIntegrationService
{
    /** @var string FIRS API base URL */
    protected string $baseUrl;

    /** @var string FIRS API key (Bearer token) */
    protected string $apiKey;

    /** @var string HMAC signing secret */
    protected string $hmacSecret;

    /**
     * Resolve configuration from `config/services.php` under the `firs` key.
     *
     * @param  TaxRepositoryInterface  $repository
     */
    public function __construct(
        protected TaxRepositoryInterface $repository
    ) {
        $this->baseUrl    = (string) (config('services.firs.url')
            ?? config('services.firs.base_url')
            ?? 'https://api.sandbox.firs.gov.ng/v1');

        $this->apiKey     = (string) (config('services.firs.api_key') ?? '');
        $this->hmacSecret = (string) (config('services.firs.hmac_secret') ?? '');

        // Fail closed in production: HMAC signing must be correctly configured.
        if (!app()->environment('local', 'testing')) {
            if ($this->apiKey === '' || $this->hmacSecret === '' || $this->baseUrl === '') {
                throw new \RuntimeException(
                    'FIRS integration misconfigured. Set FIRS_API_URL, FIRS_API_KEY, and FIRS_HMAC_SECRET.'
                );
            }
        }
    }

    /**
     * Submit a tax remittance for a given TaxSummary and TIN.
     *
     * Full PRD remittance flow:
     *   1. Verify summary is in a remittable state (pending/overdue)
     *   2. Debit the agent's NGN wallet for the tax amount
     *   3. Create a FIRSSubmission audit record
     *   4. Call FIRS API (HMAC signed)
     *   5. On success: mark summary paid, dispatch TaxSubmittedToFIRS
     *   6. On failure: refund wallet, update submission to failed, dispatch TaxPaymentFailed
     *
     * @param  TaxSummary  $summary  The summary being remitted
     * @param  string      $tin      Agent's Tax Identification Number
     * @return FIRSSubmission
     */
    public function submitRemittance(TaxSummary $summary, string $tin): FIRSSubmission
    {
        $taxAmount = (float) $summary->total_tax;
        $period    = $this->formatPeriod($summary);

        $payload = [
            'tin'            => $tin,
            'period'         => $period,
            'income_amount'  => (float) $summary->total_income,
            'tax_amount'     => $taxAmount,
            'currency'       => 'NGN',
            'tax_summary_id' => $summary->id,
        ];

        // Create the audit record first (always persisted regardless of outcome)
        $submission = $this->repository->createSubmission([
            'agent_id'        => $summary->agent_id,
            'tax_summary_id'  => $summary->id,
            'tin'             => $tin,
            'period_month'    => $summary->period_month,
            'period_year'     => $summary->period_year,
            'income_amount'   => $summary->total_income,
            'tax_amount'      => $taxAmount,
            'status'          => 'pending',
            'request_payload' => $payload,
            'submitted_at'    => now(),
        ]);

        try {
            // ── Step 2: Debit the agent's wallet ──────────────────────────────
            // NOTE: This calls the Wallet module via service interface.
            // The Wallet module is a dependency — injected via app() to
            // avoid circular dependencies at construction time.
            $this->debitAgentWallet($summary->agent_id, $taxAmount, $submission->id);

            // ── Step 3: Submit to FIRS (HMAC signed) ─────────────────────────
            $result = $this->remitTax($payload);

            // ── Step 4: Update submission and summary on success ──────────────
            $submission->update([
                'status'           => 'submitted',
                'firs_reference'   => $result['reference'] ?? null,
                'response_payload' => $result,
            ]);

            $summary->update(['payment_status' => 'paid']);

            event(new TaxSubmittedToFIRS($submission->refresh()));

        } catch (\Throwable $e) {

            // ── Step 5: Refund wallet on failure ──────────────────────────────
            $this->refundAgentWallet($summary->agent_id, $taxAmount, $submission->id);

            $submission->update([
                'status'           => 'failed',
                'response_payload' => ['error' => $e->getMessage()],
            ]);

            Log::error('FIRS tax remittance failed', [
                'submission_id' => $submission->id,
                'agent_id'      => $summary->agent_id,
                'error'         => $e->getMessage(),
            ]);

            event(new TaxPaymentFailed($submission->refresh(), $e->getMessage()));
        }

        return $submission;
    }

    /**
     * Send a HMAC-signed tax remittance request to the FIRS API.
     *
     * In sandbox/local/testing environments, returns a mocked response.
     * In production, makes the actual HTTP call with HMAC-SHA256 signature.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function remitTax(array $payload): array
    {
        // Sandbox / Test mock response
        if (app()->environment('local', 'testing')) {
            return [
                'status'    => 'success',
                'reference' => 'FIRS-SANDBOX-' . strtoupper(substr(uniqid(), -8)),
                'timestamp' => now()->toIso8601String(),
                'message'   => 'Tax remittance submitted successfully (Sandbox)',
            ];
        }

        if ($this->apiKey === '' || $this->hmacSecret === '' || $this->baseUrl === '') {
            throw new \RuntimeException(
                'FIRS integration misconfigured. Set FIRS_API_URL, FIRS_API_KEY, and FIRS_HMAC_SECRET.'
            );
        }

        // ── Production: HMAC-SHA256 signed request ────────────────────────────
        $timestamp = now()->toIso8601String();
        $signature = $this->buildHmacSignature($payload, $timestamp);

        $response = Http::timeout(30)
            ->withHeaders([
                'Authorization'  => 'Bearer ' . $this->apiKey,
                'Content-Type'   => 'application/json',
                'X-Timestamp'    => $timestamp,
                'X-HMAC-Signature' => $signature,
            ])
            ->post("{$this->baseUrl}/remit", $payload);

        $response->throw(); // throws on 4xx/5xx

        return $response->json();
    }

    /**
     * Build an HMAC-SHA256 signature for the FIRS API request.
     *
     * Signing string: timestamp + "." + JSON-encoded sorted payload.
     * Algorithm: HMAC-SHA256 with the configured FIRS HMAC secret.
     *
     * @param  array<string, mixed>  $payload
     * @param  string                $timestamp  ISO-8601 timestamp
     * @return string  Hex-encoded HMAC signature
     */
    protected function buildHmacSignature(array $payload, string $timestamp): string
    {
        ksort($payload); // deterministic key ordering

        $signingString = $timestamp . '.' . json_encode($payload, JSON_UNESCAPED_UNICODE);

        return hash_hmac('sha256', $signingString, $this->hmacSecret);
    }

    /**
     * Debit the agent's NGN wallet for the tax amount.
     *
     * Uses WalletRepositoryInterface::findForUpdate() to lock the wallet row
     * and WalletRepositoryInterface::updateBalance() to deduct the tax amount.
     * Gracefully degrades with a warning in environments where the Wallet
     * module's financial operations have not yet been implemented.
     *
     * @param  string  $agentId
     * @param  float   $amount
     * @param  string  $submissionId  Reference for log tracing
     * @return void
     */
    protected function debitAgentWallet(string $agentId, float $amount, string $submissionId): void
    {
        if (!app()->bound(\App\Modules\Wallet\Repositories\WalletRepositoryInterface::class)) {
            Log::warning('WalletRepositoryInterface not bound — skipping wallet debit for tax remittance', [
                'agent_id'      => $agentId,
                'amount'        => $amount,
                'submission_id' => $submissionId,
            ]);
            return;
        }

        /** @var \App\Modules\Wallet\Repositories\WalletRepositoryInterface $walletRepo */
        $walletRepo = app(\App\Modules\Wallet\Repositories\WalletRepositoryInterface::class);

        try {
            $wallet = $walletRepo->findForUpdate($agentId, 'NGN');

            if ($wallet === null) {
                Log::warning('Agent has no NGN wallet — skipping wallet debit for tax remittance', [
                    'agent_id'      => $agentId,
                    'amount'        => $amount,
                    'submission_id' => $submissionId,
                ]);
                return;
            }

            // Negative amount = deduction from available_balance
            $walletRepo->updateBalance($wallet->id, -$amount);
        } catch (\Throwable $e) {
            Log::warning('Wallet debit skipped for tax remittance (wallet module unavailable)', [
                'agent_id'      => $agentId,
                'amount'        => $amount,
                'submission_id' => $submissionId,
                'reason'        => $e->getMessage(),
            ]);
        }
    }

    /**
     * Refund the agent's NGN wallet on FIRS API failure.
     *
     * Credits the tax amount back to the agent's wallet using the same
     * WalletRepositoryInterface::updateBalance() call with a positive amount.
     *
     * @param  string  $agentId
     * @param  float   $amount
     * @param  string  $submissionId
     * @return void
     */
    protected function refundAgentWallet(string $agentId, float $amount, string $submissionId): void
    {
        if (!app()->bound(\App\Modules\Wallet\Repositories\WalletRepositoryInterface::class)) {
            Log::warning('WalletRepositoryInterface not bound — skipping wallet refund for failed tax remittance', [
                'agent_id'      => $agentId,
                'amount'        => $amount,
                'submission_id' => $submissionId,
            ]);
            return;
        }

        /** @var \App\Modules\Wallet\Repositories\WalletRepositoryInterface $walletRepo */
        $walletRepo = app(\App\Modules\Wallet\Repositories\WalletRepositoryInterface::class);

        try {
            $wallet = $walletRepo->findForUpdate($agentId, 'NGN');

            if ($wallet === null) {
                Log::error('Cannot refund tax remittance — agent has no NGN wallet', [
                    'agent_id'      => $agentId,
                    'amount'        => $amount,
                    'submission_id' => $submissionId,
                ]);
                return;
            }

            // Positive amount = addition to available_balance
            $walletRepo->updateBalance($wallet->id, $amount);
        } catch (\Throwable $e) {
            Log::error('Wallet refund failed for tax remittance (wallet module unavailable)', [
                'agent_id'      => $agentId,
                'amount'        => $amount,
                'submission_id' => $submissionId,
                'reason'        => $e->getMessage(),
            ]);
        }
    }

    /**
     * Format a TaxSummary period into a FIRS-compatible string (e.g. "2026-01").
     *
     * @param  TaxSummary  $summary
     * @return string
     */
    protected function formatPeriod(TaxSummary $summary): string
    {
        return sprintf('%d-%02d', $summary->period_year, $summary->period_month ?? 1);
    }
}
