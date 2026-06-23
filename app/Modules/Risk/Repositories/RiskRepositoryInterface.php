<?php

namespace App\Modules\Risk\Repositories;

use App\Modules\Risk\Models\RiskRule;
use Illuminate\Support\Collection;

interface RiskRepositoryInterface
{
    public function getActiveRules(): Collection;
    public function findById(string $id): ?RiskRule;
    public function create(array $data): RiskRule;
    public function update(RiskRule $rule, array $data): RiskRule;
    public function delete(RiskRule $rule): void;
}
