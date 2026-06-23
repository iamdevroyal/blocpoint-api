<?php

namespace App\Modules\Savings\Jobs;

use App\Modules\Savings\Services\InterestEngine;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Admin\Models\SystemConfig;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Accrue Daily Interest Job
 *
 * Scheduled daily at 00:05.
 * Processes BlocFlex and BlocGoal vaults for daily interest accrual.
 * Safe to re-run (idempotent via updateOrCreate on vault_id + accrual_date).
 */
class AccrueDailyInterestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var int Maximum attempts before failing */
    public int $tries = 3;

    /**
     * Execute the job.
     *
     * @param  InterestEngine             $engine
     * @param  SavingsRepositoryInterface $repository
     * @return void
     */
    public function handle(InterestEngine $engine, SavingsRepositoryInterface $repository): void
    {
        // ── Read rates: SystemConfig first (admin Pricing Engine), fall back to config/savings.php ──
        $dailyProducts = [
            'blocflex'  => (float) SystemConfig::get('rate.savings.blocflex',  config('savings.products.blocflex.annual_rate',  0.05)),
            'blocgoal'  => (float) SystemConfig::get('rate.savings.blocgoal',  config('savings.products.blocgoal.annual_rate',  0.12)),
            'blocround' => (float) SystemConfig::get('rate.savings.blocround', config('savings.products.blocround.annual_rate', 0.08)),
        ];

        foreach ($dailyProducts as $productCode => $rate) {
            $vaults = $repository->getActiveVaultsForAccrual($productCode);

            foreach ($vaults as $vault) {
                try {
                    $engine->accrueForVault($vault, $productCode, $rate, 'daily');
                } catch (\Throwable $e) {
                    Log::error("AccrueDailyInterestJob: Failed for vault {$vault->id}: {$e->getMessage()}");
                }
            }

            Log::info("AccrueDailyInterestJob: Processed {$vaults->count()} {$productCode} vaults.");
        }
    }
}
