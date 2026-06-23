<?php

namespace App\Modules\Compliance\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * TaxSummaryResource — Shapes an aggregated TaxSummary for API responses.
 */
class TaxSummaryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'period_type'    => $this->period_type,
            'period_month'   => $this->period_month,
            'period_quarter' => $this->period_quarter,
            'period_year'    => $this->period_year,
            'total_income'   => (float) $this->total_income,
            'total_tax'      => (float) $this->total_tax,
            'income_by_type' => $this->income_by_type ?? [],
            'tax_by_type'    => $this->tax_by_type ?? [],
            'payment_status' => $this->payment_status,
            'is_paid'        => $this->isPaid(),
            'submissions'    => FIRSSubmissionResource::collection($this->whenLoaded('firsSubmissions')),
        ];
    }
}
