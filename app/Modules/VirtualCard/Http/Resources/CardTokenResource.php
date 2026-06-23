<?php

namespace App\Modules\VirtualCard\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Transform a one-time Evervault reveal token into an API response.
 *
 * The frontend uses this token to call the Evervault relay directly.
 * The backend NEVER receives the PAN, CVV, or expiry data.
 *
 * Token is valid for 5 minutes from issuance (Bridgecard constraint).
 */
class CardTokenResource extends JsonResource
{
    /**
     * @param  \Illuminate\Http\Request $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        // $this->resource is the string token from VirtualCardService::generateCardToken()
        $token = is_array($this->resource)
            ? ($this->resource['token'] ?? '')
            : $this->resource;

        return [
            'token'        => $token,
            'expires_at'   => now()->addMinutes(5)->toISOString(),
            'relay_url'    => config('services.bridgecard.evervault_relay_url',
                env('BRIDGECARD_EVERVAULT_RELAY_URL', 'https://strict-relay.evervault.com')),
        ];
    }
}
