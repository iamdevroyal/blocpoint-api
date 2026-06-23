<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;

/**
 * Fired when a card debit is declined (insufficient balance, frozen card, etc).
 */
class CardDebitDeclined
{
    /**
     * @param  VirtualCard $card   The card on which the transaction was declined
     * @param  string      $reason Human-readable decline reason from Bridgecard
     */
    public function __construct(
        public readonly VirtualCard $card,
        public readonly string      $reason,
    ) {}
}
