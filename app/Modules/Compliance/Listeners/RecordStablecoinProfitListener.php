<?php

namespace App\Modules\Compliance\Listeners;

use App\Modules\Compliance\Services\TaxTrackingService;
use App\Modules\Stablecoin\Events\StablecoinOrderCompleted;

/**
 * RecordStablecoinProfitListener — Records taxable stablecoin profit when an order completes.
 *
 * PRD requirement: track stablecoin trading profits as taxable income ('stablecoin_profit').
 *
 * Current MVP limitation:
 * - The Yellow Card response schema varies; we only record profit when the webhook payload
 *   includes an explicit profit field in `yellow_card_response`.
 * - If the provider does not supply profit explicitly, this listener does nothing to avoid
 *   guessing (production correctness > completeness).
 */
class RecordStablecoinProfitListener
{
    public function __construct(
        protected TaxTrackingService $trackingService
    ) {}

    /**
     * Handle StablecoinOrderCompleted.
     *
     * @param  StablecoinOrderCompleted  $event
     * @return void
     */
    public function handle(StablecoinOrderCompleted $event): void
    {
        $order = $event->order;

        $profit = null;
        if (is_array($order->yellow_card_response) && array_key_exists('profit', $order->yellow_card_response)) {
            $profit = (float) $order->yellow_card_response['profit'];
        }

        if ($profit === null || $profit <= 0) {
            return;
        }

        $this->trackingService->recordIncome(
            agentId:       $order->transaction->agent_id,
            transactionId: $order->transaction_id,
            incomeType:    'stablecoin_profit',
            amount:        $profit
        );
    }
}


