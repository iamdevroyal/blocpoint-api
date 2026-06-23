<?php

namespace App\Modules\Compliance\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * FIRSSubmissionResource — Shapes a FIRS remittance submission for API responses.
 * Response payloads are intentionally excluded for security.
 */
class FIRSSubmissionResource extends JsonResource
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
            'tin'            => $this->tin,
            'period'         => [
                'month' => $this->period_month,
                'year'  => $this->period_year,
            ],
            'income_amount'  => (float) $this->income_amount,
            'tax_amount'     => (float) $this->tax_amount,
            'firs_reference' => $this->firs_reference,
            'status'         => $this->status,
            'submitted_at'   => $this->submitted_at?->toIso8601String(),
            'confirmed_at'   => $this->confirmed_at?->toIso8601String(),
        ];
    }
}
