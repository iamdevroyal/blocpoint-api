<?php

namespace App\Modules\Savings\Jobs;

use App\Modules\Savings\Services\BlocLockService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Process Maturity Job
 *
 * Scheduled daily at 00:10 (after interest accrual).
 * Finds all active BlocLock plans that have passed their matures_at date
 * and pays out principal + expected_interest into the agent's BlocFlex vault.
 */
class ProcessMaturityJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var int Maximum attempts before failing */
    public int $tries = 3;

    /**
     * Execute the job.
     *
     * @param  BlocLockService $service
     * @return void
     */
    public function handle(BlocLockService $service): void
    {
        try {
            $service->processMaturities();
            Log::info('ProcessMaturityJob: Maturity processing completed.');
        } catch (\Throwable $e) {
            Log::error("ProcessMaturityJob: {$e->getMessage()}");
            throw $e;
        }
    }
}
