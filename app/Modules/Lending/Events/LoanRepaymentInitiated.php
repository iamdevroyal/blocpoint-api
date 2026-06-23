<?php

namespace App\Modules\Lending\Events;

use App\Modules\Lending\Models\Loan;
use App\Modules\Lending\Models\LoanRepayment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LoanRepaymentInitiated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public LoanRepayment $repayment,
        public Loan $loan
    ) {}
}
