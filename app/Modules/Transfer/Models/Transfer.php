<?php

namespace App\Modules\Transfer\Models;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * NIP transfer detail record (1:1 with transactions).
 *
 * @property string      $id
 * @property string      $transaction_id
 * @property string|null $beneficiary_id
 * @property string      $bank_code
 * @property string      $bank_name
 * @property string      $account_number
 * @property string      $account_name
 * @property string|null $narration
 * @property string|null $session_id
 * @property array|null  $nip_response
 */
class Transfer extends Model
{
    use HasUuids;

    protected $connection = 'core';

    protected $fillable = [
        'transaction_id',
        'beneficiary_id',
        'bank_code',
        'bank_name',
        'account_number',
        'account_name',
        'narration',
        'session_id',
        'nip_response',
    ];

    protected $casts = [
        'nip_response' => 'array',
    ];

    /**
     * Get the parent transaction.
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * Get the saved beneficiary (if linked).
     */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }
}
