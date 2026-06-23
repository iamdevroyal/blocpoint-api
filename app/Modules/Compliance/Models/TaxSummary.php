<?php

namespace App\Modules\Compliance\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * TaxSummary — Aggregated tax summary for a period (monthly/quarterly/annual).
 *
 * Created or updated by TaxReportService whenever a TaxRecord is added.
 * Serves as a snapshot of the agent's total tax liability for a given period.
 *
 * @property string $period_type   monthly|quarterly|annual
 * @property string $payment_status pending|paid|overdue
 * @property float  $total_income
 * @property float  $total_tax
 * @property array  $income_by_type  {'commission': 10000}
 * @property array  $tax_by_type     {'commission': 500}
 */
class TaxSummary extends Model
{
    use HasFactory, HasUuids;

    /** @var string All tax data lives in the core financial database. */
    protected $connection = 'core';

    /** @var array Mass-assignable attributes. */
    protected $fillable = [
        'agent_id',
        'period_type',
        'period_month',
        'period_quarter',
        'period_year',
        'total_income',
        'total_tax',
        'income_by_type',
        'tax_by_type',
        'payment_status',
    ];

    /** @var array Attribute casts. */
    protected $casts = [
        'total_income'   => 'decimal:4',
        'total_tax'      => 'decimal:4',
        'income_by_type' => 'array',
        'tax_by_type'    => 'array',
        'period_month'   => 'integer',
        'period_quarter' => 'integer',
        'period_year'    => 'integer',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * The agent this summary belongs to.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * FIRS submissions associated with this summary.
     *
     * @return HasMany
     */
    public function firsSubmissions(): HasMany
    {
        return $this->hasMany(FIRSSubmission::class, 'tax_summary_id');
    }

    // ─── Query Scopes ─────────────────────────────────────────────────────────

    /**
     * Filter summaries for a given agent.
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
     * Filter by payment status.
     *
     * @param  Builder  $query
     * @param  string   $status  pending|paid|overdue
     * @return Builder
     */
    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        return $query->where('payment_status', $status);
    }

    // ─── Status Helpers ───────────────────────────────────────────────────────

    /**
     * Determine if this summary's tax has been paid.
     *
     * @return bool
     */
    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    /**
     * Determine if this summary has a pending payment.
     *
     * @return bool
     */
    public function isPending(): bool
    {
        return $this->payment_status === 'pending';
    }

    /**
     * Determine if this summary has an overdue payment.
     *
     * @return bool
     */
    public function isOverdue(): bool
    {
        return $this->payment_status === 'overdue';
    }
}
