<?php

namespace App\Modules\VirtualCard\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Transform a VirtualCardholder model into an API response.
 *
 * The `is_verified` flag is the primary field the frontend reads to determine
 * whether to show the KYC form or allow card creation. It is derived from
 * `kyc_status === 'verified'`.
 */
class VirtualCardholderResource extends JsonResource
{
    /**
     * @param  \Illuminate\Http\Request $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id'                     => $this->id,
            'agent_id'               => $this->agent_id,
            'provider'               => $this->provider,
            'provider_cardholder_id' => $this->provider_cardholder_id,

            // KYC status — one of: pending, verified, failed, manual_review
            'kyc_status'             => $this->kyc_status,
            'id_type'                => $this->id_type,

            // Convenience flag — true only when kyc_status === 'verified'
            'is_verified'            => $this->isVerified(),
            'is_active'              => $this->is_active,

            // Error reason (only populated when kyc_status === 'failed')
            'kyc_error_description'  => $this->kyc_error_description,

            'created_at'             => $this->created_at->toISOString(),
            'updated_at'             => $this->updated_at->toISOString(),
        ];
    }
}
