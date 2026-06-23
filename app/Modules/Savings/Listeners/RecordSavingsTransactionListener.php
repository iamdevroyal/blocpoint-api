<?php

namespace App\Modules\Savings\Listeners;

use App\Modules\Savings\Services\SavingsReconciliationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * RecordSavingsTransactionListener
 *
 * Listens to all savings domain events that carry a SavingsTransaction:
 *   - SavingsFunded   (BlocFlex fund / BlocGoal fund / interest credit)
 *   - SavingsWithdrawn
 *   - LockCreated     (BlocLock plan creation debit)
 *   - LockMatured     (maturity payout)
 *   - RoundUpCaptured (BlocRound spare-change)
 *
 * Queued so that reconciliation never blocks the request/job that fired the event.
 * Uses the 'savings' queue for isolation from critical payment queues.
 */
class RecordSavingsTransactionListener implements ShouldQueue
{
    use InteractsWithQueue;

    public string $queue     = 'default';  // use 'savings' in production with --queue=savings,default
    public int    $tries     = 3;
    public int    $backoff   = 30; // seconds between retries

    /**
     * @param  SavingsReconciliationService $reconciler
     */
    public function __construct(
        private readonly SavingsReconciliationService $reconciler,
    ) {}

    /**
     * Handle any savings event that exposes a SavingsTransaction.
     *
     * Supported events must carry:
     *  - $event->transaction  (SavingsTransaction model)
     *  - $event->vault        (SavingsVault model — provides agent context)
     *
     * The wallet ID is carried in transaction->source_ref when source_type === 'wallet'.
     *
     * @param  object $event
     * @return void
     */
    public function handle(object $event): void
    {
        $transaction = $event->transaction ?? null;

        Log::info('RecordSavingsTransactionListener: processing event', [
            'event' => get_class($event),
        ]);

        if (!$transaction) {
            Log::warning('RecordSavingsTransactionListener: event has no transaction', [
                'event' => get_class($event),
            ]);
            return;
        }

        $walletId = ($transaction->source_type === 'wallet')
            ? $transaction->source_ref
            : null;

        try {
            $this->reconciler->reconcile($transaction, $walletId);
        } catch (\Throwable $e) {
            Log::error('RecordSavingsTransactionListener: reconciliation failed', [
                'savings_ref' => $transaction->transaction_ref,
                'error'       => $e->getMessage(),
            ]);

            // Re-queue for retry (respects $this->tries)
            $this->release($this->backoff);
        }
    }

    /**
     * Handle a listener failure after all retries are exhausted.
     *
     * @param  object     $event
     * @param  \Throwable $exception
     * @return void
     */
    public function failed(object $event, \Throwable $exception): void
    {
        Log::critical('RecordSavingsTransactionListener: permanently failed', [
            'event' => get_class($event),
            'error' => $exception->getMessage(),
        ]);
    }
}
