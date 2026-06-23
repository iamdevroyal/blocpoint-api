<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;

/**
 * Fired when a card unload is requested and sent to provider (async).
 * Settlement confirmed via webhook → CardTransactionService::handleUnloadSuccess().
 */
class CardUnloadRequested
{
    /**
     * @param  VirtualCard $card        The card funds are being withdrawn from
     * @param  int         $amountCents Amount in USD cents to unload
     * @param  string      $reference   Client transaction reference (for idempotency)
     */
    public function __construct(
        public readonly VirtualCard $card,
        public readonly int         $amountCents,
        public readonly string      $reference,
    ) {}
}
