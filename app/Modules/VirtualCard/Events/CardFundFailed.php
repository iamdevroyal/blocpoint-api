<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;

/**
 * Fired when a card funding attempt is confirmed failed by Bridgecard webhook.
 * The held NGN is refunded to the agent wallet by CardTransactionService.
 */
class CardFundFailed
{
    /**
     * @param  VirtualCard $card        The card that failed to fund
     * @param  int         $amountCents The USD cent amount that was attempted
     */
    public function __construct(
        public readonly VirtualCard $card,
        public readonly int         $amountCents,
    ) {}
}
