<?php

namespace App\Modules\Risk\Repositories;

use App\Modules\Risk\Models\FraudCase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class EloquentFraudRepository implements FraudRepositoryInterface
{
    public function create(array $data): FraudCase
    {
        if (!isset($data['case_number'])) {
            $data['case_number'] = 'FRD-' . date('Ymd') . '-' . strtoupper(Str::random(6));
        }
        
        return FraudCase::create($data);
    }

    public function findById(string $id): ?FraudCase
    {
        return FraudCase::find($id);
    }

    public function findByCaseNumber(string $caseNumber): ?FraudCase
    {
        return FraudCase::where('case_number', $caseNumber)->first();
    }

    public function listForAgent(string $agentId, array $filters = []): LengthAwarePaginator
    {
        $query = FraudCase::where('agent_id', $agentId);
        
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->latest()->paginate($filters['per_page'] ?? 15);
    }

    public function listAll(array $filters = []): LengthAwarePaginator
    {
        $query = FraudCase::query();
        
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        
        if (isset($filters['fraud_type'])) {
            $query->where('fraud_type', $filters['fraud_type']);
        }

        return $query->with('agent')->latest()->paginate($filters['per_page'] ?? 15);
    }

    public function updateStatus(FraudCase $case, string $status, ?array $evidence = null): FraudCase
    {
        $case->status = $status;
        
        if ($evidence !== null) {
            $existingEvidence = $case->evidence ?? [];
            $case->evidence = array_merge($existingEvidence, collect($evidence)->toArray());
        }
        
        $case->save();
        
        return $case;
    }
}
