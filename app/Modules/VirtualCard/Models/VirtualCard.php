<?php

namespace App\Modules\VirtualCard\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Represents a virtual card issued to an agent.
 *
 * PCI DSS NOTICE: PAN, CVV, and expiry are NEVER stored here.
 * Use generateCardToken() + Evervault relay for sensitive card data retrieval.
 *
 * @property string $id
 * @property string $agent_id
 * @property string $cardholder_id
 * @property string $provider
 * @property string $provider_card_id
 * @property string $card_brand
 * @property string $card_type
 * @property string $card_currency
 * @property int    $card_limit         In cents (500000 = $5,000)
 * @property string $last_4
 * @property string $status             pending|active|frozen|deleted
 * @property int    $balance            Cached, in cents
 * @property int    $available_balance  Cached, in cents
 * @property bool   $is_active
 * @property bool   $is_deleted
 * @property bool   $blocked_due_to_fraud
 * @property bool   $pin_3ds_activated
 */
class VirtualCard extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'core';
    protected $table      = 'virtual_cards';

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE  = 'active';
    public const STATUS_FROZEN  = 'frozen';
    public const STATUS_DELETED = 'deleted';

    public const LIMIT_5K  = 500000;   // $5,000 limit (cents)
    public const LIMIT_10K = 1000000;  // $10,000 limit (cents)

    protected $fillable = [
        'agent_id',
        'cardholder_id',
        'provider',
        'provider_card_id',
        'card_brand',
        'card_type',
        'card_currency',
        'card_limit',
        'last_4',
        'status',
        'balance',
        'available_balance',
        'is_active',
        'is_deleted',
        'blocked_due_to_fraud',
        'pin_3ds_activated',
        'meta_data',
    ];

    protected $casts = [
        'card_limit'           => 'integer',
        'balance'              => 'integer',
        'available_balance'    => 'integer',
        'is_active'            => 'boolean',
        'is_deleted'           => 'boolean',
        'blocked_due_to_fraud' => 'boolean',
        'pin_3ds_activated'    => 'boolean',
        'meta_data'            => 'array',
    ];

    /**
     * The agent who owns this card.
     *
     * @return BelongsTo<Agent, VirtualCard>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * The cardholder profile associated with this card.
     *
     * @return BelongsTo<VirtualCardholder, VirtualCard>
     */
    public function cardholder(): BelongsTo
    {
        return $this->belongsTo(VirtualCardholder::class, 'cardholder_id');
    }

    /**
     * All card transactions (debit, fund, unload, reversal, etc).
     *
     * @return HasMany<VirtualCardTransaction>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(VirtualCardTransaction::class, 'virtual_card_id');
    }

    /**
     * Get the display limit as a dollar amount.
     *
     * @return string  e.g. "$5,000"
     */
    public function getDisplayLimitAttribute(): string
    {
        return '$' . number_format($this->card_limit / 100);
    }

    /**
     * Get balance in dollars (float).
     *
     * @return float
     */
    public function getBalanceInDollarsAttribute(): float
    {
        return round($this->balance / 100, 2);
    }

    /**
     * Get available balance in dollars (float).
     *
     * @return float
     */
    public function getAvailableBalanceInDollarsAttribute(): float
    {
        return round($this->available_balance / 100, 2);
    }

    /**
     * Check if the card is currently usable.
     *
     * @return bool
     */
    public function isUsable(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && $this->is_active
            && !$this->is_deleted
            && !$this->blocked_due_to_fraud;
    }
}
