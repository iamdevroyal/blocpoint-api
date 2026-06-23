<?php

namespace App\Modules\Savings\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * SavingsTransactionResource — immutable savings ledger entry.
 */
class SavingsTransactionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'              => $this->id,
            'transaction_ref' => $this->transaction_ref,
            'vault_ref'       => $this->vault?->vault_ref,
            'product_code'    => $this->product_code,
            'type'            => $this->type,
            'direction'       => $this->direction,
            'amount'          => $this->amount,
            'balance_before'  => $this->balance_before,
            'balance_after'   => $this->balance_after,
            'narration'       => $this->narration,
            'source_type'     => $this->source_type,
            'status'          => $this->status,
            'created_at'      => $this->created_at?->toISOString(),
        ];
    }
}
