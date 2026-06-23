<?php

namespace App\Modules\Notification\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Outbound notification record (aliased to avoid collision with Laravel's Notification).
 *
 * @property string      $id
 * @property string      $agent_id
 * @property string      $type
 * @property string      $channel
 * @property string      $recipient
 * @property string|null $subject
 * @property string      $body
 * @property string      $status
 * @property \Carbon\Carbon|null $sent_at
 * @property string|null $error_message
 * @property bool        $is_read
 */
class AppNotification extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'notifications';

    public const CHANNEL_SMS    = 'sms';
    public const CHANNEL_EMAIL  = 'email';
    public const CHANNEL_PUSH   = 'push';
    public const CHANNEL_IN_APP = 'in_app'; // Persisted record only — no external delivery

    public const STATUS_PENDING = 'pending';
    public const STATUS_SENT    = 'sent';
    public const STATUS_FAILED  = 'failed';
    public const STATUS_SKIPPED = 'skipped'; // Agent opted out of this channel

    protected $fillable = [
        'agent_id',
        'type',
        'channel',
        'recipient',
        'subject',
        'body',
        'status',
        'sent_at',
        'error_message',
        'is_read',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'is_read' => 'boolean',
    ];

    /**
     * Get the owning agent.
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
