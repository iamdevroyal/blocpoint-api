<?php

namespace App\Modules\Risk\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Risk\Events\FraudCaseOpened;
use App\Modules\Risk\Models\AmlAlert;
use App\Modules\Risk\Models\FraudCase;
use App\Modules\Risk\Repositories\AmlRepositoryInterface;
use App\Modules\Risk\Repositories\FraudRepositoryInterface;
use App\Modules\Agent\Services\AgentService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class FraudService
{
    public function __construct(
        protected FraudRepositoryInterface $fraudRepository,
        protected AmlRepositoryInterface $amlRepository,
        protected AgentService $agentService
    ) {}

    /**
     * Escalate an AML alert to a confirmed Fraud Case.
     */
    public function escalateAlertToFraud(AmlAlert $alert, string $fraudType, array $evidence = []): FraudCase
    {
        // Change alert status
        $this->amlRepository->updateStatus($alert, 'escalated', 'Escalated to fraud case.');

        $case = $this->fraudRepository->create([
            'agent_id'       => $alert->agent_id,
            'transaction_id' => $alert->transaction_id,
            'fraud_type'     => $fraudType,
            'evidence'       => $evidence,
            'status'         => 'open',
        ]);

        Log::critical("Fraud Case Opened: {$case->case_number} for agent {$alert->agent_id}");

        FraudCaseOpened::dispatch($case);

        return $case;
    }

    /**
     * Update the status of a fraud case.
     * If confirmed, immediately suspend the agent.
     */
    public function updateCaseStatus(FraudCase $case, string $status, array $additionalEvidence = []): FraudCase
    {
        $updatedCase = $this->fraudRepository->updateStatus($case, $status, $additionalEvidence);

        if ($status === 'confirmed') {
            // Freeze agent profile to stop operations
            $this->agentService->suspend($case->agent_id);
            Log::alert("Agent {$case->agent_id} suspended due to confirmed fraud case {$case->case_number}.");
        }

        return $updatedCase;
    }

    /**
     * List fraud cases for an agent.
     */
    public function getCasesForAgent(string $agentId, array $filters = []): LengthAwarePaginator
    {
        return $this->fraudRepository->listForAgent($agentId, $filters);
    }
}
