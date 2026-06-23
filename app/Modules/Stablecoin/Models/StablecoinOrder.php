<?php

namespace App\Modules\Stablecoin\Models;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stablecoin buy/sell order (1:1 with transactions).
 *
 * @property string      $id
 * @property string      $transaction_id
 * @property string      $order_type
 * @property string      $crypto_currency
 * @property float       $crypto_amount
 * @property float       $fiat_amount
 * @property float       $exchange_rate
 * @property string|null $wallet_address
 * @property string|null $yellow_card_order_id
 * @property array|null  $yellow_card_response
 * @property string      $status
 * @property \Carbon\Carbon|null $completed_at
 */
class StablecoinOrder extends Model
{
    use HasUuids;

    protected $connection = 'core';

    public const ORDER_TYPE_BUY  = 'buy';
    public const ORDER_TYPE_SELL = 'sell';

    public const STATUS_PENDING          = 'pending';
    public const STATUS_FUNDED           = 'funded';
    public const STATUS_AWAITING_DEPOSIT = 'awaiting_deposit';
    public const STATUS_PROCESSING       = 'processing';
    public const STATUS_COMPLETED        = 'completed';
    public const STATUS_FAILED           = 'failed';

    protected $fillable = [
        'transaction_id',
        'order_type',
        'crypto_currency',
        'crypto_amount',
        'fiat_amount',
        'exchange_rate',
        'wallet_address',
        'yellow_card_order_id',
        'yellow_card_response',
        'status',
        'completed_at',
    ];

    protected $casts = [
        'crypto_amount'        => 'decimal:8',
        'fiat_amount'          => 'decimal:2',
        'exchange_rate'        => 'decimal:8',
        'yellow_card_response' => 'array',
        'completed_at'         => 'datetime',
    ];

    /**
     * Get the parent transaction.
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
