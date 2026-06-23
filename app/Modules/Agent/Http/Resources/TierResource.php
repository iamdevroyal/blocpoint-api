<?php

namespace App\Modules\Agent\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TierResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'level' => $this->level,
            'limits' => [
                'daily' => $this->daily_limit,
                'single_txn' => $this->single_txn_limit,
                'cash_out' => $this->cash_out_limit,
            ],
        ];
    }
}
