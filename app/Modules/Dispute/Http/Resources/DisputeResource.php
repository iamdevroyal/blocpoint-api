<?php

namespace App\Modules\Dispute\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Modules\Dispute\Models\Dispute
 */
class DisputeResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'transaction_id'   => $this->transaction_id,
            'agent_id'         => $this->agent_id,
            'dispute_type'     => $this->dispute_type,
            'description'      => $this->description,
            'status'           => $this->status,
            'assigned_to'      => $this->assigned_to,
            'resolution'       => $this->resolution,
            'resolution_notes' => $this->resolution_notes,
            'resolved_at'      => $this->resolved_at?->toIso8601String(),
            'created_at'       => $this->created_at?->toIso8601String(),
            'updated_at'       => $this->updated_at?->toIso8601String(),
            
            // Included conditionally if eager-loaded
            'messages'         => DisputeMessageResource::collection($this->whenLoaded('messages')),
        ];
    }
}
