<?php

namespace App\Modules\Compliance\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TaxRecord — Stores the tax calculation for a single taxable transaction.
 *
 * Every time a commission, gift card margin, or stablecoin profit is earned,
 * a TaxRecord is created via TaxTrackingService. These records form
 * the source-of-truth for period summaries.
 *
 * @property string $income_type  commission|gift_card_margin|stablecoin_profit
 * @property float  $tax_rate     e.g. 5.00 = 5%
 * @property float  $income_amount
 * @property float  $tax_amount
 * @property int    $period_month
 * @property int    $period_year
 */
class TaxRecord extends Model
{
    use HasFactory, HasUuids;

    /** @var string All tax data lives in the core financial database. */
    protected $connection = 'core';

    /** @var array Mass-assignable attributes. */
    protected $fillable = [
        'agent_id',
        'transaction_id',
        'income_type',
        'income_amount',
        'tax_rate',
        'tax_amount',
        'period_month',
        'period_year',
        'retain_until',
    ];

    /** @var array Attribute casts. */
    protected $casts = [
        'income_amount' => 'decimal:4',
        'tax_rate'      => 'decimal:2',
        'tax_amount'    => 'decimal:4',
        'period_month'  => 'integer',
        'period_year'   => 'integer',
        'retain_until'  => 'datetime',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * The agent this tax record belongs to.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    // ─── Query Scopes ─────────────────────────────────────────────────────────

    /**
     * Filter records for a given agent.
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
     * Filter records for a specific year and optional month.
     *
     * @param  Builder   $query
     * @param  int       $year
     * @param  int|null  $month  If null, returns all months in the year.
     * @return Builder
     */
    public function scopeForPeriod(Builder $query, int $year, ?int $month = null): Builder
    {
        $query->where('period_year', $year);

        if ($month !== null) {
            $query->where('period_month', $month);
        }

        return $query;
    }

    /**
     * Filter records by income type.
     *
     * @param  Builder  $query
     * @param  string   $type  commission|gift_card_margin|stablecoin_profit
     * @return Builder
     */
    public function scopeByIncomeType(Builder $query, string $type): Builder
    {
        return $query->where('income_type', $type);
    }
}
