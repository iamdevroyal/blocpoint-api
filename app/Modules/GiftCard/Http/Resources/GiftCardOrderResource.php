<?php

namespace App\Modules\GiftCard\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class GiftCardOrderResource extends JsonResource
{
    /**
     * Transform a GiftCardOrder model into JSON.
     */
    public function toArray($request): array
    {
        return [
            'id'             => $this->id,
            'transaction_id' => $this->transaction_id,
            'gift_card'      => $this->whenLoaded('giftCard', fn () => [
                'id'   => $this->giftCard->id,
                'name' => $this->giftCard->name,
            ]),
            'amount'         => $this->amount,
            'quantity'       => $this->quantity,
            'status'         => $this->status,
            'created_at'     => $this->created_at?->toISOString(),
        ];
    }
}
