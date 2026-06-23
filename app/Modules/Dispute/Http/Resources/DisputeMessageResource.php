<?php

namespace App\Modules\Dispute\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Modules\Dispute\Models\DisputeMessage
 */
class DisputeMessageResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'sender_type' => $this->sender_type,
            'sender_id'   => $this->sender_id,
            'body'        => $this->body,
            'attachments' => $this->attachments,
            'created_at'  => $this->created_at?->toIso8601String(),
        ];
    }
}
