<?php

namespace App\Modules\Dispute\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dispute — a formal case raised by an agent against a transaction.
 *
 * Lifecycle:  open → under_review → resolved  (or → closed)
 * Resolution: refunded | rejected | no_action
 *
 * @property string   $id
 * @property string   $transaction_id
 * @property string   $agent_id
 * @property string   $dispute_type
 * @property string   $description
 * @property string   $status
 * @property string|null $assigned_to
 * @property string|null $resolution
 * @property string|null $resolution_notes
 * @property \Carbon\Carbon|null $resolved_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Dispute extends Model
{
    use HasUuids;

    /**
     * The database connection to use.
     *
     * @var string
     */
    protected $connection = 'core';

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'disputes';

    /**
     * The primary key type.
     *
     * @var string
     */
    protected $keyType = 'string';

    /**
     * Indicates if the IDs are auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'transaction_id',
        'agent_id',
        'dispute_type',
        'description',
        'status',
        'assigned_to',
        'resolution',
        'resolution_notes',
        'resolved_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    /**
     * Valid dispute types.
     *
     * @var list<string>
     */
    public const TYPES = [
        'wrong_amount',
        'failed_delivery',
        'duplicate_charge',
        'unauthorized',
        'other',
    ];

    /**
     * Valid statuses.
     *
     * @var list<string>
     */
    public const STATUSES = ['open', 'under_review', 'resolved', 'closed'];

    /**
     * Valid resolution outcomes.
     *
     * @var list<string>
     */
    public const RESOLUTIONS = ['refunded', 'rejected', 'no_action'];

    // ─── Relationships ────────────────────────────────────────────────────

    /**
     * The agent who raised this dispute.
     *
     * @return BelongsTo<Agent, Dispute>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * The messages in this dispute's communication log.
     *
     * @return HasMany<DisputeMessage>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(DisputeMessage::class)->orderBy('created_at');
    }

    // ─── Helpers ──────────────────────────────────────────────────────────

    /**
     * Check if the dispute is still open (i.e. can receive new messages / actions).
     *
     * @return bool
     */
    public function isOpen(): bool
    {
        return in_array($this->status, ['open', 'under_review'], true);
    }

    /**
     * Check if the dispute has been fully resolved or closed.
     *
     * @return bool
     */
    public function isResolved(): bool
    {
        return in_array($this->status, ['resolved', 'closed'], true);
    }

    // ─── Scopes ───────────────────────────────────────────────────────────

    /**
     * Scope to disputes in the 'open' status.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeOpen(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', 'open');
    }

    /**
     * Scope to disputes belonging to a specific agent.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  string  $agentId
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeForAgent(\Illuminate\Database\Eloquent\Builder $query, string $agentId): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('agent_id', $agentId);
    }

    /**
     * Scope to disputes with a specific status.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  string  $status
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeByStatus(\Illuminate\Database\Eloquent\Builder $query, string $status): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', $status);
    }
}
