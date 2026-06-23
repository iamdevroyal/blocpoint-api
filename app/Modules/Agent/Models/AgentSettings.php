<?php

namespace App\Modules\Agent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AgentSettings Eloquent Model
 *
 * Stores per-agent preferences and toggles.
 * Separated from AgentProfile which holds PII / KYC identity data.
 *
 * One row per agent — created lazily on first settings save.
 * Access via AgentRepositoryInterface::getSettings() / upsertSettings().
 *
 * @property string       $id
 * @property string       $agent_id
 * @property bool         $notif_push
 * @property bool         $notif_email
 * @property bool         $notif_sms
 * @property bool         $notif_marketing
 * @property bool         $security_biometric_login
 * @property bool         $security_biometric_txn
 * @property string|null  $tax_tin
 * @property bool         $tax_auto_remittance
 * @property string|null  $pos_pin_hash
 */
class AgentSettings extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'core';
    protected $table      = 'agent_settings';

    protected $fillable = [
        'agent_id',
        'notif_push',
        'notif_email',
        'notif_sms',
        'notif_marketing',
        'security_biometric_login',
        'security_biometric_txn',
        'tax_tin',
        'tax_auto_remittance',
        'pos_pin_hash',
    ];

    protected $hidden = [
        'pos_pin_hash', // Never expose the raw hash in API responses
    ];

    protected $casts = [
        'notif_push'               => 'boolean',
        'notif_email'              => 'boolean',
        'notif_sms'                => 'boolean',
        'notif_marketing'          => 'boolean',
        'security_biometric_login' => 'boolean',
        'security_biometric_txn'   => 'boolean',
        'tax_auto_remittance'      => 'boolean',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * Get the agent that owns these settings.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    // ─── Accessors ───────────────────────────────────────────────────────────

    /**
     * Whether the agent has configured a POS PIN.
     * Used in API responses instead of exposing the hash.
     *
     * @return bool
     */
    public function getHasPosPinAttribute(): bool
    {
        return !is_null($this->pos_pin_hash);
    }
}
