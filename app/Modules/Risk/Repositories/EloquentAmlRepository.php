<?php

namespace App\Modules\Risk\Repositories;

use App\Modules\Risk\Models\AmlAlert;
use Illuminate\Pagination\LengthAwarePaginator;

class EloquentAmlRepository implements AmlRepositoryInterface
{
    public function create(array $data): AmlAlert
    {
        return AmlAlert::create($data);
    }

    public function findById(string $id): ?AmlAlert
    {
        return AmlAlert::find($id);
    }

    public function listForAgent(string $agentId, array $filters = []): LengthAwarePaginator
    {
        $query = AmlAlert::where('agent_id', $agentId);
        
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->latest()->paginate($filters['per_page'] ?? 15);
    }

    public function listAll(array $filters = []): LengthAwarePaginator
    {
        $query = AmlAlert::query();
        
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        
        if (isset($filters['severity'])) {
            $query->where('severity', $filters['severity']);
        }

        return $query->with('agent')->latest()->paginate($filters['per_page'] ?? 15);
    }

    public function updateStatus(AmlAlert $alert, string $status, ?string $notes = null, ?string $resolvedBy = null): AmlAlert
    {
        $alert->status = $status;
        
        if ($notes !== null) {
            $alert->resolution_notes = $notes;
        }
        
        if ($resolvedBy !== null) {
            $alert->resolved_by = $resolvedBy;
        }
        
        $alert->save();
        
        return $alert;
    }
}
