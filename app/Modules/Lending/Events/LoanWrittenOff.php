<?php

namespace App\Modules\Lending\Events;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Lending\Models\Loan;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * LoanWrittenOff — fired when an admin writes off a loan.
 */
class LoanWrittenOff
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Loan      $loan,
        public readonly AdminUser $admin,
        public readonly string    $reason,
    ) {}
}


