<?php

namespace App\Modules\Savings\Listeners;

use App\Modules\Savings\Jobs\ProcessRoundUpSavingsJob;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Trigger BlocRound On Bill Payment
 *
 * Listens to: App\Modules\Payment\Events\BillPaymentCompleted
 * Checks if the agent has BlocRound enabled with bill_payment trigger.
 * Dispatches ProcessRoundUpSavingsJob (non-blocking background job).
 *
 * NOTE: The Payment module's BillPaymentCompleted event may not yet be defined.
 * Listener registration is commented out in SavingsServiceProvider until confirmed.
 */
class TriggerBlocRoundOnBillPayment implements ShouldQueue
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
     * @param  object $event  Generic event — accepts BillPaymentCompleted when defined
     * @return void
     */
    public function handle(object $event): void
    {
        $agentId = $event->agentId ?? ($event->agent_id ?? null);
        $amount  = $event->amount  ?? 0.0;
        $ref     = $event->reference ?? $event->id ?? 'unknown';

        if (!$agentId || $amount <= 0) {
            return;
        }

        $rule = $this->repository->findOrCreateRoundRule($agentId);

        if (!$rule->is_enabled || !$rule->bill_payment_enabled) {
            return;
        }

        ProcessRoundUpSavingsJob::dispatch($agentId, (float) $amount, 'bill_payment', $ref);
    }
}
