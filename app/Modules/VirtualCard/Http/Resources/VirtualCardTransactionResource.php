<?php

namespace App\Modules\VirtualCard\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Transform a VirtualCardTransaction model into an API response.
 *
 * Dollar amounts are always derived from `amount` (cents) at display time.
 * The `type` field maps to: debit, credit, reversal, maintenance_fee, unload, fund.
 * The `status` field maps to: pending, successful, failed, declined.
 */
class VirtualCardTransactionResource extends JsonResource
{
    /**
     * @param  \Illuminate\Http\Request $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id'                        => $this->id,
            'card_id'                   => $this->virtual_card_id,
            'agent_id'                  => $this->agent_id,

            // References
            'provider_reference'        => $this->provider_transaction_reference,
            'client_reference'          => $this->client_transaction_reference,

            // Transaction details
            'type'                      => $this->transaction_type, // debit|fund|unload|reversal|maintenance_fee
            'amount_cents'              => $this->amount,
            'amount_dollars'            => number_format($this->amount / 100, 2),
            'currency'                  => $this->currency,
            'status'                    => $this->status, // pending|successful|failed|declined
            'description'               => $this->description,
            'decline_reason'            => $this->decline_reason,

            // Merchant enrichment (from Bridgecard enriched_data)
            'merchant_name'             => $this->merchant_name,
            'merchant_logo'             => $this->merchant_logo,
            'merchant_category'         => $this->merchant_category,

            // Timestamps
            'transaction_date'          => $this->transaction_date?->toISOString(),
            'created_at'                => $this->created_at->toISOString(),
        ];
    }
}
