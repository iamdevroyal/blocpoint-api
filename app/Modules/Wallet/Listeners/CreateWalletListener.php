<?php

namespace App\Modules\Wallet\Listeners;

use App\Modules\Agent\Events\AgentCreated;
use App\Modules\Wallet\Services\WalletService;

class CreateWalletListener
{
    /**
     * Create a new listener instance.
     */
    public function __construct(
        protected WalletService $walletService
    ) {
    }

    /**
     * Handle the agent created event.
     */
    public function handle(AgentCreated $event): void
    {
        $this->walletService->createWallet($event->agent);
    }
}
