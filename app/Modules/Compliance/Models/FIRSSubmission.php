<?php

namespace App\Modules\Compliance\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * FIRSSubmission — Records each tax remittance attempt to the FIRS API.
 *
 * Created by FIRSIntegrationService when an agent remits tax.
 * Stores both the request and response payloads for audit purposes.
 *
 * @property string $tin           Agent's Tax Identification Number
 * @property float  $tax_amount    Amount remitted
 * @property string $firs_reference FIRS-issued confirmation reference
 * @property string $status        pending|submitted|confirmed|failed
 */
class FIRSSubmission extends Model
{
    use HasFactory, HasUuids;

    /** @var string */
    protected $table = 'firs_submissions';

    /** @var string All FIRS submission data lives in the core database. */
    protected $connection = 'core';

    /** @var array Mass-assignable attributes. */
    protected $fillable = [
        'agent_id',
        'tax_summary_id',
        'tin',
        'period_month',
        'period_year',
        'income_amount',
        'tax_amount',
        'firs_reference',
        'status',
        'request_payload',
        'response_payload',
        'submitted_at',
        'confirmed_at',
    ];

    /** @var array Attribute casts. */
    protected $casts = [
        'income_amount'    => 'decimal:4',
        'tax_amount'       => 'decimal:4',
        'request_payload'  => 'array',
        'response_payload' => 'array',
        'submitted_at'     => 'datetime',
        'confirmed_at'     => 'datetime',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * The agent associated with this submission.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * The tax summary this submission was generated from.
     *
     * @return BelongsTo
     */
    public function summary(): BelongsTo
    {
        return $this->belongsTo(TaxSummary::class, 'tax_summary_id');
    }

    // ─── Query Scopes ─────────────────────────────────────────────────────────

    /**
     * Filter submissions for a specific agent.
     *
     * @param  Builder  $query
     * @param  string   $agentId
     * @return Builder
     */
    public function scopeForAgent(Builder $query, string $agentId): Builder
    {
        return $query->where('agent_id', $agentId);
    }

    // ─── Status Helpers ───────────────────────────────────────────────────────

    /**
     * Determine if the submission is pending.
     *
     * @return bool
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Determine if the submission was successfully submitted.
     *
     * @return bool
     */
    public function isSubmitted(): bool
    {
        return in_array($this->status, ['submitted', 'confirmed']);
    }

    /**
     * Determine if the submission failed.
     *
     * @return bool
     */
    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }
}
