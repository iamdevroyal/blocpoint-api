<?php

namespace App\Modules\Compliance\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * TaxEvent — Represents a single assessed tax obligation per transaction.
 *
 * Created by TaxEngine when a transaction is evaluated. Each row tracks
 * one tax type (vat | emtl | digital_gain) for one transaction. Multiple
 * TaxEvent rows may exist for a single transaction (e.g. VAT + EMTL).
 *
 * @property string $tax_type    vat | emtl | digital_gain
 * @property float  $tax_base    The fee amount that was taxed
 * @property float  $tax_rate    Decimal rate, e.g. 0.075 for 7.5% VAT
 * @property float  $tax_amount  Computed: tax_base × tax_rate
 * @property string $status      assessed | reserved | remitted | reported_only | voided
 */
class TaxEvent extends Model
{
    use HasFactory, HasUuids;

    /** @var string All tax data lives in the core financial database. */
    protected $connection = 'core';

    /** @var string Tax types as constants for type safety. */
    public const TYPE_VAT          = 'vat';
    public const TYPE_EMTL         = 'emtl';
    public const TYPE_DIGITAL_GAIN = 'digital_gain';

    /** @var string Lifecycle status constants. */
    public const STATUS_ASSESSED     = 'assessed';
    public const STATUS_RESERVED     = 'reserved';
    public const STATUS_REMITTED     = 'remitted';
    public const STATUS_REPORTED     = 'reported_only';
    public const STATUS_VOIDED       = 'voided';

    /** @var array Mass-assignable attributes. */
    protected $fillable = [
        'transaction_id',
        'agent_id',
        'tax_type',
        'tax_base',
        'tax_rate',
        'tax_amount',
        'status',
    ];

    /** @var array Attribute casts. */
    protected $casts = [
        'tax_base'   => 'decimal:4',
        'tax_rate'   => 'decimal:6',
        'tax_amount' => 'decimal:4',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * The agent this tax event belongs to.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * The reservation associated with this event (if reserved).
     *
     * @return HasOne
     */
    public function reservation(): HasOne
    {
        return $this->hasOne(TaxReservation::class, 'tax_event_id');
    }

    // ─── Query Scopes ─────────────────────────────────────────────────────────

    /**
     * Filter events for a given agent.
     *
     * @param  Builder  $query
     * @param  string   $agentId
     * @return Builder
     */
    public function scopeForAgent(Builder $query, string $agentId): Builder
    {
        return $query->where('agent_id', $agentId);
    }

    /**
     * Filter events by tax type.
     *
     * @param  Builder  $query
     * @param  string   $type  vat | emtl | digital_gain
     * @return Builder
     */
    public function scopeByType(Builder $query, string $type): Builder
    {
        return $query->where('tax_type', $type);
    }

    /**
     * Filter events by status.
     *
     * @param  Builder  $query
     * @param  string   $status
     * @return Builder
     */
    public function scopeByStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    /**
     * Filter events within a date range.
     *
     * @param  Builder  $query
     * @param  string   $from  Y-m-d
     * @param  string   $to    Y-m-d
     * @return Builder
     */
    public function scopeInPeriod(Builder $query, string $from, string $to): Builder
    {
        return $query->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59']);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Return tax amount in Naira (2 decimal places for display).
     *
     * @return float
     */
    public function getTaxAmountNairaAttribute(): float
    {
        return round((float) $this->tax_amount, 2);
    }
}
