<?php

namespace App\Modules\Transfer\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Services\TierService;
use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Services\TransactionService;
use App\Modules\Transfer\Events\InternalTransferCompleted;
use App\Modules\Transfer\Events\TransferCompleted;
use App\Modules\Transfer\Events\TransferFailed;
use App\Modules\Transfer\Events\TransferInitiated;
use App\Modules\Transfer\Models\Transfer;
use App\Modules\Transfer\Repositories\TransferRepositoryInterface;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Handles both NIP (external) transfers and internal P2P wallet-to-wallet transfers.
 *
 * NIP Flow:
 *   1. Create transaction via TransactionService::orchestrate()
 *   2. NipService::submitTransfer() called as processor
 *   3. Transfer record created linking to transaction
 *   4. Events fired: TransferInitiated, TransferCompleted/TransferFailed
 *
 * Internal P2P Flow:
 *   1. Resolve recipient by phone/email
 *   2. Debit sender + credit recipient in single DB transaction
 *   3. Post balanced ledger entry
 *   4. Fire InternalTransferCompleted event
 */
class TransferService
{
    public function __construct(
        protected TransactionService          $transactionService,
        protected TransferRepositoryInterface $transferRepository,
        protected WalletService               $walletService,
        protected WalletRepositoryInterface   $walletRepository,
        protected LedgerService               $ledgerService,
        protected NipService                  $nipService,
        protected BeneficiaryService          $beneficiaryService,
        protected TierService                 $tierService,
    ) {}

    // ─── NIP (External) Transfer ──────────────────────────────

    /**
     * Resolve a bank account via NIP name enquiry.
     *
     * @param  string $bankCode       3-digit bank code
     * @param  string $accountNumber  10-digit account number
     * @return array  ['account_name', 'bank_name', 'account_number']
     */
    public function resolveAccount(string $bankCode, string $accountNumber): array
    {
        return $this->nipService->nameEnquiry($bankCode, $accountNumber);
    }

    /**
     * Initiate a NIP (external) transfer to a bank account.
     *
     * @param  string $agentId
     * @param  string $walletId
     * @param  array  $data  ['bank_code', 'bank_name', 'account_number', 'account_name', 'amount', 'fee', 'narration', 'save_beneficiary']
     * @return Transfer
     */
    public function initiateNipTransfer(string $agentId, string $walletId, array $data): Transfer
    {
        $amount = (float) $data['amount'];
        $fee    = (float) ($data['fee'] ?? 0);
        $requestedTotal = $amount + $fee;

        // Enforce tier-based single transaction limit before orchestrating.
        $this->enforceSingleTxnLimit($agentId, $amount);
        $this->enforceDailyLimit($agentId, $requestedTotal);

        $transaction = $this->transactionService->orchestrate(
            agentId:   $agentId,
            walletId:  $walletId,
            type:      Transaction::TYPE_TRANSFER,
            direction: Transaction::DIRECTION_DEBIT,
            amount:    $amount,
            fee:       $fee,
            metadata:  [
                'narration' => $data['narration'] ?? 'Transfer',
                'bank_code' => $data['bank_code'],
                'trx_name' => $data['account_name'],

            ],
            processor: function (Transaction $txn) use ($data) {
                $nipResult = $this->nipService->submitTransfer([
                    'account_number' => $data['account_number'],
                    'bank_code'      => $data['bank_code'],
                    'amount'         => $data['amount'],
                    'reference'      => $txn->reference,
                    'narration'      => $data['narration'] ?? 'Blocpoint Transfer',
                ]);
                return [
                    'reference'    => $nipResult['session_id'],
                    'raw_response' => $nipResult['raw_response'] ?? null,
                ];
            }
        );

        // Auto-save or link beneficiary
        $beneficiaryId = null;
        if (!empty($data['save_beneficiary'])) {
            $beneficiary = $this->beneficiaryService->findOrCreate($agentId, $data);
            $beneficiaryId = $beneficiary->id;
        }

        $transfer = $this->transferRepository->create([
            'transaction_id' => $transaction->id,
            'beneficiary_id' => $beneficiaryId,
            'bank_code'      => $data['bank_code'],
            'bank_name'      => $data['bank_name'] ?? 'Unknown Bank',
            'account_number' => $data['account_number'],
            'account_name'   => $data['account_name'],
            'narration'      => $data['narration'] ?? null,
            'session_id'     => $transaction->external_reference,
            'nip_response'   => $transaction->metadata['raw_response'] ?? null,
        ]);

        event(new TransferInitiated($transaction, $data['bank_code'], $data['account_number']));

        if ($transaction->status === Transaction::STATUS_COMPLETED) {
            event(new TransferCompleted($transaction, $transfer->session_id ?? ''));
        }

        return $transfer;
    }

    /**
     * Process a NIP callback (webhook from NIP gateway).
     *
     * @param  string $sessionId    NIP session ID
     * @param  string $status       'success' or 'failed'
     * @param  array  $nipResponse  Full NIP response body
     * @return void
     */
    public function processCallback(string $sessionId, string $status, array $nipResponse): void
    {
        $transfer = $this->transferRepository->findBySessionId($sessionId);

        if (!$transfer) {
            Log::warning('NIP callback: transfer not found for session_id', [
                'session_id' => $sessionId,
                'status'     => $status,
            ]);
            return;
        }

        $transfer->update(['nip_response' => $nipResponse]);
        $transaction = $transfer->transaction;

        if ($status === 'success') {
            $this->transactionService->findByReference($transaction->reference);
            event(new TransferCompleted($transaction, $sessionId));
        } else {
            Log::warning('NIP callback: transfer failed, reversing wallet debit', [
                'session_id'        => $sessionId,
                'transfer_id'       => $transfer->id,
                'transaction_id'    => $transaction->id,
                'transaction_ref'   => $transaction->reference,
                'wallet_id'         => $transaction->wallet_id,
                'total_amount'      => (float) $transaction->total_amount,
                'nip_response_code' => $nipResponse['responseCode'] ?? $nipResponse['code'] ?? null,
            ]);

            // Reverse the wallet debit
            $this->walletService->credit(
                $transaction->wallet_id,
                (float) $transaction->total_amount,
                "nip_reversal:{$transaction->reference}"
            );
            event(new TransferFailed($transaction, 'NIP transfer failed'));
        }
    }

    /**
     * Request a reversal for a completed transfer.
     *
     * @param  Transfer $transfer
     * @return void
     */
    public function requestReversal(Transfer $transfer): void
    {
        $transaction = $transfer->transaction;

        Log::info('Transfer reversal requested', [
            'transfer_id'     => $transfer->id,
            'transaction_id'  => $transaction->id,
            'transaction_ref' => $transaction->reference,
            'wallet_id'       => $transaction->wallet_id,
            'total_amount'    => (float) $transaction->total_amount,
        ]);

        // Credit the wallet back
        $this->walletService->credit(
            $transaction->wallet_id,
            (float) $transaction->total_amount,
            "reversal:{$transaction->reference}"
        );

        // Post reversal ledger entry.
        // Use a fresh UUID as correlationId (postgres uuid column) — the reference
        // string is cross-referenceable via txnId on the ledger entry.
        $this->ledgerService->postRefundEntry(
            (string) Str::uuid(),
            $transaction->wallet_id,
            (float) $transaction->total_amount,
            $transaction->id
        );

        // Transition state
        $this->transactionService->findByReference($transaction->reference);
    }

    // ─── Internal (P2P) Transfer ──────────────────────────────

    /**
     * Resolve an internal BlocPoint recipient by phone or email.
     *
     * @param  string $identifier  Phone number or email address
     * @return array|null  ['name', 'masked_identifier', 'wallet_id', 'agent_id'] or null
     */
    public function resolveInternalRecipient(string $identifier): ?array
    {
        $agent = Agent::where('phone', $identifier)
            ->orWhere('email', $identifier)
            ->first();

        if (!$agent) {
            return null;
        }

        $wallet = $this->walletService->getOrCreateWallet($agent->id, 'NGN');

        return [
            'name'              => $agent->first_name . ' ' . $agent->last_name,
            'masked_identifier' => $this->maskIdentifier($identifier),
            'wallet_id'         => $wallet->id,
            'agent_id'          => $agent->id,
        ];
    }

    /**
     * Initiate an internal P2P wallet-to-wallet transfer.
     *
     * Accepts either:
     *  - $walletTag (new flow)   — resolved to recipient wallet_id via WalletRepository
     *  - $recipientWalletId (legacy flow) — phone/email resolved UUID passed directly
     *
     * @param  string      $senderAgentId
     * @param  string      $sourceCurrency     Which wallet to debit ('NGN', 'KES', …)
     * @param  float       $amount
     * @param  string      $narration
     * @param  string|null $recipientWalletId  Legacy: pre-resolved wallet UUID
     * @param  string|null $walletTag          New: recipient wallet tag (BLP-XXXXX-{CUR})
     * @return Transaction
     *
     * @throws \InvalidArgumentException If recipient resolves to the sender's own wallet
     * @throws \InvalidArgumentException If wallet_tag is not found
     */
    public function initiateInternal(
        string  $senderAgentId,
        string  $sourceCurrency    = 'NGN',
        float   $amount            = 0,
        string  $narration         = 'Internal transfer',
        ?string $recipientWalletId = null,
        ?string $walletTag         = null,
    ): Transaction {
        // ── Resolve recipient ────────────────────────────────────────────────────
        if ($walletTag) {
            // New wallet-tag flow: resolve via repository (repository pattern)
            $recipientWallet = $this->walletRepository->findByTag($walletTag);
            if (!$recipientWallet) {
                throw new \InvalidArgumentException("Wallet tag '{$walletTag}' not found.");
            }
            $recipientWalletId = $recipientWallet->id;
        }

        if (!$recipientWalletId) {
            throw new \InvalidArgumentException('A recipient wallet ID or wallet tag is required.');
        }

        // ── Resolve sender's wallet by currency ──────────────────────────────────
        $senderWallet = $this->walletRepository->findByAgentAndCurrency($senderAgentId, strtoupper($sourceCurrency));
        if (!$senderWallet) {
            throw new \InvalidArgumentException("You do not have a {$sourceCurrency} wallet.");
        }
        $senderWalletId = $senderWallet->id;

        if ($senderWalletId === $recipientWalletId) {
            throw new \InvalidArgumentException('Cannot transfer to your own wallet.');
        }

        // ── Currency match guard ─────────────────────────────────────────────────
        // Resolve recipient wallet to check its currency. Cross-currency P2P is not
        // allowed — transfers must happen between same-currency wallets. Use the
        // Conversion module for currency exchange.
        if (isset($recipientWallet)) {
            $recipientCurrency = strtoupper($recipientWallet->currency ?? '');
        } else {
            // Legacy recipientWalletId path: load the wallet to check currency
            $recipientWallet   = $this->walletRepository->find($recipientWalletId);
            $recipientCurrency = $recipientWallet ? strtoupper($recipientWallet->currency) : null;
        }

        if ($recipientCurrency && $recipientCurrency !== strtoupper($sourceCurrency)) {
            throw new \InvalidArgumentException(
                "Cross-currency transfers are not allowed. "
                . "You are sending {$sourceCurrency} but the recipient's wallet is {$recipientCurrency}. "
                . "Use the Convert feature to exchange currencies."
            );
        }

        return DB::connection('core')->transaction(function () use (
            $senderAgentId, $senderWalletId, $recipientWalletId, $amount, $narration, $walletTag
        ) {
            // Enforce tier-based limits before debiting
            $this->enforceSingleTxnLimit($senderAgentId, $amount);
            $this->enforceDailyLimit($senderAgentId, $amount);

            $reference = 'P2P-' . Str::uuid()->toString();

            // Debit sender
            $this->walletService->debit($senderWalletId, $amount, "p2p:{$reference}");

            // Credit recipient
            $this->walletService->credit($recipientWalletId, $amount, "p2p_received:{$reference}");

            // Create debit transaction record for sender
            $senderTxn = Transaction::create([
                'agent_id'        => $senderAgentId,
                'wallet_id'       => $senderWalletId,
                'reference'       => $reference,
                'type'            => Transaction::TYPE_INTERNAL_TRANSFER,
                'direction'       => Transaction::DIRECTION_DEBIT,
                'amount'          => $amount,
                'fee'             => 0,
                'total_amount'    => $amount,
                'currency'        => strtoupper($sourceCurrency),
                'status'          => Transaction::STATUS_COMPLETED,
                'recipient_label' => $walletTag ?? $this->maskIdentifier($recipientWalletId),
                'metadata'        => [
                    'narration'  => $narration,
                    'trx_name'   => $narration,
                    'wallet_tag' => $walletTag,
                ],
            ]);

            // Post balanced ledger entry.
            // Use senderTxn->id as correlationId — must be a UUID (postgres uuid column).
            // The P2P reference string is stored on the Transaction row for display purposes.
            $this->ledgerService->postInternalTransferEntry(
                $senderTxn->id,         // UUID correlationId — NOT the 'P2P-...' string
                $senderWalletId,
                $recipientWalletId,
                $amount,
                $senderTxn->id
            );

            event(new InternalTransferCompleted($senderTxn, $senderWalletId, $recipientWalletId, $amount));

            return $senderTxn;
        });
    }

    /**
     * Enforce tier-based single transaction limit for the given agent and amount.
     *
     * Uses TierService::getAgentTierLimits() and throws a \RuntimeException
     * if the requested amount exceeds the agent's single_txn_limit. This is in
     * addition to balance checks performed by Wallet/Transaction services.
     *
     * @param  string $agentId
     * @param  float  $amount
     * @return void
     */
    protected function enforceSingleTxnLimit(string $agentId, float $amount): void
    {
        /** @var Agent $agent */
        $agent = Agent::on('core')->with('tier')->findOrFail($agentId);

        $limits      = $this->tierService->getAgentTierLimits($agent);
        $singleLimit = (float) ($limits['single_txn_limit'] ?? 0);

        if ($singleLimit > 0 && $amount > $singleLimit) {
            throw new \RuntimeException(
                sprintf(
                    'Transfer amount %.2f exceeds your single transaction limit of %.2f for Tier %d.',
                    $amount,
                    $singleLimit,
                    $agent->tier->level ?? 0
                )
            );
        }
    }

    /**
     * Enforce tier-based daily outflow limit for the given agent and requested total.
     *
     * Daily total is computed from today's debit transactions (pending + completed),
     * summing Transaction.total_amount. This prevents multiple in-flight transfers
     * from bypassing the daily cap.
     *
     * @param  string $agentId
     * @param  float  $requestedTotal  amount + fee (if applicable)
     * @return void
     */
    protected function enforceDailyLimit(string $agentId, float $requestedTotal): void
    {
        /** @var Agent $agent */
        $agent = Agent::on('core')->with('tier')->findOrFail($agentId);

        $limits     = $this->tierService->getAgentTierLimits($agent);
        $dailyLimit = (float) ($limits['daily_limit'] ?? 0);

        if ($dailyLimit <= 0) {
            return;
        }

        $todayTotal = (float) Transaction::on('core')
            ->where('agent_id', $agentId)
            ->where('direction', Transaction::DIRECTION_DEBIT)
            ->whereIn('type', [Transaction::TYPE_TRANSFER, Transaction::TYPE_INTERNAL_TRANSFER])
            ->whereIn('status', [Transaction::STATUS_PENDING, Transaction::STATUS_COMPLETED])
            ->where('created_at', '>=', now()->startOfDay())
            ->sum('total_amount');

        if (($todayTotal + $requestedTotal) > $dailyLimit) {
            throw new \RuntimeException(
                sprintf(
                    'This transfer would exceed your daily limit of %.2f. Today: %.2f, requested: %.2f.',
                    $dailyLimit,
                    $todayTotal,
                    $requestedTotal
                )
            );
        }
    }

    /**
     * Mask a phone number or email for privacy.
     *
     * @param  string $identifier
     * @return string
     */
    private function maskIdentifier(string $identifier): string
    {
        if (str_contains($identifier, '@')) {
            [$user, $domain] = explode('@', $identifier);
            return substr($user, 0, 2) . '***@' . $domain;
        }

        $len = strlen($identifier);
        if ($len > 6) {
            return substr($identifier, 0, 4) . str_repeat('*', $len - 6) . substr($identifier, -2);
        }

        return '****';
    }
}
