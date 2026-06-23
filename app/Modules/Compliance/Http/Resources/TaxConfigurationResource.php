<?php

namespace App\Modules\Compliance\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * TaxConfigurationResource — Shapes the agent's tax settings for API responses.
 */
class TaxConfigurationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                   => $this->id,
            'has_tin'              => $this->hasTin(),
            'tin'                  => $this->when($this->hasTin(), fn () => substr($this->tin, 0, 4) . '****'),
            'business_registration' => $this->business_registration,
            'filing_frequency'     => $this->filing_frequency,
            'auto_remittance'      => $this->auto_remittance,
            'notification_enabled' => $this->notification_enabled,
        ];
    }
}
