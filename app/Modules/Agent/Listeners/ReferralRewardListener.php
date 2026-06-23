<?php

namespace App\Modules\Agent\Listeners;

use App\Modules\Agent\Repositories\AgentRepositoryInterface;
use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use App\Modules\Wallet\Events\WalletCredited;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Listen to WalletCredited events and credit the referrer with ₦500
 * the first time a referred agent funds their NGN wallet.
 *
 * Idempotency is enforced by the `referral_rewarded_at` timestamp via
 * the repository's markReferralRewarded() method; once stamped, the
 * reward will never fire again for the same agent.
 *
 * On successful reward, dispatches notifications to:
 * - The referrer: "You earned ₦500 from your referral!"
 * - The referee (new user): "Thanks for joining via referral!"
 * Both email + in-app.
 */
class ReferralRewardListener implements ShouldQueue
{
    public const REWARD_AMOUNT = 500.0;

    /**
     * @param  AgentRepositoryInterface  $agentRepository
     * @param  WalletService             $walletService
     */
    public function __construct(
        protected AgentRepositoryInterface $agentRepository,
        protected WalletService $walletService
    ) {}

    /**
     * Handle the WalletCredited event.
     *
     * @param  WalletCredited  $event
     * @return void
     */
    public function handle(WalletCredited $event): void
    {
        $wallet = $event->wallet;

        // Only process NGN wallets (the primary reward currency)
        if ($wallet->currency !== 'NGN') {
            return;
        }

        // Load the agent who owns the credited wallet via repository
        $agent = $this->agentRepository->find($wallet->agent_id);

        if (!$agent) {
            return;
        }

        // Guard: only reward if this agent was referred AND reward not yet paid
        if (empty($agent->referred_by_id) || !is_null($agent->referral_rewarded_at)) {
            return;
        }

        // Look up the referrer via repository
        $referrer = $this->agentRepository->find($agent->referred_by_id);

        if (!$referrer) {
            return;
        }

        // Get or create the referrer's NGN wallet and credit ₦500
        $referrerWallet = $this->walletService->getOrCreateWallet($referrer->id, 'NGN');

        $this->walletService->credit(
            $referrerWallet->id,
            self::REWARD_AMOUNT,
            "Referral reward: {$agent->phone} funded their wallet"
        );

        // Stamp as rewarded through the repository to prevent double-payout
        $this->agentRepository->markReferralRewarded($agent->id);

        Log::info('Referral reward paid', [
            'referrer_id' => $referrer->id,
            'referee_id'  => $agent->id,
            'amount'      => self::REWARD_AMOUNT,
        ]);

        // ─ Notify referrer ────────────────────────────────────────────────────
        try {
            $amount   = number_format(self::REWARD_AMOUNT, 2);
            $rSubject = 'BlocPoint: You Earned a Referral Reward! 🎉';
            $rBody    = "Great news {$referrer->first_name}!\n\nYou've earned ₦{$amount} because someone you referred ({$agent->phone}) has funded their BlocPoint wallet.\n\nThe reward has been credited to your NGN wallet. Keep sharing your referral code to earn more!";

            if ($referrer->email) {
                NotificationJob::dispatch($referrer, 'referral_reward_earned', AppNotification::CHANNEL_EMAIL, $referrer->email, $rBody, $rSubject);
            }
            $rRecipient = $referrer->phone ?? $referrer->id;
            NotificationJob::dispatch($referrer, 'referral_reward_earned', AppNotification::CHANNEL_IN_APP, $rRecipient, $rBody, $rSubject);
        } catch (\Throwable $e) {
            Log::error('ReferralRewardListener: referrer notification failed', [
                'referrer_id' => $referrer->id,
                'error'       => $e->getMessage(),
            ]);
        }

        // ─ Notify referee (the new user) ──────────────────────────────────────
        try {
            $aSubject = 'BlocPoint: Thanks for Joining via Referral!';
            $aBody    = "Welcome {$agent->first_name}!\n\nThank you for joining BlocPoint through a referral. Your account is now active and your wallet has been funded.\n\nEnjoy all the benefits BlocPoint has to offer!";

            NotificationJob::dispatch($agent, 'referral_joined', AppNotification::CHANNEL_IN_APP, $agent->id, $aBody, $aSubject);
        } catch (\Throwable $e) {
            Log::error('ReferralRewardListener: referee notification failed', [
                'agent_id' => $agent->id,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
