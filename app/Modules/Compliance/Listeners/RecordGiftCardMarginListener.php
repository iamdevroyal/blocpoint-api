<?php

namespace App\Modules\Compliance\Listeners;

use App\Modules\Compliance\Services\TaxTrackingService;
use App\Modules\GiftCard\Events\GiftCardOrdered;
use App\Modules\GiftCard\Models\GiftCard;

/**
 * RecordGiftCardMarginListener — Records taxable gift card margin when orders complete.
 *
 * PRD requirement: track gift card *margins* (not gross volume) as taxable income.
 *
 * GiftCard pricing model used in MVP:
 * - `GiftCard.rate_multiplier` (e.g. 1.0500) represents markup over base denomination
 * - Order total = base_amount * rate_multiplier * quantity
 * - Margin = total - (total / rate_multiplier)
 *
 * Note: For variable-denomination cards, the base amount is not stored explicitly.
 * We reconstruct it from `order.amount` and `rate_multiplier`.
 */
class RecordGiftCardMarginListener
{
    public function __construct(
        protected TaxTrackingService $trackingService
    ) {}

    /**
     * Record gift card margin as taxable income.
     *
     * @param  GiftCardOrdered  $event
     * @return void
     */
    public function handle(GiftCardOrdered $event): void
    {
        $order = $event->order;

        /** @var GiftCard|null $giftCard */
        $giftCard = GiftCard::find($order->gift_card_id);
        if ($giftCard === null) {
            return;
        }

        $multiplier = (float) $giftCard->rate_multiplier;
        if ($multiplier <= 1.0) {
            return;
        }

        $total = (float) $order->amount;
        if ($total <= 0) {
            return;
        }

        // Reconstruct base total (before markup): base_total = total / multiplier
        $baseTotal = $total / $multiplier;
        $margin    = round(max($total - $baseTotal, 0.0), 4);

        if ($margin <= 0) {
            return;
        }

        $this->trackingService->recordIncome(
            agentId:       $order->agent_id,
            transactionId: $order->transaction_id,
            incomeType:    'gift_card_margin',
            amount:        $margin
        );
    }
}


