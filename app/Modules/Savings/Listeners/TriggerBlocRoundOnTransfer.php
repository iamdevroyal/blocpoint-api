<?php

namespace App\Modules\Savings\Listeners;

use App\Modules\Savings\Jobs\ProcessRoundUpSavingsJob;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Transfer\Events\TransferCompleted;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Trigger BlocRound On Transfer
 *
 * Listens to: App\Modules\Transfer\Events\TransferCompleted
 * Checks if the agent has BlocRound enabled with transfer_out trigger.
 * Dispatches ProcessRoundUpSavingsJob (non-blocking background job).
 */
class TriggerBlocRoundOnTransfer implements ShouldQueue
{
    /**
     * @param  SavingsRepositoryInterface $repository
     */
    public function __construct(
        private readonly SavingsRepositoryInterface $repository,
    ) {}

    /**
     * Handle the event.
     *
     * @param  TransferCompleted $event
     * @return void
     */
    public function handle(TransferCompleted $event): void
    {
        $transfer = $event->transfer;
        $agentId  = $transfer->agent_id ?? ($transfer->user_id ?? null);

        if (!$agentId) {
            return;
        }

        $rule = $this->repository->findOrCreateRoundRule($agentId);

        if (!$rule->is_enabled || !$rule->transfer_out_enabled) {
            return;
        }

        ProcessRoundUpSavingsJob::dispatch(
            $agentId,
            (float) $transfer->amount,
            'transfer_out',
            $transfer->reference ?? $transfer->id,
        );
    }
}
