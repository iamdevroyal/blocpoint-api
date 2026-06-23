<?php

namespace App\Modules\Transfer\Http\Resources;

use App\Modules\Transaction\Http\Resources\TransactionResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bank' => [
                'code' => $this->bank_code,
                'name' => $this->bank_name,
            ],
            'account' => [
                'number' => $this->account_number,
                'name' => $this->account_name,
            ],
            'narration' => $this->narration,
            'session_id' => $this->session_id,
            'transaction' => new TransactionResource($this->whenLoaded('transaction')),
            'created_at' => $this->created_at,
        ];
    }
}
