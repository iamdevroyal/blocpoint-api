<?php

namespace App\Modules\Wallet\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WalletResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'currency'          => $this->currency,
            'wallet_tag'        => $this->wallet_tag,
            // Round to 2dp — DB stores decimal(19,4) for internal precision,
            // but display currency (NGN) only has 2 meaningful decimal places.
            'available_balance' => round((float) $this->available_balance, 2),
            'pending_balance'   => round((float) $this->pending_balance, 2),
            'status'            => $this->status,
        ];
    }
}
