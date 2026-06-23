<?php

namespace App\Modules\Savings\Models;

use App\Modules\Agent\Models\Agent;
use App\Modules\Savings\Enums\RoundTriggerType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BlocRound configuration for a single agent.
 *
 * One row per agent. Each trigger type has its own boolean column so
 * users can toggle individual triggers independently.
 *
 * @property string  $id
 * @property string  $agent_id
 * @property string  $rule_ref
 * @property bool    $is_enabled
 * @property bool    $transfer_out_enabled    (default true)
 * @property bool    $bill_payment_enabled
 * @property bool    $card_spend_enabled
 * @property bool    $inflow_enabled
 * @property string  $rounding_mode
 * @property float   $rounding_value
 * @property string  $destination_product_code
 * @property float|null $daily_cap
 * @property float|null $monthly_cap
 */
class BlocRoundRule extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'bloc_round_rules';

    protected $fillable = [
        'agent_id',
        'rule_ref',
        'is_enabled',
        'transfer_out_enabled',
        'bill_payment_enabled',
        'card_spend_enabled',
        'inflow_enabled',
        'rounding_mode',
        'rounding_value',
        'destination_product_code',
        'daily_cap',
        'monthly_cap',
    ];

    protected $casts = [
        'is_enabled'             => 'boolean',
        'transfer_out_enabled'   => 'boolean',
        'bill_payment_enabled'   => 'boolean',
        'card_spend_enabled'     => 'boolean',
        'inflow_enabled'         => 'boolean',
        'rounding_value'         => 'float',
        'daily_cap'              => 'float',
        'monthly_cap'            => 'float',
    ];

    /**
     * The agent who owns this BlocRound rule.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * Determine if a specific trigger type is enabled for this rule.
     *
     * @param  RoundTriggerType $type
     * @return bool
     */
    public function isTriggeredBy(RoundTriggerType $type): bool
    {
        if (! $this->is_enabled) {
            return false;
        }

        return match ($type) {
            RoundTriggerType::TRANSFER_OUT  => $this->transfer_out_enabled,
            RoundTriggerType::BILL_PAYMENT  => $this->bill_payment_enabled,
            RoundTriggerType::CARD_SPEND    => $this->card_spend_enabled,
            RoundTriggerType::INFLOW        => $this->inflow_enabled,
        };
    }
}
