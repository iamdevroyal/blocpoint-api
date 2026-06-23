<?php

namespace App\Modules\Payment\Models;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SoftPOS card payment detail record (1:1 with transactions).
 *
 * @property string      $id
 * @property string      $transaction_id
 * @property string      $intent_id
 * @property string|null $card_scheme
 * @property string|null $last_four
 * @property string|null $auth_code
 * @property string|null $rrn
 * @property string|null $stan
 * @property array|null  $acquirer_response
 * @property string      $status
 */
class Payment extends Model
{
    use HasUuids;

    protected $connection = 'core';

    public const STATUS_PENDING    = 'pending';
    public const STATUS_CONFIRMED  = 'confirmed';
    public const STATUS_CANCELLED  = 'cancelled';
    public const STATUS_FAILED     = 'failed';

    protected $fillable = [
        'transaction_id',
        'intent_id',
        'card_scheme',
        'last_four',
        'auth_code',
        'rrn',
        'stan',
        'acquirer_response',
        'status',
    ];

    protected $casts = [
        'acquirer_response' => 'array',
    ];

    /**
     * Get the parent transaction.
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
