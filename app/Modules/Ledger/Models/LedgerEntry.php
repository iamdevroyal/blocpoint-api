<?php

namespace App\Modules\Ledger\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a journal entry header in the double-entry ledger.
 * Each financial event (transfer, fee, refund) produces one entry
 * that groups its balanced debit/credit lines.
 *
 * @property string      $id
 * @property string      $correlation_id
 * @property string|null $txn_id
 * @property string      $entry_type
 * @property string      $description
 * @property string      $status  posted|reversed
 * @property \Carbon\Carbon $created_at
 */
class LedgerEntry extends Model
{
    use HasUuids;

    protected $connection = 'core';
    public $timestamps = false;

    protected $fillable = [
        'correlation_id',
        'txn_id',
        'entry_type',
        'description',
        'status',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public const STATUS_POSTED   = 'posted';
    public const STATUS_REVERSED = 'reversed';

    /**
     * Get the journal lines attached to this entry.
     */
    public function lines(): HasMany
    {
        return $this->hasMany(LedgerLine::class, 'entry_id');
    }
}
