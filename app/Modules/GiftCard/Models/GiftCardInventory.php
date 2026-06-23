<?php

namespace App\Modules\GiftCard\Models;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GiftCardInventory extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'gift_card_inventories';
    protected $connection = 'core';

    protected $fillable = [
        'gift_card_id',
        'card_code',
        'pin',
        'status',
        'transaction_id',
    ];

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
