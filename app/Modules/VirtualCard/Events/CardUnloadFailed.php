<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;

/**
 * Fired when a card unload fails (confirmed by Bridgecard webhook).
 * Funds remain on the card — no wallet reversal needed.
 */
class CardUnloadFailed
{
    /**
     * @param  VirtualCard $card        The card whose unload failed
     * @param  int         $amountCents Amount in USD cents that failed to unload
     */
    public function __construct(
        public readonly VirtualCard $card,
        public readonly int         $amountCents,
    ) {}
}
