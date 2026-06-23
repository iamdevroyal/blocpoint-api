<?php

namespace App\Modules\Agent\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AgentResource extends JsonResource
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
            'phone' => $this->phone,
            'status' => $this->status,
            'tier' => new TierResource($this->whenLoaded('tier')),
            'profile' => new AgentProfileResource($this->whenLoaded('profile')),
            'created_at' => $this->created_at,
        ];
    }
}
