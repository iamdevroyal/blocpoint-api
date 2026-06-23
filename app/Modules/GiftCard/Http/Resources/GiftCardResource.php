<?php

namespace App\Modules\GiftCard\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class GiftCardResource extends JsonResource
{
    /**
     * Transform a GiftCard model into JSON.
     */
    public function toArray($request): array
    {
        return [
            'id'              => $this->id,
            'name'            => $this->name,
            'category'        => $this->category,
            'fixed_amount'    => $this->fixed_amount,
            'rate_multiplier' => $this->rate_multiplier,
            'cost'            => $this->fixed_amount
                ? round((float) $this->fixed_amount * (float) $this->rate_multiplier, 2)
                : null,
            'is_active'       => $this->is_active,
            'available_count' => $this->available_count ?? null,
            'created_at'      => $this->created_at?->toISOString(),
        ];
    }
}
