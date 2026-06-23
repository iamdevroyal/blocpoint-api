<?php

namespace App\Modules\Transfer\Listeners;

use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Transfer\Events\TransferCompleted;
use Illuminate\Support\Facades\Log;

/**
 * Posts a balanced ledger entry when a NIP transfer completes.
 */
class PostLedgerOnTransferCompleted
{
    public function __construct(
        protected LedgerService $ledgerService
    ) {}

    /**
     * Handle the TransferCompleted event.
     *
     * @param  TransferCompleted $event
     * @return void
     */
    public function handle(TransferCompleted $event): void
    {
        try {
            $txn = $event->transaction;

            $this->ledgerService->postTransferEntry(
                $txn->id,           // UUID correlationId — reference string fails postgres uuid column
                $txn->wallet_id,
                (float) $txn->amount,
                (float) $txn->fee,
                $txn->id
            );
        } catch (\Exception $e) {
            Log::error('PostLedgerOnTransferCompleted failed', [
                'transaction_id' => $event->transaction->id,
                'error'          => $e->getMessage(),
            ]);
        }
    }
}
