<?php

namespace App\Modules\Dispute\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * DisputeMessage — a single entry in a dispute's communication log.
 *
 * Both agents and admins post messages here, differentiated by sender_type.
 * attachments stores an array of URLs to uploaded files (S3 / Bunny.net).
 *
 * @property string      $id
 * @property string      $dispute_id
 * @property string      $sender_type  'agent' or 'admin'
 * @property string      $sender_id    UUID of the sender
 * @property string      $body
 * @property array|null  $attachments
 * @property \Carbon\Carbon $created_at
 */
class DisputeMessage extends Model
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
    protected $table = 'dispute_messages';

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
     * This model only has created_at (no updated_at).
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'dispute_id',
        'sender_type',
        'sender_id',
        'body',
        'attachments',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'attachments' => 'array',
        'created_at'  => 'datetime',
    ];

    // ─── Relationships ─────────────────────────────────────────────────────

    /**
     * The dispute this message belongs to.
     *
     * @return BelongsTo<Dispute, DisputeMessage>
     */
    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class);
    }
}
