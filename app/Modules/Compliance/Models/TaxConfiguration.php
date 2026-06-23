<?php

namespace App\Modules\Compliance\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TaxConfiguration — Agent-specific tax settings.
 *
 * Created on first agent interaction with the Compliance module.
 * Stores TIN, filing frequency preference, and auto-remittance flag.
 *
 * @property string|null $tin                  Tax Identification Number
 * @property string      $filing_frequency      monthly|quarterly|annual
 * @property bool        $auto_remittance       Whether to auto-submit on due date
 * @property bool        $notification_enabled  Whether to receive tax notifications
 */
class TaxConfiguration extends Model
{
    use HasFactory, HasUuids;

    /** @var string */
    protected $connection = 'core';

    /** @var array Mass-assignable attributes. */
    protected $fillable = [
        'agent_id',
        'tin',
        'business_registration',
        'filing_frequency',
        'auto_remittance',
        'notification_enabled',
    ];

    /** @var array Attribute casts. */
    protected $casts = [
        'auto_remittance'      => 'boolean',
        'notification_enabled' => 'boolean',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * The agent this configuration belongs to.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Determine if the agent has provided their TIN.
     *
     * @return bool
     */
    public function hasTin(): bool
    {
        return !empty($this->tin);
    }
}
