<?php

namespace App\Modules\Savings\Events;

use App\Modules\Savings\Models\SavingsTransaction;
use App\Modules\Savings\Models\SavingsVault;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when an agent successfully withdraws from any savings vault.
 */
class SavingsWithdrawn
{
    use Dispatchable, SerializesModels;

    /**
     * @param  SavingsVault       $vault        The vault that was debited
     * @param  SavingsTransaction $transaction  The corresponding savings transaction
     */
    public function __construct(
        public readonly SavingsVault $vault,
        public readonly SavingsTransaction $transaction,
    ) {}
}
