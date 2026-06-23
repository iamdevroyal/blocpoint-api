<?php

namespace App\Modules\Transaction\Models;

use App\Modules\Agent\Models\Agent;
use App\Modules\Wallet\Models\Wallet;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Immutable record of a financial operation.
 *
 * @property string      $id
 * @property string      $agent_id
 * @property string      $wallet_id
 * @property string      $reference
 * @property string|null $external_reference
 * @property string      $type
 * @property string      $direction  debit|credit
 * @property float       $amount
 * @property float       $fee
 * @property float       $total_amount
 * @property string      $currency
 * @property string      $status
 * @property string|null $recipient_id
 * @property string|null $recipient_label
 * @property array|null  $metadata
 */
class Transaction extends Model
{
    use HasUuids;

    protected $connection = 'core';

    // ── Status constants ──
    public const STATUS_PENDING    = 'pending';
    public const STATUS_COMPLETED  = 'completed';
    public const STATUS_FAILED     = 'failed';
    public const STATUS_REVERSED   = 'reversed';
    public const STATUS_PROCESSING = 'processing';

    // ── Type constants ──
    public const TYPE_TRANSFER          = 'transfer';
    public const TYPE_INTERNAL_TRANSFER = 'internal_transfer';
    public const TYPE_PAYMENT           = 'payment';
    public const TYPE_CASH_IN           = 'cash_in';
    public const TYPE_CASH_OUT          = 'cash_out';
    public const TYPE_STABLECOIN_BUY    = 'stablecoin_buy';
    public const TYPE_STABLECOIN_SELL   = 'stablecoin_sell';
    public const TYPE_CONVERSION        = 'conversion'; // Fiat-to-fiat wallet conversion
    public const TYPE_USD_FUNDING          = 'usd_funding';
    public const TYPE_REMITTANCE            = 'remittance';
    public const TYPE_USD_TO_NGN_CONVERSION = 'usd_to_ngn_conversion';

    // ── Bill payment / utility type constants ──
    public const TYPE_BILL_PAYMENT = 'bill_payment';  // Generic bill payment umbrella
    public const TYPE_AIRTIME      = 'airtime';        // Airtime top-up
    public const TYPE_DATA         = 'data';           // Mobile data bundle
    public const TYPE_TV           = 'tv';             // TV/cable subscription (DStv, GOTV, etc.)

    // ── Card type constants ──
    public const TYPE_CARD_CREATION = 'card_creation'; // Virtual card issuance
    public const TYPE_CARD_FUNDING  = 'card_funding';   // Top-up to an existing virtual card

    // ── Gift card type constants ──
    public const TYPE_GIFT_CARD = 'gift_card'; // Gift card purchase

    // ── Savings type constants ──
    public const TYPE_SAVINGS_DEPOSIT    = 'savings_deposit';    // agent funds a savings vault
    public const TYPE_SAVINGS_WITHDRAWAL = 'savings_withdrawal'; // agent withdraws from a savings vault
    public const TYPE_SAVINGS_INTEREST   = 'savings_interest';   // daily accrued interest credited
    public const TYPE_SAVINGS_ROUND_UP   = 'savings_round_up';   // BlocRound spare-change capture
    public const TYPE_SAVINGS_MATURITY   = 'savings_maturity';   // BlocLock plan matures (principal + interest)
    public const TYPE_SAVINGS_LOCK       = 'savings_lock';        // BlocLock funds initially locked from wallet
    public const TYPE_SAVINGS_BREAK      = 'early_break_penalty'; // Early-break penalty deduction

    // ── Direction constants ──
    public const DIRECTION_DEBIT  = 'debit';
    public const DIRECTION_CREDIT = 'credit';

    protected $fillable = [
        'agent_id',
        'wallet_id',
        'reference',
        'external_reference',
        'type',
        'direction',
        'amount',
        'fee',
        'total_amount',
        'currency',
        'status',
        'recipient_id',
        'recipient_label',
        'metadata',
    ];

    protected $casts = [
        'amount'       => 'decimal:4',
        'fee'          => 'decimal:4',
        'total_amount' => 'decimal:4',
        'metadata'     => 'array',
    ];

    /**
     * Get the agent who initiated this transaction.
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Get the wallet used in this transaction.
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * Get the state audit trail for this transaction.
     */
    public function states(): HasMany
    {
        return $this->hasMany(TransactionState::class)->orderBy('created_at');
    }

    /**
     * Check if this is a debit transaction.
     */
    public function isDebit(): bool
    {
        return $this->direction === self::DIRECTION_DEBIT;
    }

    /**
     * Check if this is a credit transaction.
     */
    public function isCredit(): bool
    {
        return $this->direction === self::DIRECTION_CREDIT;
    }
}
