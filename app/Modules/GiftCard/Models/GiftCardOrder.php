<?php

namespace App\Modules\GiftCard\Models;

use App\Modules\Agent\Models\Agent;
use App\Modules\Transaction\Models\Transaction;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GiftCardOrder extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'core';

    protected $fillable = [
        'transaction_id',
        'agent_id',
        'gift_card_id',
        'amount',
        'quantity',
        'status',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'quantity' => 'integer',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }
}
