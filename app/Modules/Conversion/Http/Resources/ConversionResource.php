<?php

namespace App\Modules\Conversion\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Transforms a ConversionTransaction for API responses.
 */
class ConversionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'reference'       => $this->reference,
            'idempotency_key' => $this->idempotency_key,
            'from_currency'   => $this->from_currency,
            'to_currency'     => $this->to_currency,
            'from_amount'     => (float) $this->from_amount,
            'to_amount'       => (float) $this->to_amount,
            'exchange_rate'   => (float) $this->exchange_rate,
            'fee_amount'      => (float) $this->fee_amount,
            'fee_currency'    => $this->fee_currency,
            'status'          => $this->status,
            'created_at'      => $this->created_at?->toISOString(),
        ];
    }
}
