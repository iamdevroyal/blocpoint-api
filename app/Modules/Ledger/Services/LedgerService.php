<?php

namespace App\Modules\Ledger\Services;

use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\LedgerEntry;
use App\Modules\Ledger\Repositories\LedgerRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * High-level ledger service that provides typed helpers for common
 * financial events. All writes delegate to LedgerRepositoryInterface
 * which enforces the balanced-entry invariant.
 */
class LedgerService
{
    public function __construct(
        private readonly LedgerRepositoryInterface $repository
    ) {}

    /**
     * Post a raw balanced ledger entry.
     *
     * @param  string       $entryType     e.g. 'transfer', 'fee', 'refund'
     * @param  string       $correlationId
     * @param  array        $lines         Each: ['account_code', 'wallet_id'?, 'dr_cr', 'amount', 'description'?]
     * @param  string|null  $description
     * @param  string|null  $txnId
     * @return LedgerEntry
     */
    public function postEntry(
        string  $entryType,
        string  $correlationId,
        array   $lines,
        ?string $description = null,
        ?string $txnId = null
    ): LedgerEntry {
        return $this->repository->postEntry(
            $correlationId,
            $description ?? $entryType,
            $entryType,
            $lines,
            $txnId
        );
    }

    /**
     * Post a double-entry for an external (NIP) wallet-to-bank transfer.
     * Debits the agent wallet account, credits the transfer-out system account.
     *
     * @param  string $correlationId
     * @param  string $senderWalletId
     * @param  float  $amount
     * @param  float  $fee
     * @param  string $txnId
     * @return LedgerEntry
     */
    public function postTransferEntry(
        string $correlationId,
        string $senderWalletId,
        float  $amount,
        float  $fee,
        string $txnId
    ): LedgerEntry {
        $lines = [
            [
                'account_code' => Account::CODE_AGENT_WALLET,
                'wallet_id'    => $senderWalletId,
                'dr_cr'        => 'debit',
                'amount'       => $amount + $fee,
                'description'  => 'Transfer debit',
            ],
            [
                'account_code' => Account::CODE_TRANSFER_OUT,
                'wallet_id'    => null,
                'dr_cr'        => 'credit',
                'amount'       => $amount,
                'description'  => 'Transfer principal credit',
            ],
            [
                'account_code' => Account::CODE_FEE_INCOME,
                'wallet_id'    => null,
                'dr_cr'        => 'credit',
                'amount'       => $fee,
                'description'  => 'Transfer fee income',
            ],
        ];

        // Remove fee line if fee is zero to keep entry balanced
        if ($fee == 0) {
            $lines = [
                ['account_code' => Account::CODE_AGENT_WALLET, 'wallet_id' => $senderWalletId, 'dr_cr' => 'debit',  'amount' => $amount, 'description' => 'Transfer debit'],
                ['account_code' => Account::CODE_TRANSFER_OUT, 'wallet_id' => null,             'dr_cr' => 'credit', 'amount' => $amount, 'description' => 'Transfer credit'],
            ];
        }

        return $this->repository->postEntry($correlationId, 'NIP Transfer', 'transfer', $lines, $txnId);
    }

    /**
     * Post a double-entry for an internal (P2P) user-to-user transfer.
     * Debits sender wallet, credits recipient wallet — no NIP rails involved.
     *
     * @param  string $correlationId
     * @param  string $senderWalletId
     * @param  string $recipientWalletId
     * @param  float  $amount
     * @param  string $txnId
     * @return LedgerEntry
     */
    public function postInternalTransferEntry(
        string $correlationId,
        string $senderWalletId,
        string $recipientWalletId,
        float  $amount,
        string $txnId
    ): LedgerEntry {
        $lines = [
            [
                'account_code' => Account::CODE_AGENT_WALLET,
                'wallet_id'    => $senderWalletId,
                'dr_cr'        => 'debit',
                'amount'       => $amount,
                'description'  => 'Internal transfer debit',
            ],
            [
                'account_code' => Account::CODE_AGENT_WALLET,
                'wallet_id'    => $recipientWalletId,
                'dr_cr'        => 'credit',
                'amount'       => $amount,
                'description'  => 'Internal transfer credit',
            ],
        ];

        return $this->repository->postEntry($correlationId, 'Internal Transfer', 'internal_transfer', $lines, $txnId);
    }

    /**
     * Post a fee-only ledger entry.
     *
     * @param  string $correlationId
     * @param  string $walletId
     * @param  float  $feeAmount
     * @param  string $feeDescription
     * @param  string $txnId
     * @return LedgerEntry
     */
    public function postFeeEntry(
        string $correlationId,
        string $walletId,
        float  $feeAmount,
        string $feeDescription,
        string $txnId
    ): LedgerEntry {
        $lines = [
            ['account_code' => Account::CODE_AGENT_WALLET, 'wallet_id' => $walletId, 'dr_cr' => 'debit',  'amount' => $feeAmount, 'description' => $feeDescription],
            ['account_code' => Account::CODE_FEE_INCOME,   'wallet_id' => null,      'dr_cr' => 'credit', 'amount' => $feeAmount, 'description' => $feeDescription],
        ];

        return $this->repository->postEntry($correlationId, $feeDescription, 'fee', $lines, $txnId);
    }

    /**
     * Post a refund entry — credits the agent wallet (reverses a prior debit).
     *
     * @param  string $correlationId
     * @param  string $walletId
     * @param  float  $amount
     * @param  string $txnId
     * @return LedgerEntry
     */
    public function postRefundEntry(
        string $correlationId,
        string $walletId,
        float  $amount,
        string $txnId
    ): LedgerEntry {
        $lines = [
            ['account_code' => Account::CODE_SYSTEM_LIABILITIES, 'wallet_id' => null,     'dr_cr' => 'debit',  'amount' => $amount, 'description' => 'Refund source'],
            ['account_code' => Account::CODE_AGENT_WALLET,       'wallet_id' => $walletId, 'dr_cr' => 'credit', 'amount' => $amount, 'description' => 'Refund to agent'],
        ];

        return $this->repository->postEntry($correlationId, 'Dispute Refund', 'refund', $lines, $txnId);
    }

    /**
     * Post a double-entry for a fiat-to-fiat wallet conversion.
     *
     * Four-line balanced entry:
     *   DR  source agent wallet   fromAmount   (total debit incl. fee)
     *   CR  target agent wallet   toAmount     (net credit to target)
     *   CR  fee income            feeAmount    (revenue recognition)
     *   DR  fx spread / commission feeAmount   (contra — keeps DR = CR)
     *
     * If fee is zero the last two lines are omitted (2-line entry).
     *
     * @param  string $correlationId    Conversion reference (e.g. BPC-XXXXXXXX)
     * @param  string $sourceWalletId   UUID of the source wallet (debit side)
     * @param  string $targetWalletId   UUID of the target wallet (credit side)
     * @param  float  $fromAmount       Gross amount debited from source (incl. fee)
     * @param  float  $toAmount         Net amount credited to target
     * @param  float  $feeAmount        Fee charged in source currency
     * @param  string $txnId            The ConversionTransaction UUID for cross-reference
     * @return LedgerEntry
     */
    public function postConversionEntry(
        string  $correlationId,
        string  $sourceWalletId,
        string  $targetWalletId,
        float   $fromAmount,
        float   $toAmount,
        float   $feeAmount,
        ?string $txnId = null
    ): LedgerEntry {
        $totalDebit = round($fromAmount + $feeAmount, 4); // fee is ON TOP, not deducted from principal

        /**
         * Entry 1 — Source currency side (fee-on-top model).
         *
         * Total wallet debit = principal + fee.
         * The debit is split: full principal goes to FX clearing, fee goes to income.
         *
         *   DR  source agent wallet    totalDebit   (principal + fee leaves wallet)
         *   CR  FX spread clearing     fromAmount   (full principal forwarded to FX)
         *   CR  fee income             feeAmount    (fee revenue)
         *
         * Balance: totalDebit == fromAmount + feeAmount  ✓
         */
        $sourceLines = [
            [
                'account_code' => Account::CODE_AGENT_WALLET,
                'wallet_id'    => $sourceWalletId,
                'dr_cr'        => 'debit',
                'amount'       => $totalDebit,  // principal + fee
                'description'  => 'Conversion debit (principal + fee)',
            ],
            [
                'account_code' => Account::CODE_FX_SPREAD,
                'wallet_id'    => null,
                'dr_cr'        => 'credit',
                'amount'       => $fromAmount,  // full principal sent to FX
                'description'  => 'FX principal sent to clearing',
            ],
        ];

        if ($feeAmount > 0) {
            $sourceLines[] = [
                'account_code' => Account::CODE_FEE_INCOME,
                'wallet_id'    => null,
                'dr_cr'        => 'credit',
                'amount'       => $feeAmount,
                'description'  => 'Conversion fee income',
            ];
        }

        $entry = $this->repository->postEntry(
            $correlationId,
            'Wallet Conversion — Source Side',
            'conversion',
            $sourceLines,
            $txnId  // null-safe: repository already accepts ?string, null stored correctly by PG
        );

        /**
         * Entry 2 — Target currency (e.g. KES) side.
         *
         * The FX clearing account funds the target wallet.
         * Both lines are in target currency units so they balance.
         *
         *   DR  FX spread clearing     toAmount           (principal received from FX)
         *   CR  target agent wallet    toAmount           (credit to target wallet)
         *
         * Balance check: toAmount == toAmount  ✓
         */
        $targetLines = [
            [
                'account_code' => Account::CODE_FX_SPREAD,
                'wallet_id'    => null,
                'dr_cr'        => 'debit',
                'amount'       => $toAmount,
                'description'  => 'FX principal received from clearing',
            ],
            [
                'account_code' => Account::CODE_AGENT_WALLET,
                'wallet_id'    => $targetWalletId,
                'dr_cr'        => 'credit',
                'amount'       => $toAmount,
                'description'  => 'Conversion credit to target wallet',
            ],
        ];

        $this->repository->postEntry(
            (string) \Illuminate\Support\Str::uuid(), // target entry needs its own UUID correlation
            'Wallet Conversion — Target Side',
            'conversion',
            $targetLines,
            $txnId
        );

        return $entry;
    }

    /**
     * Get all ledger entries for a correlation ID.
     *
     * @param  string $correlationId
     * @return Collection
     */
    public function forCorrelation(string $correlationId): Collection
    {
        return $this->repository->forCorrelation($correlationId);
    }

    /**
     * Get all ledger lines for a wallet ID.
     *
     * @param  string $walletId
     * @return Collection
     */
    public function forWallet(string $walletId): Collection
    {
        return $this->repository->forWallet($walletId);
    }

    // ─── Yellow Card: USD Funding (NGN → USD Collection) ──────────────────

    /**
     * Post the ledger entry when a USD funding collection is initiated.
     * NGN agent wallet → YC Collection Asset (funds in transit, pending settlement).
     *
     * DR  Agent NGN Wallet         ngnAmount   (NGN leaves the wallet)
     * CR  YC Collection Asset      ngnAmount   (NGN forwarded to YC virtual account, pending)
     *
     * @param  string $correlationId   Sequence ID (e.g. USD-FUND-xxxx)
     * @param  string $ngnWalletId     Agent's NGN wallet UUID
     * @param  float  $ngnAmount       Amount in NGN debited
     * @param  string $txnId           Transaction UUID
     * @return LedgerEntry
     */
    public function postUsdFundingInitiated(
        string $correlationId,
        string $ngnWalletId,
        float  $ngnAmount,
        string $txnId
    ): LedgerEntry {
        $lines = [
            [
                'account_code' => Account::CODE_AGENT_WALLET,
                'wallet_id'    => $ngnWalletId,
                'dr_cr'        => 'debit',
                'amount'       => $ngnAmount,
                'description'  => 'NGN debit — USD funding initiated',
            ],
            [
                'account_code' => Account::CODE_YC_COLLECTION_ASSET,
                'wallet_id'    => null,
                'dr_cr'        => 'credit',
                'amount'       => $ngnAmount,
                'description'  => 'NGN forwarded to YC collection account',
            ],
        ];

        return $this->repository->postEntry(
            $correlationId,
            'USD Funding Initiated — NGN → YC Collection',
            'usd_funding_initiated',
            $lines,
            $txnId
        );
    }

    /**
     * Post the ledger entry when YC confirms collection and USD is credited.
     * YC Collection Asset clears → Agent USD Wallet funded.
     *
     * DR  YC Collection Asset      usdAmount   (asset decreases — collection settled)
     * CR  Agent USD Wallet         usdAmount   (USD credited to agent wallet)
     *
     * @param  string $correlationId   Sequence ID (e.g. USD-FUND-xxxx)
     * @param  string $usdWalletId     Agent's USD wallet UUID
     * @param  float  $usdAmount       Amount in USD credited
     * @param  string $txnId           Transaction UUID
     * @return LedgerEntry
     */
    public function postUsdFundingComplete(
        string $correlationId,
        string $usdWalletId,
        float  $usdAmount,
        string $txnId
    ): LedgerEntry {
        $lines = [
            [
                'account_code' => Account::CODE_YC_COLLECTION_ASSET,
                'wallet_id'    => null,
                'dr_cr'        => 'debit',
                'amount'       => $usdAmount,
                'description'  => 'YC collection settled — funding confirmed',
            ],
            [
                'account_code' => Account::CODE_AGENT_WALLET,
                'wallet_id'    => $usdWalletId,
                'dr_cr'        => 'credit',
                'amount'       => $usdAmount,
                'description'  => 'USD credited to agent wallet',
            ],
        ];

        return $this->repository->postEntry(
            $correlationId,
            'USD Funding Complete — YC Collection → USD Wallet',
            'usd_funding_complete',
            $lines,
            $txnId
        );
    }

    // ─── Yellow Card: Cross-Border Remittance ──────────────────────────────

    /**
     * Post the ledger entry when a remittance is accepted (USD wallet held/escrowed).
     * Funds leave the agent wallet and move to a payable liability pending YC disbursement.
     *
     * DR  Agent USD Wallet         usdAmount   (USD debited from wallet)
     * CR  USD Payable (Liability)  usdAmount   (USD held pending YC disbursement)
     *
     * @param  string $correlationId   Sequence ID (e.g. REMIT-xxxx)
     * @param  string $usdWalletId     Agent's USD wallet UUID
     * @param  float  $usdAmount       Amount in USD
     * @param  string $txnId           Transaction UUID
     * @return LedgerEntry
     */
    public function postRemittanceHold(
        string $correlationId,
        string $usdWalletId,
        float  $usdAmount,
        string $txnId
    ): LedgerEntry {
        $lines = [
            [
                'account_code' => Account::CODE_AGENT_WALLET,
                'wallet_id'    => $usdWalletId,
                'dr_cr'        => 'debit',
                'amount'       => $usdAmount,
                'description'  => 'USD debited — remittance hold',
            ],
            [
                'account_code' => Account::CODE_USD_PAYABLE,
                'wallet_id'    => null,
                'dr_cr'        => 'credit',
                'amount'       => $usdAmount,
                'description'  => 'USD payable — pending YC disbursement',
            ],
        ];

        return $this->repository->postEntry(
            $correlationId,
            'Remittance Hold — USD Wallet → USD Payable',
            'remittance_hold',
            $lines,
            $txnId
        );
    }

    /**
     * Post the ledger entry when YC confirms PAYMENT.COMPLETE.
     * USD Payable clears → YC Partner Balance (funds disbursed).
     *
     * DR  USD Payable (Liability)  usdAmount   (liability settled)
     * CR  YC Partner Balance       usdAmount   (funds forwarded to YC partner)
     *
     * @param  string $correlationId   Sequence ID (e.g. REMIT-xxxx)
     * @param  float  $usdAmount       Amount in USD disbursed
     * @param  string $txnId           Transaction UUID
     * @return LedgerEntry
     */
    public function postRemittanceComplete(
        string $correlationId,
        float  $usdAmount,
        string $txnId
    ): LedgerEntry {
        $lines = [
            [
                'account_code' => Account::CODE_USD_PAYABLE,
                'wallet_id'    => null,
                'dr_cr'        => 'debit',
                'amount'       => $usdAmount,
                'description'  => 'USD payable cleared — payment complete',
            ],
            [
                'account_code' => Account::CODE_TRANSFER_OUT,
                'wallet_id'    => null,
                'dr_cr'        => 'credit',
                'amount'       => $usdAmount,
                'description'  => 'Funds forwarded to YC partner / recipient',
            ],
        ];

        return $this->repository->postEntry(
            $correlationId,
            'Remittance Complete — USD Payable → YC Partner',
            'remittance_complete',
            $lines,
            $txnId
        );
    }

    /**
     * Post the ledger reversal when a remittance fails after the wallet was debited.
     * USD Payable reverses back to the Agent USD Wallet (refund).
     *
     * DR  USD Payable (Liability)  usdAmount   (liability cancelled)
     * CR  Agent USD Wallet         usdAmount   (USD restored to agent)
     *
     * @param  string $correlationId   Sequence ID (e.g. REMIT-xxxx)
     * @param  string $usdWalletId     Agent's USD wallet UUID
     * @param  float  $usdAmount       Amount in USD refunded
     * @param  string $txnId           Transaction UUID
     * @return LedgerEntry
     */
    public function postRemittanceRefund(
        string $correlationId,
        string $usdWalletId,
        float  $usdAmount,
        string $txnId
    ): LedgerEntry {
        $lines = [
            [
                'account_code' => Account::CODE_USD_PAYABLE,
                'wallet_id'    => null,
                'dr_cr'        => 'debit',
                'amount'       => $usdAmount,
                'description'  => 'USD payable reversed — remittance failed',
            ],
            [
                'account_code' => Account::CODE_AGENT_WALLET,
                'wallet_id'    => $usdWalletId,
                'dr_cr'        => 'credit',
                'amount'       => $usdAmount,
                'description'  => 'USD refunded to agent wallet',
            ],
        ];

        return $this->repository->postEntry(
            $correlationId,
            'Remittance Refund — USD Payable → Agent USD Wallet',
            'remittance_refund',
            $lines,
            $txnId
        );
    }
}

