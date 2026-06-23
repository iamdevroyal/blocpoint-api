<?php

namespace App\Modules\Compliance\Http\Controllers;

use App\Modules\Compliance\Services\TaxEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * TaxEvaluationController — Exposes the tax engine via REST API.
 *
 * These endpoints are used by the Transaction module (and potentially
 * other modules) to evaluate taxes before committing a transaction.
 *
 * POST /api/v1/compliance/tax/evaluate — evaluate tax for a pending transaction
 * POST /api/v1/compliance/tax/reserve  — reserve assessed tax events
 *
 * PRD §11: API Interfaces
 */
class TaxEvaluationController extends Controller
{
    /**
     * @param  TaxEngine  $taxEngine
     */
    public function __construct(
        protected TaxEngine $taxEngine
    ) {}

    /**
     * Evaluate all applicable taxes for a pending transaction.
     *
     * Accepts the transaction context and returns a full tax breakdown:
     *   - vat:       computed VAT amount (7.5% on service fee)
     *   - emtl:      EMTL levy (₦50 flat if principal >= ₦10,000)
     *   - total_tax: sum of all applicable taxes
     *   - breakdown: line-item details per tax type
     *
     * Example request:
     *   {
     *     "transaction_id": "txn-uuid",
     *     "product_type": "wallet_transfer",
     *     "principal": 3500,
     *     "fee": 20,
     *     "currency": "NGN"
     *   }
     *
     * Example response:
     *   {
     *     "data": {
     *       "vat": 1.50,
     *       "emtl": 0,
     *       "total_tax": 1.50,
     *       "total_debit": 3521.50,
     *       "breakdown": [...]
     *     }
     *   }
     *
     * @param  Request  $request
     * @return JsonResponse
     * @throws ValidationException
     */
    public function evaluate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'transaction_id' => ['nullable', 'string', 'max:50'],
            'product_type'   => ['required', 'string', 'max:50'],
            'principal'      => ['required', 'numeric', 'min:0'],
            'fee'            => ['required', 'numeric', 'min:0'],
            'currency'       => ['sometimes', 'string', 'size:3'],
        ]);

        $transactionId = $validated['transaction_id'] ?? 'eval-' . Str::uuid();
        $agentId       = $request->user()->id;

        $result = $this->taxEngine->evaluate(
            transactionId: $transactionId,
            agentId:       $agentId,
            productType:   $validated['product_type'],
            principal:     (float) $validated['principal'],
            fee:           (float) $validated['fee'],
            currency:      $validated['currency'] ?? 'NGN',
        );

        // Compute total agent debit = principal + fee + all taxes
        $result['total_debit'] = round(
            (float) $validated['principal'] + (float) $validated['fee'] + $result['total_tax'],
            2
        );

        return response()->json(['data' => $result], 200);
    }

    /**
     * Reserve previously assessed tax events.
     *
     * After the wallet debit is committed, the client should call this
     * endpoint with the tax event IDs returned from evaluate(). This
     * transitions each TaxEvent from 'assessed' → 'reserved' and
     * creates a TaxReservation row for each.
     *
     * @param  Request  $request
     * @return JsonResponse
     * @throws ValidationException
     */
    public function reserve(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_ids'   => ['required', 'array', 'min:1'],
            'event_ids.*' => ['required', 'string', 'uuid'],
        ]);

        $this->taxEngine->reserveTaxEvents($validated['event_ids']);

        return response()->json([
            'data'    => null,
            'message' => count($validated['event_ids']) . ' tax event(s) reserved successfully.',
        ], 200);
    }
}
