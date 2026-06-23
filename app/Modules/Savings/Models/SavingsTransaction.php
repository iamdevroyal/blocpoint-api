<?php

namespace App\Modules\Savings\Models;

use App\Modules\Savings\Enums\TransactionDirection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable savings ledger entry.
 *
 * Every credit and debit across all savings products is recorded here.
 * Records must never be updated after creation — use status 'reversed'
 * and a new counter-entry for reversals.
 *
 * @property string  $id
 * @property string  $agent_id
 * @property string  $vault_id
 * @property string  $product_code
 * @property string  $transaction_ref
 * @property string  $type
 * @property string  $direction
 * @property float   $amount
 * @property float   $balance_before
 * @property float   $balance_after
 * @property string  $source_type
 * @property string|null $source_ref
 * @property string  $narration
 * @property string  $status
 * @property array|null $metadata
 */
class SavingsTransaction extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'savings_transactions';

    /**
     * Immutability guard: savings transactions must NEVER be updated.
     * Use reversed status + counter-entry for corrections.
     */
    public static function boot(): void
    {
        parent::boot();

        static::updating(function () {
            throw new \RuntimeException(
                'SavingsTransaction records are immutable. '
                . 'Create a reversal entry with status=\'reversed\' instead of updating.'
            );
        });
    }

    protected $fillable = [
        'agent_id',
        'vault_id',
        'product_code',
        'transaction_ref',
        'type',
        'direction',
        'amount',
        'balance_before',
        'balance_after',
        'source_type',
        'source_ref',
        'narration',
        'status',
        'metadata',
    ];

    protected $casts = [
        'amount'         => 'float',
        'balance_before' => 'float',
        'balance_after'  => 'float',
        'direction'      => TransactionDirection::class,
        'metadata'       => 'array',
    ];

    /**
     * The vault this transaction belongs to.
     *
     * @return BelongsTo
     */
    public function vault(): BelongsTo
    {
        return $this->belongsTo(SavingsVault::class, 'vault_id');
    }

    /**
     * The agent this transaction belongs to.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Agent\Models\Agent::class, 'agent_id');
    }

    /**
     * Determine whether this is a credit transaction.
     *
     * @return bool
     */
    public function isCredit(): bool
    {
        return $this->direction === TransactionDirection::CREDIT;
    }

    /**
     * Determine whether this is a debit transaction.
     *
     * @return bool
     */
    public function isDebit(): bool
    {
        return $this->direction === TransactionDirection::DEBIT;
    }
}
