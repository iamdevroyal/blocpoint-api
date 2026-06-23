<?php

namespace App\Modules\Stablecoin\Models;

use App\Modules\Agent\Models\Agent;
use App\Modules\Transaction\Models\Transaction;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Remote cross-border remittance order via Yellow Card Payments API.
 *
 * Each order maps 1-to-1 with a REMITTANCE transaction.
 * Flow: quote_pending → accepted → processing → completed | failed | expired
 *
 * @property string      $id
 * @property string      $agent_id
 * @property string      $transaction_id
 * @property string      $yc_payment_id       YC payments/{id}
 * @property string      $sequence_id         Our idempotency key
 * @property string      $destination_country ISO 3166-2 (KE, UG...)
 * @property string      $destination_currency e.g. KES, UGX
 * @property float       $usd_amount          Sender pays in USD
 * @property float       $local_amount        Recipient gets in local currency
 * @property float       $exchange_rate        USD/local rate at time of quote
 * @property string      $channel_id          YC channel used (ng-bank-001, ke-momo-001...)
 * @property string      $channel_type        bank_transfer | mobile_money
 * @property array       $recipient           KYC + destination details (JSON)
 * @property string      $status
 * @property array|null  $yc_response         Full YC API response (JSON)
 * @property \Carbon\Carbon|null $completed_at
 */
class RemittanceOrder extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'remittance_orders';

    // ── Status constants ──
    public const STATUS_QUOTE_PENDING = 'quote_pending'; // YC quote created, not yet accepted
    public const STATUS_ACCEPTED      = 'accepted';      // YC accepted, processing
    public const STATUS_PROCESSING    = 'processing';    // YC in-flight
    public const STATUS_COMPLETED     = 'completed';     // PAYMENT.COMPLETE webhook received
    public const STATUS_FAILED        = 'failed';        // PAYMENT.FAILED webhook received
    public const STATUS_EXPIRED       = 'expired';       // 10-min YC window passed without accept

    protected $fillable = [
        'agent_id',
        'transaction_id',
        'yc_payment_id',
        'sequence_id',
        'destination_country',
        'destination_currency',
        'usd_amount',
        'local_amount',
        'exchange_rate',
        'channel_id',
        'channel_type',
        'recipient',
        'status',
        'yc_response',
        'completed_at',
    ];

    protected $casts = [
        'usd_amount'    => 'decimal:2',
        'local_amount'  => 'decimal:2',
        'exchange_rate' => 'decimal:6',
        'recipient'     => 'array',
        'yc_response'   => 'array',
        'completed_at'  => 'datetime',
    ];

    /**
     * The agent who initiated this remittance.
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * The internal transaction record for this remittance.
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
