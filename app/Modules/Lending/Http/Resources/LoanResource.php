<?php

namespace App\Modules\Lending\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'agent_id'            => $this->agent_id,
            'amount'              => (float) $this->amount,
            'interest_rate'       => (float) $this->interest_rate,
            'total_repayable'     => (float) $this->total_repayable,
            'tenure_days'         => (int) $this->tenure_days,
            'due_date'            => $this->due_date?->toIso8601String(),
            'status'              => $this->status,
            'disbursement_method' => $this->disbursement_method,
            'repayments'          => LoanRepaymentResource::collection($this->whenLoaded('repayments')),
            'created_at'          => $this->created_at?->toIso8601String(),
            'updated_at'          => $this->updated_at?->toIso8601String(),
        ];
    }
}
