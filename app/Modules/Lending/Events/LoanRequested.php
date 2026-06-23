<?php

namespace App\Modules\Lending\Events;

use App\Modules\Lending\Models\Loan;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LoanRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(public Loan $loan) {}
}
