<?php

namespace App\Modules\Transaction\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'reference'          => $this->reference,
            'external_reference' => $this->external_reference,
            'type'               => $this->type,
            'direction'          => $this->direction,          // 'debit' | 'credit'
            'amount'             => (float) $this->amount,
            'fee'                => (float) $this->fee,
            'total_amount'       => (float) $this->total_amount,
            'currency'           => $this->currency,
            'status'             => $this->status,
            'recipient_label'    => $this->recipient_label,
            'metadata'           => $this->metadata,
            'created_at'         => $this->created_at,
            'formatted_date'     => $this->created_at?->format('d M Y, g:i A'),
        ];
    }
}
