<?php

namespace App\Modules\Savings\Jobs;

use App\Modules\Savings\Services\BlocRoundService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Process Round-Up Savings Job
 *
 * Dispatched by listeners (non-scheduled) to keep source transaction flows fast.
 * Executes the round-up asynchronously in the background queue.
 */
class ProcessRoundUpSavingsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var int Maximum attempts before failing */
    public int $tries = 3;

    /**
     * @param  string $agentId     The agent triggering the round-up
     * @param  float  $txAmount    The original transaction amount
     * @param  string $triggerType e.g. 'transfer_out', 'bill_payment'
     * @param  string $sourceRef   The source transaction reference
     */
    public function __construct(
        private readonly string $agentId,
        private readonly float $txAmount,
        private readonly string $triggerType,
        private readonly string $sourceRef,
    ) {}

    /**
     * Execute the job.
     *
     * @param  BlocRoundService $service
     * @return void
     */
    public function handle(BlocRoundService $service): void
    {
        try {
            $service->executeRoundUp(
                $this->agentId,
                $this->txAmount,
                $this->triggerType,
                $this->sourceRef,
            );
        } catch (\Throwable $e) {
            Log::error(
                "ProcessRoundUpSavingsJob: Failed for agent {$this->agentId}: {$e->getMessage()}"
            );
            throw $e;
        }
    }
}
