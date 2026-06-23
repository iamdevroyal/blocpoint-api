<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;
use App\Modules\VirtualCard\Models\VirtualCardTransaction;

/**
 * Fired when a card is debited by a merchant transaction (spend confirmed).
 * CardTransactionService fires this after recording the debit.
 */
class CardDebited
{
    /**
     * @param  VirtualCard            $card        The card that was used
     * @param  VirtualCardTransaction $transaction The completed debit transaction record
     */
    public function __construct(
        public readonly VirtualCard            $card,
        public readonly VirtualCardTransaction $transaction,
    ) {}
}
