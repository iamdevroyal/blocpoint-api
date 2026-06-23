<?php

namespace App\Modules\VirtualCard\Listeners;

use App\Modules\VirtualCard\Events\CardCreated;
use App\Modules\VirtualCard\Events\CardDebited;
use App\Modules\VirtualCard\Events\CardDebitDeclined;
use App\Modules\VirtualCard\Events\CardDeleted;
use App\Modules\VirtualCard\Events\CardFrozen;
use App\Modules\VirtualCard\Events\CardFundFailed;
use App\Modules\VirtualCard\Events\CardFundRequested;
use App\Modules\VirtualCard\Events\CardFunded;
use App\Modules\VirtualCard\Events\CardMaintenanceFeeCharged;
use App\Modules\VirtualCard\Events\CardUnfrozen;
use App\Modules\VirtualCard\Events\CardUnloadFailed;
use App\Modules\VirtualCard\Events\CardUnloadRequested;
use App\Modules\VirtualCard\Events\CardUnloaded;
use App\Modules\VirtualCard\Events\CardholderKycFailed;
use App\Modules\VirtualCard\Events\CardholderRegistered;
use App\Modules\VirtualCard\Events\CardholderVerified;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Log;

/**
 * SendNotificationOnCardEvent — Subscriber listener for all virtual card domain events.
 *
 * This listener is registered as an event subscriber in VirtualCardServiceProvider.
 * It handles push/in-app notifications for every card lifecycle event.
 *
 * Current implementation: logs all events via Log::info/warning/critical.
 * TODO: Wire to NotificationService when the Notification module is available.
 *   Each handler should call:
 *   $this->notificationService->send($agent, NotificationType::CARD_FUNDED, [...])
 */
class SendNotificationOnCardEvent
{
    /**
     * Subscribe this listener to all relevant card events via the event dispatcher.
     *
     * @param  Dispatcher $events
     * @return void
     */
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(CardholderRegistered::class, [$this, 'onCardholderRegistered']);
        $events->listen(CardholderVerified::class,   [$this, 'onCardholderVerified']);
        $events->listen(CardholderKycFailed::class,  [$this, 'onCardholderKycFailed']);
        $events->listen(CardCreated::class,           [$this, 'onCardCreated']);
        $events->listen(CardFundRequested::class,     [$this, 'onCardFundRequested']);
        $events->listen(CardFunded::class,            [$this, 'onCardFunded']);
        $events->listen(CardFundFailed::class,        [$this, 'onCardFundFailed']);
        $events->listen(CardDebited::class,           [$this, 'onCardDebited']);
        $events->listen(CardDebitDeclined::class,     [$this, 'onCardDebitDeclined']);
        $events->listen(CardUnloadRequested::class,   [$this, 'onCardUnloadRequested']);
        $events->listen(CardUnloaded::class,          [$this, 'onCardUnloaded']);
        $events->listen(CardUnloadFailed::class,      [$this, 'onCardUnloadFailed']);
        $events->listen(CardFrozen::class,            [$this, 'onCardFrozen']);
        $events->listen(CardUnfrozen::class,          [$this, 'onCardUnfrozen']);
        $events->listen(CardDeleted::class,           [$this, 'onCardDeleted']);
        $events->listen(CardMaintenanceFeeCharged::class, [$this, 'onCardMaintenanceFee']);
    }

    /**
     * Agent submitted KYC — verification is pending.
     *
     * @param  CardholderRegistered $event
     * @return void
     */
    public function onCardholderRegistered(CardholderRegistered $event): void
    {
        Log::info('VirtualCard notification: Cardholder registered', [
            'agent_id' => $event->cardholder->agent_id,
        ]);
        // TODO: Push → "Your identity verification is in progress ⏳"
    }

    /**
     * Agent KYC passed — they can now create cards.
     *
     * @param  CardholderVerified $event
     * @return void
     */
    public function onCardholderVerified(CardholderVerified $event): void
    {
        Log::info('VirtualCard notification: Cardholder KYC verified', [
            'agent_id' => $event->cardholder->agent_id,
        ]);
        // TODO: Push → "Identity verified ✅ — You can now create your virtual card"
    }

    /**
     * KYC failed — agent must re-submit.
     *
     * @param  CardholderKycFailed $event
     * @return void
     */
    public function onCardholderKycFailed(CardholderKycFailed $event): void
    {
        Log::warning('VirtualCard notification: Cardholder KYC failed', [
            'agent_id' => $event->cardholder->agent_id,
            'reason'   => $event->reason,
        ]);
        // TODO: Push + In-app → "Identity verification failed ❌ — Reason: {reason}. Tap to re-submit."
    }

    /**
     * New card has been created and initial funding submitted.
     *
     * @param  CardCreated $event
     * @return void
     */
    public function onCardCreated(CardCreated $event): void
    {
        Log::info('VirtualCard notification: Card created', [
            'card_id'  => $event->card->id,
            'agent_id' => $event->card->agent_id,
        ]);
        // TODO: Push → "Your virtual card is ready! 💳 — Tap to view your card details"
    }

    /**
     * Card funding request received — NGN debited, awaiting Bridgecard confirmation.
     *
     * @param  CardFundRequested $event
     * @return void
     */
    public function onCardFundRequested(CardFundRequested $event): void
    {
        $dollars = number_format($event->amountCents / 100, 2);

        Log::info('VirtualCard notification: Card fund requested', [
            'card_id'      => $event->card->id,
            'amount_cents' => $event->amountCents,
            'reference'    => $event->reference,
        ]);
        // TODO: Push → "Card top-up of ${dollars} is being processed ⏳"
        unset($dollars); // suppress unused warning until notification service is wired
    }

    /**
     * Card funded successfully — USD balance updated.
     *
     * @param  CardFunded $event
     * @return void
     */
    public function onCardFunded(CardFunded $event): void
    {
        $dollars = number_format($event->amountCents / 100, 2);

        Log::info('VirtualCard notification: Card funded', [
            'card_id'      => $event->card->id,
            'amount_cents' => $event->amountCents,
        ]);
        // TODO: Push → "Card top-up of ${dollars} confirmed ✅ — New balance: {balance}"
        unset($dollars);
    }

    /**
     * Card funding failed — NGN has been refunded to the agent's wallet.
     *
     * @param  CardFundFailed $event
     * @return void
     */
    public function onCardFundFailed(CardFundFailed $event): void
    {
        Log::warning('VirtualCard notification: Card fund failed — NGN refunded', [
            'card_id'      => $event->card->id,
            'amount_cents' => $event->amountCents,
        ]);
        // TODO: Push + In-app → "Card top-up failed ❌ — Your NGN has been refunded"
    }

    /**
     * Card was used at a merchant — debit confirmed.
     *
     * @param  CardDebited $event
     * @return void
     */
    public function onCardDebited(CardDebited $event): void
    {
        $merchant = $event->transaction->merchant_name ?? 'a merchant';
        $dollars  = number_format($event->transaction->amount / 100, 2);

        Log::info('VirtualCard notification: Card debited', [
            'card_id'      => $event->card->id,
            'amount_cents' => $event->transaction->amount,
            'merchant'     => $merchant,
        ]);
        // TODO: Push → "You spent ${dollars} at {merchant} 💳"
        unset($merchant, $dollars);
    }

    /**
     * Card debit was declined at merchant.
     *
     * @param  CardDebitDeclined $event
     * @return void
     */
    public function onCardDebitDeclined(CardDebitDeclined $event): void
    {
        Log::warning('VirtualCard notification: Card debit declined', [
            'card_id' => $event->card->id,
            'reason'  => $event->reason,
        ]);
        // TODO: Push + In-app → "Transaction declined ❌ — Reason: {reason}"
    }

    /**
     * Card unload request submitted — awaiting Bridgecard confirmation.
     *
     * @param  CardUnloadRequested $event
     * @return void
     */
    public function onCardUnloadRequested(CardUnloadRequested $event): void
    {
        Log::info('VirtualCard notification: Card unload requested', [
            'card_id'      => $event->card->id,
            'amount_cents' => $event->amountCents,
            'reference'    => $event->reference,
        ]);
        // TODO: Push → "Withdrawal of ${dollars} from card is processing ⏳"
    }

    /**
     * Card unloaded — NGN credited back to the agent's wallet.
     *
     * @param  CardUnloaded $event
     * @return void
     */
    public function onCardUnloaded(CardUnloaded $event): void
    {
        $dollars = number_format($event->amountCents / 100, 2);

        Log::info('VirtualCard notification: Card unloaded — NGN credited', [
            'card_id'      => $event->card->id,
            'amount_cents' => $event->amountCents,
        ]);
        // TODO: Push → "Withdrawal of ${dollars} confirmed ✅ — Credited to your NGN wallet"
        unset($dollars);
    }

    /**
     * Card unload failed — funds remain on card, no wallet change needed.
     *
     * @param  CardUnloadFailed $event
     * @return void
     */
    public function onCardUnloadFailed(CardUnloadFailed $event): void
    {
        Log::warning('VirtualCard notification: Card unload failed', [
            'card_id'      => $event->card->id,
            'amount_cents' => $event->amountCents,
        ]);
        // TODO: Push → "Withdrawal failed ❌ — funds remain on your card. Contact support."
    }

    /**
     * Card was frozen — all transactions now blocked.
     *
     * @param  CardFrozen $event
     * @return void
     */
    public function onCardFrozen(CardFrozen $event): void
    {
        Log::info('VirtualCard notification: Card frozen', [
            'card_id' => $event->card->id,
        ]);
        // TODO: Push → "Your card has been frozen 🔒 — Tap to unfreeze"
    }

    /**
     * Card was unfrozen — transactions re-enabled.
     *
     * @param  CardUnfrozen $event
     * @return void
     */
    public function onCardUnfrozen(CardUnfrozen $event): void
    {
        Log::info('VirtualCard notification: Card unfrozen', [
            'card_id' => $event->card->id,
        ]);
        // TODO: Push → "Your card is active again 🔓 — Ready for transactions"
    }

    /**
     * Card was permanently terminated.
     *
     * @param  CardDeleted $event
     * @return void
     */
    public function onCardDeleted(CardDeleted $event): void
    {
        Log::info('VirtualCard notification: Card terminated', [
            'card_id'  => $event->card->id,
            'agent_id' => $event->card->agent_id,
        ]);
        // TODO: Push → "Your virtual card has been terminated"
    }

    /**
     * Monthly maintenance fee charged by Bridgecard.
     *
     * @param  CardMaintenanceFeeCharged $event
     * @return void
     */
    public function onCardMaintenanceFee(CardMaintenanceFeeCharged $event): void
    {
        $dollars = number_format($event->amountCents / 100, 2);

        Log::info('VirtualCard notification: Maintenance fee charged', [
            'card_id'      => $event->card->id,
            'amount_cents' => $event->amountCents,
        ]);
        // TODO: Push + In-app → "Monthly card maintenance fee of ${dollars} has been charged"
        unset($dollars);
    }
}
