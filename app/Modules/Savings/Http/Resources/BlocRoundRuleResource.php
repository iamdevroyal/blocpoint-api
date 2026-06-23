<?php

namespace App\Modules\Savings\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * BlocRoundRuleResource — round-up rule config including per-trigger states.
 */
class BlocRoundRuleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                         => $this->id,
            'rule_ref'                   => $this->rule_ref,
            'is_enabled'                 => $this->is_enabled,
            'rounding_mode'              => $this->rounding_mode,
            'rounding_value'             => $this->rounding_value,
            'destination_product_code'   => $this->destination_product_code,
            'daily_cap'                  => $this->daily_cap,
            'monthly_cap'                => $this->monthly_cap,
            'triggers' => [
                'transfer_out'  => $this->transfer_out_enabled,
                'bill_payment'  => $this->bill_payment_enabled,
                'card_spend'    => $this->card_spend_enabled,
                'inflow'        => $this->inflow_enabled,
            ],
        ];
    }
}
