<?php

namespace App\Modules\Lending\Repositories;

use App\Modules\Lending\Models\LoanRepayment;
use Illuminate\Support\Collection;

class EloquentLoanRepaymentRepository implements LoanRepaymentRepositoryInterface
{
    public function recordRepayment(array $data): LoanRepayment
    {
        return LoanRepayment::create($data);
    }

    public function findByLoan(string $loanId): Collection
    {
        return LoanRepayment::where('loan_id', $loanId)->latest()->get();
    }

    public function findByReference(string $reference): ?LoanRepayment
    {
        return LoanRepayment::where('reference', $reference)->first();
    }
}
