<?php

namespace App\Modules\Savings\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * SavingsVaultResource — wallet-like vault balance snapshot.
 */
class SavingsVaultResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                => $this->id,
            'vault_ref'         => $this->vault_ref,
            'product_code'      => $this->product_code,
            'currency'          => $this->currency,
            'available_balance' => $this->available_balance,
            'locked_balance'    => $this->locked_balance,
            'accrued_interest'  => $this->accrued_interest,
            'paid_interest'     => $this->paid_interest,
            'status'            => $this->status,
            'created_at'        => $this->created_at?->toISOString(),
        ];
    }
}
