<?php

namespace App\Modules\Lending\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Lending\Events\LoanApproved;
use App\Modules\Lending\Events\LoanDefaulted;
use App\Modules\Lending\Events\LoanRepaymentInitiated;
use App\Modules\Lending\Events\LoanRequested;
use App\Modules\Lending\Models\Loan;
use App\Modules\Lending\Repositories\LoanRepositoryInterface;
use App\Modules\Lending\Repositories\LoanRepaymentRepositoryInterface;
use App\Modules\Lending\Events\LoanWrittenOff;
use App\Modules\Admin\Models\AdminUser;
use InvalidArgumentException;
use Illuminate\Support\Str;

class LendingService
{
    public function __construct(
        protected CreditScoringService           $creditScoringService,
        protected LoanRepositoryInterface        $loanRepository,
        protected LoanRepaymentRepositoryInterface $repaymentRepository
    ) {}

    /**
     * Agent requests a new micro-loan.
     */
    public function applyForLoan(Agent $agent, float $amount, int $tenureDays): Loan
    {
        // 1. Check existing active/pending loans (prevent concurrent stacking for safety)
        $activeLoans = $this->loanRepository->findByAgent($agent->id)->filter(
            fn ($l) => in_array($l->status, ['pending', 'active'])
        );
        if ($activeLoans->isNotEmpty()) {
            throw new InvalidArgumentException('Agent already has an active or pending loan.');
        }

        // 2. Evaluate credit scoring / tier eligibility
        $scoring = $this->creditScoringService->evaluate($agent);
        if (!$scoring['is_eligible']) {
            throw new InvalidArgumentException($scoring['reason']);
        }

        if ($amount > $scoring['max_amount']) {
            throw new InvalidArgumentException("Requested amount exceeds the maximum allowable limit of ₦{$scoring['max_amount']}.");
        }

        if ($amount < 10000.00) {
            throw new InvalidArgumentException('Minimum loan amount is ₦10,000.');
        }

        if ($tenureDays < 7 || $tenureDays > 90) {
            throw new InvalidArgumentException('Loan tenure must be between 7 and 90 days.');
        }

        // 3. Calculate metrics (Flat 5% interest rate for MVP)
        $interestRate = 5.00;
        $totalRepayable = $amount + ($amount * ($interestRate / 100));

        // 4. Create pending loan
        $loan = $this->loanRepository->create([
            'agent_id'            => $agent->id,
            'amount'              => $amount,
            'interest_rate'       => $interestRate,
            'total_repayable'     => $totalRepayable,
            'tenure_days'         => $tenureDays,
            'due_date'            => now()->addDays($tenureDays), // Will be updated on disbursement
            'status'              => 'pending',
            'disbursement_method' => 'wallet',
        ]);

        LoanRequested::dispatch($loan);

        return $loan;
    }

    /**
     * Admin/System approves a pending loan.
     */
    public function approveLoan(Loan $loan): Loan
    {
        if ($loan->status !== 'pending') {
            throw new InvalidArgumentException('Only pending loans can be approved.');
        }

        $this->loanRepository->updateStatus($loan, 'active');
        $loan->update(['due_date' => now()->addDays($loan->tenure_days)]);

        LoanApproved::dispatch($loan);

        return $loan->fresh();
    }

    /**
     * Initiate a repayment calculation and record.
     */
    public function initiateRepayment(Loan $loan, float $amount): void
    {
        if ($loan->status !== 'active' && $loan->status !== 'defaulted') {
            throw new InvalidArgumentException('Can only repay active or defaulted loans.');
        }

        // Calculate remaining balance
        $paid = $loan->repayments()->where('status', 'completed')->sum('amount');
        $remaining = $loan->total_repayable - $paid;

        if ($amount > $remaining) {
            throw new InvalidArgumentException("Repayment amount exceeds remaining balance of ₦{$remaining}.");
        }

        $repayment = $this->repaymentRepository->recordRepayment([
            'loan_id'        => $loan->id,
            'amount'         => $amount,
            'payment_method' => 'wallet_deduction',
            'reference'      => 'REPAY-' . Str::uuid(),
            'status'         => 'completed', // Defaults to completed for synchronous processing via events
        ]);

        // Launch event to debit the wallet via TransactionService
        LoanRepaymentInitiated::dispatch($repayment, $loan);
    }

    /**
     * Scheduled job to check for overdue active loans.
     */
    public function checkOverdueLoans(): void
    {
        $overdueLoans = $this->loanRepository->findOverdueLoans();

        foreach ($overdueLoans as $loan) {
            $this->loanRepository->updateStatus($loan, 'defaulted');
            LoanDefaulted::dispatch($loan);
        }
    }

    /**
     * Write off a loan (admin operation).
     *
     * Allowed for loans in 'defaulted' status or overdue 'active' loans.
     */
    public function writeOff(Loan $loan, AdminUser $admin, string $reason): Loan
    {
        if (!in_array($loan->status, ['defaulted', 'active'], true)) {
            throw new InvalidArgumentException('Only active or defaulted loans can be written off.');
        }

        if ($loan->status === 'active' && $loan->due_date && $loan->due_date->isFuture()) {
            throw new InvalidArgumentException('Active loans can only be written off after the due date.');
        }

        $this->loanRepository->updateStatus($loan, 'written_off');

        $loan->refresh();

        LoanWrittenOff::dispatch($loan, $admin, $reason);

        return $loan;
    }
}
