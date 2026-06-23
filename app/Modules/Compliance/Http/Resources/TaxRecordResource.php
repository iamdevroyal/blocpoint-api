<?php

namespace App\Modules\Compliance\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * TaxRecordResource — Shapes a single TaxRecord for API responses.
 */
class TaxRecordResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'income_type'   => $this->income_type,
            'income_amount' => (float) $this->income_amount,
            'tax_rate'      => (float) $this->tax_rate,
            'tax_amount'    => (float) $this->tax_amount,
            'period'        => [
                'month' => $this->period_month,
                'year'  => $this->period_year,
            ],
            'recorded_at'   => $this->created_at?->toIso8601String(),
        ];
    }
}
