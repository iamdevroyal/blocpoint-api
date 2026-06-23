<?php

namespace App\Modules\Savings\Listeners;

use App\Modules\Savings\Jobs\ProcessRoundUpSavingsJob;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Wallet\Events\WalletCredited;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Trigger BlocRound On Inflow
 *
 * Listens to: App\Modules\Wallet\Events\WalletCredited
 * Checks if the agent has BlocRound enabled with inflow trigger.
 * Dispatches ProcessRoundUpSavingsJob (non-blocking background job).
 */
class TriggerBlocRoundOnInflow implements ShouldQueue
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
     * @param  WalletCredited $event
     * @return void
     */
    public function handle(WalletCredited $event): void
    {
        $wallet  = $event->wallet;
        $agentId = $wallet->owner_id ?? $wallet->agent_id ?? null;
        $amount  = $event->amount ?? $wallet->amount ?? 0.0;
        $ref     = $event->reference ?? $wallet->id;

        if (!$agentId || $amount <= 0) {
            return;
        }

        $rule = $this->repository->findOrCreateRoundRule($agentId);

        if (!$rule->is_enabled || !$rule->inflow_enabled) {
            return;
        }

        Log::info('TriggerBlocRoundOnInflow: dispatching job', [
            'agent_id' => $agentId,
            'amount'   => $amount,
            'reference' => $ref,
        ]);

        ProcessRoundUpSavingsJob::dispatch($agentId, (float) $amount, 'inflow', (string) $ref);
    }
}
