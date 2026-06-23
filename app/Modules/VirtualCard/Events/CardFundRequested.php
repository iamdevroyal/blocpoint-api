<?php

namespace App\Modules\VirtualCard\Events;

use App\Modules\VirtualCard\Models\VirtualCard;

/**
 * Fired when a card funding request is submitted and NGN wallet has been debited.
 * Webhook confirmation will follow — settlement via CardTransactionService.
 */
class CardFundRequested
{
    /**
     * @param  VirtualCard $card        The card being funded
     * @param  int         $amountCents Amount in USD cents being added
     * @param  string      $reference   Client transaction reference (for idempotency)
     */
    public function __construct(
        public readonly VirtualCard $card,
        public readonly int         $amountCents,
        public readonly string      $reference,
    ) {}
}
