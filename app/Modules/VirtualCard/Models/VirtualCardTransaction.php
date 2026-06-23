<?php

namespace App\Modules\VirtualCard\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Records every card event: debit spend, funding, unloading, reversal, and maintenance fee.
 *
 * @property string $id
 * @property string $virtual_card_id
 * @property string $agent_id
 * @property string $provider_transaction_reference
 * @property string $client_transaction_reference
 * @property string $type   fund|debit|unload|reversal|maintenance_fee
 * @property int    $amount In cents
 * @property string $currency
 * @property string $status pending|successful|failed|declined
 * @property string|null $description
 * @property string|null $merchant_name
 * @property string|null $merchant_logo
 * @property string|null $merchant_category
 * @property string|null $decline_reason
 * @property array|null  $enriched_data
 * @property \Carbon\Carbon|null $transaction_date
 */
class VirtualCardTransaction extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'core';
    protected $table      = 'virtual_card_transactions';

    public const TYPE_FUND             = 'fund';
    public const TYPE_DEBIT            = 'debit';
    public const TYPE_UNLOAD           = 'unload';
    public const TYPE_REVERSAL         = 'reversal';
    public const TYPE_MAINTENANCE_FEE  = 'maintenance_fee';

    public const STATUS_PENDING     = 'pending';
    public const STATUS_SUCCESSFUL  = 'successful';
    public const STATUS_FAILED      = 'failed';
    public const STATUS_DECLINED    = 'declined';

    protected $fillable = [
        'virtual_card_id',
        'agent_id',
        'provider_transaction_reference',
        'client_transaction_reference',
        'type',
        'amount',
        'currency',
        'status',
        'description',
        'merchant_name',
        'merchant_logo',
        'merchant_category',
        'decline_reason',
        'enriched_data',
        'transaction_date',
    ];

    protected $casts = [
        'amount'           => 'integer',
        'enriched_data'    => 'array',
        'transaction_date' => 'datetime',
    ];

    /**
     * The virtual card this transaction belongs to.
     *
     * @return BelongsTo<VirtualCard, VirtualCardTransaction>
     */
    public function card(): BelongsTo
    {
        return $this->belongsTo(VirtualCard::class, 'virtual_card_id');
    }

    /**
     * The agent who owns the card.
     *
     * @return BelongsTo<Agent, VirtualCardTransaction>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * Get the transaction amount in dollars.
     *
     * @return float
     */
    public function getAmountInDollarsAttribute(): float
    {
        return round($this->amount / 100, 2);
    }
}
