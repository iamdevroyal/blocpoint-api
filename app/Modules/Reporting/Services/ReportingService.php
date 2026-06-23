<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Transaction\Models\Transaction;
use Illuminate\Support\Facades\DB;

class ReportingService
{
    /**
     * Get transaction summary statistics for the analytics dashboard.
     */
    public function getTransactionStats(string $agentId): array
    {
        return Transaction::on('analytics')
            ->where('agent_id', $agentId)
            ->select('status', DB::raw('count(*) as count'), DB::raw('sum(amount) as total'))
            ->groupBy('status')
            ->get()
            ->toArray();
    }
}
