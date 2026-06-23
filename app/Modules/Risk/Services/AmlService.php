<?php

namespace App\Modules\Risk\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Risk\Events\AmlAlertCreated;
use App\Modules\Risk\Models\AmlAlert;
use App\Modules\Risk\Repositories\AmlRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class AmlService
{
    public function __construct(
        protected AmlRepositoryInterface $amlRepository
    ) {}

    /**
     * Create an AML alert.
     */
    public function createAlert(Agent $agent, string $alertType, string $severity, ?string $transactionId = null): AmlAlert
    {
        $alert = $this->amlRepository->create([
            'agent_id'       => $agent->id,
            'transaction_id' => $transactionId,
            'alert_type'     => $alertType,
            'severity'       => $severity,
            'status'         => 'open',
        ]);

        Log::warning("AML Alert Created: {$alertType} for agent {$agent->id}");

        AmlAlertCreated::dispatch($alert);

        return $alert;
    }

    /**
     * Resolve an AML alert.
     */
    public function resolveAlert(AmlAlert $alert, string $notes, string $adminId): AmlAlert
    {
        return $this->amlRepository->updateStatus($alert, 'resolved', $notes, $adminId);
    }

    /**
     * List alerts for an agent.
     */
    public function getAlertsForAgent(string $agentId, array $filters = []): LengthAwarePaginator
    {
        return $this->amlRepository->listForAgent($agentId, $filters);
    }
}
