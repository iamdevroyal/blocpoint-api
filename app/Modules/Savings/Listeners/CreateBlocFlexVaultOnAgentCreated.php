<?php

namespace App\Modules\Savings\Listeners;

use App\Modules\Agent\Events\AgentCreated;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Create BlocFlex Vault On Agent Created
 *
 * Auto-provisions a BlocFlex vault for every new agent —
 * the same pattern as CreateAgentWalletListener.
 * Listens to: App\Modules\Agent\Events\AgentCreated
 */
class CreateBlocFlexVaultOnAgentCreated implements ShouldQueue
{
    /**
     * @param  SavingsRepositoryInterface $repository
     */
    public function __construct(
        private readonly SavingsRepositoryInterface $repository,
    ) {}

    /**
     * Handle the event.
     *
     * @param  AgentCreated $event
     * @return void
     */
    public function handle(AgentCreated $event): void
    {
        $agent = $event->agent;

        // Idempotent: skip if vault already exists
        $existing = $this->repository->findVaultByAgent($agent->id, 'blocflex');

        if ($existing) {
            return;
        }

        $this->repository->createVault([
            'agent_id'     => $agent->id,
            'product_code' => 'blocflex',
            'vault_ref'    => $this->repository->generateVaultRef('blocflex'),
            'currency'     => 'NGN',
            'status'       => 'active',
        ]);
    }
}
