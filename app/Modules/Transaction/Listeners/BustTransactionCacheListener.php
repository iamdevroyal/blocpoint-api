<?php

namespace App\Modules\Transaction\Listeners;

use App\Modules\Notification\Services\NotificationService;
use App\Modules\Transaction\Events\TransactionCompleted;
use App\Modules\Transaction\Services\TransactionService;

/**
 * BustTransactionCacheListener
 *
 * Runs synchronously after TransactionCompleted fires.
 * Busts the page-1 transaction history cache for the agent so the next
 * GET /transactions call returns the freshly-completed transaction.
 *
 * Also busts the wallet cache (balance changed) and the notification
 * cache (a receipt notification was just sent).
 *
 * Not queued — cache busting must happen before the API returns.
 */
class BustTransactionCacheListener
{
    /**
     * @param  TransactionService   $transactionService
     * @param  NotificationService  $notificationService
     */
    public function __construct(
        protected TransactionService  $transactionService,
        protected NotificationService $notificationService
    ) {}

    /**
     * Handle the TransactionCompleted event.
     *
     * @param  TransactionCompleted $event
     * @return void
     */
    public function handle(TransactionCompleted $event): void
    {
        $agentId = $event->transaction->agent_id;

        // Bust transaction history cache
        $this->transactionService->bustTransactionCache($agentId);

        // Bust notification cache (transaction receipt notification was just queued)
        $this->notificationService->bustNotificationCache($agentId);

        // Wallet cache is already busted by WalletService::credit()/debit()
        // No additional work needed here for balances.
    }
}
