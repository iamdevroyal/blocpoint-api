<?php

namespace App\Modules\Compliance\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Compliance\Http\Resources\TaxRecordResource;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * AdminTaxRecordController — Read-only admin access to TaxRecord data.
 *
 * Allows Compliance/Finance teams to inspect taxable income events by
 * agent, period, and income type.
 */
class AdminTaxRecordController extends Controller
{
    public function __construct(
        protected TaxRepositoryInterface $taxRepository
    ) {
    }

    /**
     * List tax records with filters for agent, period, income type, and status.
     *
     * @param  Request  $request
     * @return AnonymousResourceCollection
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('compliance.view');

        $filters = [
            'agent_id'    => $request->query('agent_id'),
            'income_type' => $request->query('income_type'),
            'year'        => $request->query('year'),
            'month'       => $request->query('month'),
            'status'      => $request->query('status'), // active|expired based on retain_until
        ];

        $perPage = (int) $request->query('per_page', 50);

        $records = $this->taxRepository->paginateRecords($filters, $perPage);

        return TaxRecordResource::collection($records);
    }

    /**
     * Show a single tax record.
     *
     * @param  string  $id
     * @return JsonResponse
     */
    public function show(string $id): JsonResponse
    {
        $this->authorize('compliance.view');

        $record = $this->taxRepository->findRecordById($id);

        if ($record === null) {
            return response()->json(['message' => 'Tax record not found.'], 404);
        }

        return response()->json([
            'data' => new TaxRecordResource($record),
        ]);
    }
}


