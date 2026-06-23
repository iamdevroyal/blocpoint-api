<?php

namespace App\Modules\Agent\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * AgentProfileResource — Shapes agent profile PII for API responses.
 *
 * BVN/NIN are only included (masked) when the authenticated agent is
 * requesting their own profile. Never exposed in full.
 */
class AgentProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isSelf = $request->user()?->id === $this->agent_id;

        return [
            'full_name'     => $this->full_name,
            'first_name'    => $this->first_name,
            'last_name'     => $this->last_name,
            'email'         => $this->email,
            'business_name' => $this->business_name,
            'location'      => [
                'state'   => $this->state,
                'lga'     => $this->lga,
                'address' => $this->address,
            ],
            // Masked PII — only shown to the owner, never in full
            'kyc' => [
                'bvn_verified' => !is_null($this->bvn),
                'nin_verified' => !is_null($this->nin),
                // Masked versions are included only when requesting own profile
                'bvn' => $this->when($isSelf, $this->masked_bvn),
                'nin' => $this->when($isSelf, $this->masked_nin),
            ],
        ];
    }
}
