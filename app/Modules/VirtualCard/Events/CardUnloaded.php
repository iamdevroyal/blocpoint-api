<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;

/**
 * Fired when a card unload is confirmed successful by webhook.
 * NGN has been credited back to the agent's wallet.
 */
class CardUnloaded
{
    /**
     * @param  VirtualCard $card        The card funds were withdrawn from
     * @param  int         $amountCents Amount in USD cents that was unloaded
     */
    public function __construct(
        public readonly VirtualCard $card,
        public readonly int         $amountCents,
    ) {}
}
