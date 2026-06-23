<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;

/**
 * Fired when card funding is confirmed by Bridgecard webhook.
 * CardTransactionService fires this after marking the TX successful.
 */
class CardFunded
{
    /**
     * @param  VirtualCard $card        The card that was funded
     * @param  int         $amountCents Amount in USD cents that was added
     */
    public function __construct(
        public readonly VirtualCard $card,
        public readonly int         $amountCents,
    ) {}
}
