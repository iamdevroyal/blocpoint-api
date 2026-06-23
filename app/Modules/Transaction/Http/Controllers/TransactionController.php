<?php

namespace App\Modules\Transaction\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Transaction\Http\Resources\TransactionResource;
use App\Modules\Transaction\Repositories\TransactionRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected TransactionRepositoryInterface $transactionRepository
    ) {
    }

    /**
     * Get paginated transaction history for the current agent.
     *
     * Supported query params:
     *   ?wallet_currency=NGN     — filter by currency column
     *   ?type=conversion         — filter by transaction type
     *   ?direction=debit         — filter by direction (debit|credit)
     *   ?date_from=YYYY-MM-DD    — filter from this date (inclusive)
     *   ?date_to=YYYY-MM-DD      — filter up to this date (inclusive)
     *   ?per_page=15             — results per page (max 50)
     */
    public function index(Request $request): JsonResponse
    {
        $transactions = $this->transactionRepository->getAgentHistory(
            agentId:   $request->user()->id,
            perPage:   min((int) $request->query('per_page', 15), 50),
            currency:  $request->query('wallet_currency'),
            type:      $request->query('type'),
            direction: $request->query('direction'),
            dateFrom:  $request->query('date_from'),
            dateTo:    $request->query('date_to'),
        );

        return $this->success(TransactionResource::collection($transactions));
    }

    /**
     * Get details of a single transaction.
     */
    public function show(string $id, Request $request): JsonResponse
    {
        $transaction = $this->transactionRepository->findOrFail($id);

        // Ensure agent owns the transaction
        if ($transaction->agent_id !== $request->user()->id) {
            return $this->error('Unauthorized', 403);
        }

        return $this->success(new TransactionResource($transaction));
    }

    /**
     * Export transaction history as a CSV file.
     * Accepts the same filters as index().
     */
    public function export(Request $request): StreamedResponse
    {
        $transactions = $this->transactionRepository->getAgentHistoryForExport(
            agentId:   $request->user()->id,
            currency:  $request->query('wallet_currency'),
            type:      $request->query('type'),
            direction: $request->query('direction'),
            dateFrom:  $request->query('date_from'),
            dateTo:    $request->query('date_to'),
        );

        $filename = 'blocpoint-statement-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($transactions) {
            $out = fopen('php://output', 'w');

            // CSV header row
            fputcsv($out, ['Date', 'Reference', 'Type', 'Direction', 'Currency', 'Amount', 'Fee', 'Total', 'Status', 'Recipient/Note']);

            foreach ($transactions as $tx) {
                fputcsv($out, [
                    $tx->created_at?->format('d M Y, g:i A'),
                    $tx->reference,
                    $tx->type,
                    $tx->direction,
                    $tx->currency,
                    number_format((float) $tx->amount, 2),
                    number_format((float) $tx->fee, 2),
                    number_format((float) $tx->total_amount, 2),
                    $tx->status,
                    $tx->recipient_label ?? ($tx->metadata['narration'] ?? ''),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }
}
