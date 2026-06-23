<?php

namespace App\Modules\Savings\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Daily interest snapshot for a savings vault.
 *
 * The unique constraint on (vault_id, accrual_date) ensures the
 * AccrueDailyInterestJob is safely idempotent — re-running never
 * creates duplicate accrual records.
 *
 * @property string  $id
 * @property string  $agent_id
 * @property string  $vault_id
 * @property string  $product_code
 * @property string  $accrual_date
 * @property float   $principal_basis
 * @property float   $rate_applied
 * @property float   $interest_amount
 * @property string  $status
 * @property string|null $credited_transaction_id
 */
class SavingsInterestAccrual extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'savings_interest_accruals';

    protected $fillable = [
        'agent_id',
        'vault_id',
        'product_code',
        'accrual_date',
        'principal_basis',
        'rate_applied',
        'interest_amount',
        'status',
        'credited_transaction_id',
    ];

    protected $casts = [
        'principal_basis'  => 'float',
        'rate_applied'     => 'float',
        'interest_amount'  => 'float',
        'accrual_date'     => 'date',
    ];

    /**
     * The vault this accrual belongs to.
     *
     * @return BelongsTo
     */
    public function vault(): BelongsTo
    {
        return $this->belongsTo(SavingsVault::class, 'vault_id');
    }

    /**
     * The transaction that credited this accrual to the vault.
     *
     * @return BelongsTo
     */
    public function creditedTransaction(): BelongsTo
    {
        return $this->belongsTo(SavingsTransaction::class, 'credited_transaction_id');
    }

    /**
     * Determine if this accrual has already been credited.
     *
     * @return bool
     */
    public function isCredited(): bool
    {
        return $this->status === 'credited';
    }
}
