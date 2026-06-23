<?php

namespace App\Modules\Risk\Repositories;

use App\Modules\Risk\Models\AmlAlert;
use Illuminate\Pagination\LengthAwarePaginator;

interface AmlRepositoryInterface
{
    public function create(array $data): AmlAlert;
    public function findById(string $id): ?AmlAlert;
    public function listForAgent(string $agentId, array $filters = []): LengthAwarePaginator;
    public function listAll(array $filters = []): LengthAwarePaginator;
    public function updateStatus(AmlAlert $alert, string $status, ?string $notes = null, ?string $resolvedBy = null): AmlAlert;
}
