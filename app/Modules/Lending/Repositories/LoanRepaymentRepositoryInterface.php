<?php

namespace App\Modules\Lending\Repositories;

use App\Modules\Lending\Models\LoanRepayment;
use Illuminate\Support\Collection;

interface LoanRepaymentRepositoryInterface
{
    /**
     * Record a new loan repayment.
     */
    public function recordRepayment(array $data): LoanRepayment;

    /**
     * Find all repayments for a given loan.
     */
    public function findByLoan(string $loanId): Collection;
    
    /**
     * Find a repayment by reference
     */
    public function findByReference(string $reference): ?LoanRepayment;
}
