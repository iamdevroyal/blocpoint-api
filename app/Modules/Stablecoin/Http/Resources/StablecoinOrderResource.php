<?php

namespace App\Modules\Stablecoin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API resource representation for a StablecoinOrder.
 */
class StablecoinOrderResource extends JsonResource
{
    /**
     * @param  Request $request
     * @return array
     */
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'order_type'      => $this->order_type,
            'crypto_currency' => $this->crypto_currency,
            'crypto_amount'   => (float) $this->crypto_amount,
            'fiat_amount'     => (float) $this->fiat_amount,
            'exchange_rate'   => (float) $this->exchange_rate,
            'wallet_address'  => $this->wallet_address,
            'status'          => $this->status,
            'reference'       => $this->whenLoaded('transaction', fn () => $this->transaction->reference),
            'completed_at'    => $this->completed_at?->toIso8601String(),
            'created_at'      => $this->created_at?->toIso8601String(),
        ];
    }
}
