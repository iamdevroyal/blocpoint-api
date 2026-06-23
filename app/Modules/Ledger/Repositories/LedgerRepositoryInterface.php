<?php

namespace App\Modules\Ledger\Repositories;

use App\Modules\Ledger\Models\LedgerEntry;
use Illuminate\Support\Collection;

/**
 * Contract for the double-entry ledger data access layer.
 * Implementations must guarantee that only balanced entries are persisted
 * (total debits = total credits), throwing LedgerImbalanceException otherwise.
 */
interface LedgerRepositoryInterface
{
    /**
     * Create a balanced ledger entry with the given lines.
     *
     * @param  string  $correlationId  Tied to the originating transaction's correlation_id
     * @param  string  $description    Human-readable description of the financial event
     * @param  string  $entryType      e.g. 'transfer', 'internal_transfer', 'fee', 'refund'
     * @param  array   $lines          Each: ['account_code', 'wallet_id' (nullable), 'dr_cr', 'amount', 'description' (optional)]
     * @param  string|null $txnId      Foreign key to transactions.id if applicable
     * @return LedgerEntry
     *
     * @throws \App\Modules\Ledger\Exceptions\LedgerImbalanceException
     */
    public function postEntry(
        string $correlationId,
        string $description,
        string $entryType,
        array  $lines,
        ?string $txnId = null
    ): LedgerEntry;

    /**
     * Retrieve all ledger entries for a given correlation ID.
     *
     * @param  string $correlationId
     * @return Collection<LedgerEntry>
     */
    public function forCorrelation(string $correlationId): Collection;

    /**
     * Retrieve all ledger lines for a given wallet ID.
     *
     * @param  string $walletId
     * @return Collection
     */
    public function forWallet(string $walletId): Collection;

    /**
     * Find a single ledger entry by ID.
     *
     * @param  string $entryId
     * @return LedgerEntry|null
     */
    public function findById(string $entryId): ?LedgerEntry;
}
