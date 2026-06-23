<?php

namespace App\Modules\Transaction\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit trail entry for a transaction state transition.
 *
 * @property string      $id
 * @property string      $transaction_id
 * @property string|null $from_status
 * @property string      $to_status
 * @property string|null $reason
 * @property string|null $actor_id
 * @property string|null $actor_type  agent|admin|system
 */
class TransactionState extends Model
{
    use HasUuids;

    protected $connection = 'core';
    public $timestamps = false;

    protected $fillable = [
        'transaction_id',
        'from_status',
        'to_status',
        'reason',
        'actor_id',
        'actor_type',
    ];

    /**
     * Get the transaction this state belongs to.
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
