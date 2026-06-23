<?php

namespace App\Modules\Transfer\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BeneficiaryResource extends JsonResource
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
            'created_at' => $this->created_at,
        ];
    }
}
