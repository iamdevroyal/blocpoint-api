<?php

namespace App\Modules\Wallet\Listeners;

use App\Modules\Agent\Events\AgentCreated;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * CreateAgentWalletListener — provision a default NGN wallet when a new agent is registered.
 *
 * Triggered by: AgentCreated (dispatched by AuthService::register())
 * Owner module: Wallet
 *
 * This listener is queued (ShouldQueue) using Redis, meaning it runs asynchronously
 * in the background via `php artisan queue:work`. This prevents slow database writes
 * during agent registration from blocking the HTTP response.
 */
class CreateAgentWalletListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * @param  WalletService  $walletService
     */
    public function __construct(
        protected WalletService $walletService
    ) {}

    /**
     * Create a default NGN wallet for the new agent.
     *
     * Idempotent: if a wallet already exists for this agent+currency,
     * `walletRepository->create()` will either return the existing one
     * or this listener will log and swallow the duplicate-key exception.
     *
     * @param  AgentCreated  $event
     * @return void
     */
    public function handle(AgentCreated $event): void
    {
        $agent = $event->agent;

        try {
            $wallet = $this->walletService->createWallet($agent);

            Log::info('CreateAgentWalletListener: NGN wallet provisioned', [
                'agent_id'  => $agent->id,
                'wallet_id' => $wallet->id,
                'currency'  => $wallet->currency,
            ]);
        } catch (\Throwable $e) {
            // Log and swallow — a failing wallet job should not crash the queue.
            // The wallet can be manually provisioned via admin if needed.
            Log::error('CreateAgentWalletListener: wallet creation failed', [
                'agent_id' => $agent->id,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
