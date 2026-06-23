<?php

namespace App\Modules\Compliance\Http\Controllers\Admin;

use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * AdminTaxEventController — Admin API for the tax_events ledger.
 *
 * Routes:
 *   GET  /admin/compliance/tax-events         — paginated list with filters
 *   GET  /admin/compliance/tax-events/totals  — aggregate totals by type for a period
 *   GET  /admin/compliance/tax-events/export  — CSV export of events for a period
 *   GET  /admin/compliance/tax-events/{id}    — single event detail
 */
class AdminTaxEventController extends Controller
{
    /**
     * @param  TaxRepositoryInterface  $repository
     */
    public function __construct(
        protected TaxRepositoryInterface $repository
    ) {}

    /**
     * List tax events with optional filters.
     *
     * Query params: agent_id, tax_type, status, date_from, date_to, per_page, page
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            'agent_id', 'tax_type', 'status', 'date_from', 'date_to',
        ]);

        $perPage = min((int) $request->input('per_page', 25), 100);
        $events  = $this->repository->paginateTaxEvents($filters, $perPage);

        return response()->json($events);
    }

    /**
     * Aggregate VAT / EMTL / Digital Gain totals for a date range.
     *
     * Query params: date_from (Y-m-d), date_to (Y-m-d)
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function totals(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to'   => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $totals = $this->repository->aggregateTaxEventTotals(
            $validated['date_from'],
            $validated['date_to']
        );

        return response()->json(['data' => $totals]);
    }

    /**
     * Export tax events as CSV for a given date range.
     *
     * Query params: date_from, date_to, tax_type?
     *
     * @param  Request  $request
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function export(Request $request)
    {
        $validated = $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to'   => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'tax_type'  => ['nullable', 'in:vat,emtl,digital_gain'],
        ]);

        $filters = array_filter([
            'date_from' => $validated['date_from'],
            'date_to'   => $validated['date_to'],
            'tax_type'  => $validated['tax_type'] ?? null,
        ]);

        $events = $this->repository->paginateTaxEvents($filters, 10_000)->items();

        $filename = sprintf(
            'tax-events-%s-to-%s.csv',
            $validated['date_from'],
            $validated['date_to']
        );

        return response()->streamDownload(function () use ($events) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['id', 'agent_id', 'tax_type', 'tax_base', 'tax_rate', 'tax_amount', 'status', 'created_at']);
            foreach ($events as $event) {
                fputcsv($handle, [
                    $event->id,
                    $event->agent_id,
                    $event->tax_type,
                    $event->tax_base,
                    $event->tax_rate,
                    $event->tax_amount,
                    $event->status,
                    $event->created_at,
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Show a single tax event by ID.
     *
     * @param  string  $id
     * @return JsonResponse
     */
    public function show(string $id): JsonResponse
    {
        $event = $this->repository->findTaxEvent($id);

        if ($event === null) {
            return response()->json(['message' => 'Tax event not found.'], 404);
        }

        return response()->json(['data' => $event->load('agent')]);
    }
}
