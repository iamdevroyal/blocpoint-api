<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agent\Models\Agent;
use App\Modules\Transaction\Models\Transaction;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdminController extends Controller
{
    use ApiResponse;

    /**
     * Get a high-level overview of system metrics.
     */
    public function dashboard(): JsonResponse
    {
        return $this->success([
            'total_agents' => Agent::on('admin')->count(),
            'total_transactions' => Transaction::on('admin')->count(),
            'system_status' => 'healthy',
            'pending_kyc' => 0, // Mocked
        ]);
    }
}
