<?php

namespace App\Modules\Ledger\Models;

use App\Modules\Wallet\Models\Wallet;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a single debit or credit line within a ledger entry.
 * Immutable — never update a posted line; post a reversal instead.
 *
 * @property string      $id
 * @property string      $entry_id
 * @property string      $account_code
 * @property string|null $wallet_id
 * @property string      $dr_cr  debit|credit
 * @property float       $amount
 * @property string|null $description
 * @property \Carbon\Carbon $created_at
 */
class LedgerLine extends Model
{
    use HasUuids;

    protected $connection = 'core';
    public $timestamps = false;

    protected $fillable = [
        'entry_id',
        'account_code',
        'wallet_id',
        'dr_cr',
        'amount',
        'description',
    ];

    protected $casts = [
        'amount'     => 'decimal:4',
        'created_at' => 'datetime',
    ];

    public const DR_CR_DEBIT  = 'debit';
    public const DR_CR_CREDIT = 'credit';

    /**
     * Get the parent journal entry.
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'entry_id');
    }

    /**
     * Get the wallet associated with this line, if any.
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}
