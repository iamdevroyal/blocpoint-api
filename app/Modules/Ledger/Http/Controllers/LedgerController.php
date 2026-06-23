<?php

namespace App\Modules\Ledger\Http\Controllers;

use App\Modules\Ledger\Services\LedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Admin-facing controller for viewing ledger entries and lines.
 * Read-only — the ledger is immutable; reversals are posted as new entries.
 */
class LedgerController extends Controller
{
    public function __construct(
        private readonly LedgerService $ledgerService
    ) {}

    /**
     * Retrieve all ledger entries for a given correlation ID.
     *
     * @param  string $correlationId
     * @return JsonResponse
     */
    public function byCorrelation(string $correlationId): JsonResponse
    {
        $entries = $this->ledgerService->forCorrelation($correlationId);

        return response()->json(['data' => $entries->load('lines')]);
    }

    /**
     * Retrieve all ledger lines for a given wallet ID.
     *
     * @param  string $walletId
     * @return JsonResponse
     */
    public function byWallet(string $walletId): JsonResponse
    {
        $lines = $this->ledgerService->forWallet($walletId);

        return response()->json(['data' => $lines]);
    }

    /**
     * Retrieve a single ledger entry with its lines.
     *
     * @param  string $entryId
     * @return JsonResponse
     */
    public function show(string $entryId): JsonResponse
    {
        $entry = $this->ledgerService->forCorrelation($entryId)->first()
            ?? app(\App\Modules\Ledger\Repositories\LedgerRepositoryInterface::class)->findById($entryId);

        if (! $entry) {
            return response()->json(['error' => 'Ledger entry not found.'], 404);
        }

        return response()->json(['data' => $entry->load('lines')]);
    }
}
