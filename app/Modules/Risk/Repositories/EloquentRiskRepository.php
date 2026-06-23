<?php

namespace App\Modules\Risk\Repositories;

use App\Modules\Risk\Models\RiskRule;
use Illuminate\Support\Collection;

class EloquentRiskRepository implements RiskRepositoryInterface
{
    public function getActiveRules(): Collection
    {
        return RiskRule::where('is_active', true)->get();
    }

    public function findById(string $id): ?RiskRule
    {
        return RiskRule::find($id);
    }

    public function create(array $data): RiskRule
    {
        return RiskRule::create($data);
    }

    public function update(RiskRule $rule, array $data): RiskRule
    {
        $rule->update($data);
        return $rule;
    }

    public function delete(RiskRule $rule): void
    {
        $rule->delete();
    }
}
