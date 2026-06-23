<?php

namespace App\Modules\VirtualCard\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Transform a VirtualCard model into a safe API response.
 *
 * PCI DSS NOTICE: PAN, CVV, and expiry are NEVER included in this resource.
 * Sensitive card details are exposed only via the /token endpoint + Evervault relay.
 *
 * Balance fields are provided in both cents (authoritative) and dollars (display).
 * The `is_frozen` field is derived from the card's `status` field for frontend convenience.
 */
class VirtualCardResource extends JsonResource
{
    /**
     * @param  \Illuminate\Http\Request $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            // Identifiers
            'id'                        => $this->id,
            'cardholder_id'             => $this->cardholder_id,
            'agent_id'                  => $this->agent_id,
            'provider'                  => $this->provider,
            'provider_card_id'          => $this->provider_card_id,

            // Card metadata (safe to expose — does NOT include PAN/CVV/expiry)
            'last_4'                    => $this->last_4,
            'card_brand'                => $this->card_brand,   // e.g. "Mastercard"
            'card_type'                 => $this->card_type,    // "virtual"
            'card_currency'             => $this->card_currency, // "USD"
            'card_limit_cents'          => $this->card_limit,
            'card_limit_display'        => $this->display_limit, // "$5,000"

            // Balance (cached — use /cards/{card} with sync for live value)
            'available_balance_cents'   => $this->available_balance,
            'available_balance_dollars' => round($this->available_balance / 100, 2),
            'balance_cents'             => $this->balance,
            'balance_dollars'           => round($this->balance / 100, 2),

            // Status flags — frontend uses these to conditionally show overlays
            'is_active'                 => $this->is_active,
            'is_frozen'                 => $this->status === \App\Modules\VirtualCard\Models\VirtualCard::STATUS_FROZEN,
            'is_deleted'                => $this->is_deleted,
            'blocked_due_to_fraud'      => $this->blocked_due_to_fraud,
            'status'                    => $this->status, // pending|active|frozen|deleted

            // Timestamps
            'created_at'                => $this->created_at->toISOString(),
            'updated_at'                => $this->updated_at->toISOString(),
        ];
    }
}
