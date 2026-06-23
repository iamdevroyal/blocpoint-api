<?php

namespace App\Modules\Risk\Repositories;

use App\Modules\Risk\Models\FraudCase;
use Illuminate\Pagination\LengthAwarePaginator;

interface FraudRepositoryInterface
{
    public function create(array $data): FraudCase;
    public function findById(string $id): ?FraudCase;
    public function findByCaseNumber(string $caseNumber): ?FraudCase;
    public function listForAgent(string $agentId, array $filters = []): LengthAwarePaginator;
    public function listAll(array $filters = []): LengthAwarePaginator;
    public function updateStatus(FraudCase $case, string $status, ?array $evidence = null): FraudCase;
}
