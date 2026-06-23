<?php

namespace App\Modules\Ledger\Repositories;

use App\Modules\Ledger\Events\BalanceMismatchDetected;
use App\Modules\Ledger\Events\LedgerEntryPosted;
use App\Modules\Ledger\Exceptions\LedgerImbalanceException;
use App\Modules\Ledger\Models\LedgerEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Eloquent implementation of the ledger data access layer.
 * Persists balanced double-entry journal entries to the core database.
 */
class EloquentLedgerRepository implements LedgerRepositoryInterface
{
    /**
     * Create a balanced ledger entry within a DB transaction.
     *
     * Validates that debits === credits before writing to the database.
     * Fires LedgerEntryPosted on success, BalanceMismatchDetected on failure.
     *
     * @param  string       $correlationId
     * @param  string       $description
     * @param  string       $entryType
     * @param  array        $lines
     * @param  string|null  $txnId
     * @return LedgerEntry
     *
     * @throws LedgerImbalanceException
     */
    public function postEntry(
        string  $correlationId,
        string  $description,
        string  $entryType,
        array   $lines,
        ?string $txnId = null
    ): LedgerEntry {
        [$debits, $credits] = $this->sumLines($lines);

        if (round($debits, 4) !== round($credits, 4)) {
            event(new BalanceMismatchDetected($correlationId, $debits, $credits, $lines));

            throw new LedgerImbalanceException($debits, $credits, $correlationId);
        }

        return DB::connection('core')->transaction(function () use (
            $correlationId, $description, $entryType, $lines, $txnId, $debits
        ) {
            $entry = LedgerEntry::create([
                'correlation_id' => $correlationId,
                'txn_id'         => $txnId,
                'entry_type'     => $entryType,
                'description'    => $description,
                'status'         => 'posted',
            ]);

            foreach ($lines as $line) {
                $entry->lines()->create([
                    'account_code' => $line['account_code'],
                    'wallet_id'    => $line['wallet_id'] ?? null,
                    'dr_cr'        => $line['dr_cr'],
                    'amount'       => $line['amount'],
                    'description'  => $line['description'] ?? null,
                ]);
            }

            Log::info('LedgerRepository: entry posted', [
                'entry_id'       => $entry->id,
                'correlation_id' => $correlationId,
                'entry_type'     => $entryType,
                'total'          => $debits,
            ]);

            event(new LedgerEntryPosted($entry));

            return $entry;
        });
    }

    /**
     * Retrieve all ledger entries for a given correlation ID.
     *
     * @param  string $correlationId
     * @return Collection<LedgerEntry>
     */
    public function forCorrelation(string $correlationId): Collection
    {
        return LedgerEntry::on('core')
            ->with('lines')
            ->where('correlation_id', $correlationId)
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Retrieve all ledger lines for a given wallet ID.
     *
     * @param  string $walletId
     * @return Collection
     */
    public function forWallet(string $walletId): Collection
    {
        return \App\Modules\Ledger\Models\LedgerLine::on('core')
            ->with('entry')
            ->where('wallet_id', $walletId)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Find a single ledger entry by ID.
     *
     * @param  string $entryId
     * @return LedgerEntry|null
     */
    public function findById(string $entryId): ?LedgerEntry
    {
        return LedgerEntry::on('core')->with('lines')->find($entryId);
    }

    /**
     * Sum debit and credit amounts from the lines array.
     *
     * @param  array $lines
     * @return array{0: float, 1: float} [$totalDebits, $totalCredits]
     */
    private function sumLines(array $lines): array
    {
        $debits  = 0.0;
        $credits = 0.0;

        foreach ($lines as $line) {
            if ($line['dr_cr'] === 'debit') {
                $debits += (float) $line['amount'];
            } else {
                $credits += (float) $line['amount'];
            }
        }

        return [$debits, $credits];
    }
}
