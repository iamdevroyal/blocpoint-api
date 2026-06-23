<?php

namespace App\Modules\Payment\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API resource representation for a Payment.
 */
class PaymentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request $request
     * @return array
     */
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'intent_id'     => $this->intent_id,
            'card_scheme'   => $this->card_scheme,
            'last_four'     => $this->last_four,
            'auth_code'     => $this->auth_code,
            'rrn'           => $this->rrn,
            'status'        => $this->status,
            'amount'        => $this->whenLoaded('transaction', fn () => $this->transaction->amount),
            'reference'     => $this->whenLoaded('transaction', fn () => $this->transaction->reference),
            'created_at'    => $this->created_at?->toIso8601String(),
        ];
    }
}
