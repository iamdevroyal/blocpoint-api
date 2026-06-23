<?php

namespace App\Modules\Savings\Jobs;

use App\Modules\Savings\Models\SavingsTransaction;
use App\Modules\Savings\Models\SavingsVault;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Reconcile Savings Ledger Job
 *
 * Scheduled weekly on Sunday at 02:00.
 * Compares net savings_transactions totals against savings_vaults balances.
 * Logs any discrepancies for admin review.
 */
class ReconcileSavingsLedgerJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var int Maximum attempts before failing */
    public int $tries = 2;

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $discrepancies = [];
        $products      = ['blocflex', 'bloclock', 'blocgoal', 'blocround'];

        foreach ($products as $product) {
            // Sum of all credit transactions minus all debit transactions
            $netFromTransactions = (float) SavingsTransaction::on('core')
                ->where('product_code', $product)
                ->where('status', 'completed')
                ->selectRaw("
                    SUM(CASE WHEN direction = 'credit' THEN amount ELSE -amount END) as net
                ")
                ->value('net');

            // Current sum of available_balances across all active vaults
            $totalVaultBalance = (float) SavingsVault::on('core')
                ->where('product_code', $product)
                ->where('status', 'active')
                ->sum('available_balance');

            $variance = abs($netFromTransactions - $totalVaultBalance);

            if ($variance > 0.01) { // Allow 1 kobo rounding tolerance
                $discrepancies[] = [
                    'product'             => $product,
                    'net_from_tx'         => $netFromTransactions,
                    'vault_balance'       => $totalVaultBalance,
                    'variance'            => $variance,
                ];

                Log::warning("SavingsReconciliation: Discrepancy in {$product} — variance ₦{$variance}", [
                    'net_from_tx'   => $netFromTransactions,
                    'vault_balance' => $totalVaultBalance,
                ]);
            }
        }

        if (empty($discrepancies)) {
            Log::info('ReconcileSavingsLedgerJob: All products balanced.');
        } else {
            Log::warning('ReconcileSavingsLedgerJob: Discrepancies found — review admin audit log.', [
                'discrepancies' => $discrepancies,
            ]);
        }
    }
}
