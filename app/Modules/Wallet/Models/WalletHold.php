<?php

namespace App\Modules\Wallet\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a temporary hold on a wallet balance.
 * Holds are placed during pending transactions (e.g. NIP transfers, card payments)
 * and either released (cancelled) or converted to a debit (completed).
 *
 * @property string      $id
 * @property string      $wallet_id
 * @property float       $amount
 * @property string      $reason
 * @property string|null $reference_id
 * @property string      $status  active|released|converted
 * @property \Carbon\Carbon|null $expires_at
 * @property \Carbon\Carbon|null $released_at
 */
class WalletHold extends Model
{
    use HasUuids;

    protected $connection = 'core';

    public const STATUS_ACTIVE    = 'active';
    public const STATUS_RELEASED  = 'released';
    public const STATUS_CONVERTED = 'converted';

    protected $fillable = [
        'wallet_id',
        'amount',
        'reason',
        'reference_id',
        'status',
        'expires_at',
        'released_at',
    ];

    protected $casts = [
        'amount'      => 'decimal:4',
        'expires_at'  => 'datetime',
        'released_at' => 'datetime',
    ];

    /**
     * Get the wallet this hold belongs to.
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}
