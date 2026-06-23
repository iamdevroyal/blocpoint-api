<?php

namespace App\Modules\Reporting\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AnalyticsService
{
    /**
     * Get high-level performance metrics for a specific agent.
     *
     * @param string $agentId
     * @param string|Carbon $startDate
     * @param string|Carbon $endDate
     * @return array
     */
    public function getAgentPerformance(string $agentId, $startDate, $endDate): array
    {
        // NOTE: While reporting is stored in the 'analytics' DB, 
        // raw transactional data is sourced from the 'core' connection.
        
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        $transactions = DB::connection('core')->table('transactions')
            ->where('agent_id', $agentId)
            ->whereBetween('created_at', [$start, $end]);

        return [
            'total_volume' => (clone $transactions)->where('status', 'completed')->sum('amount'),
            'total_count' => (clone $transactions)->count(),
            'successful_count' => (clone $transactions)->where('status', 'completed')->count(),
            'failed_count' => (clone $transactions)->where('status', 'failed')->count(),
            // Assuming fees/commissions are tracked in a `fees` column or related table. 
            // For now, calculating sum of fee column if it exists.
            'total_fees' => (clone $transactions)->where('status', 'completed')->sum('fee') ?? 0,
        ];
    }

    /**
     * Get system-wide volume and revenue metrics for admins.
     *
     * @param string|Carbon $startDate
     * @param string|Carbon $endDate
     * @return array
     */
    public function getSystemAnalytics($startDate, $endDate): array
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        $transactions = DB::connection('core')->table('transactions')
            ->whereBetween('created_at', [$start, $end]);

        return [
            'system_total_volume' => (clone $transactions)->where('status', 'completed')->sum('amount'),
            'system_total_count' => (clone $transactions)->count(),
            'active_agents_count' => (clone $transactions)->distinct('agent_id')->count('agent_id'),
            'system_total_revenue' => (clone $transactions)->where('status', 'completed')->sum('fee') ?? 0,
        ];
    }

    /**
     * Get raw rows for CSV export for a specific report type.
     *
     * @param string      $type       Report type: transactions|transfers|lending|gift_cards|stablecoins
     * @param array       $parameters Filter parameters (agent_id, status, min_amount, max_amount, etc.)
     * @param string|null $agentId    Optional agent scope (for agent-facing reports)
     * @param string|Carbon $startDate
     * @param string|Carbon $endDate
     * @return \Illuminate\Support\Collection
     */
    public function getExportData(string $type, array $parameters, ?string $agentId, $startDate, $endDate)
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        $status    = $parameters['status'] ?? null;
        $minAmount = $parameters['min_amount'] ?? null;
        $maxAmount = $parameters['max_amount'] ?? null;

        switch ($type) {
            case 'transfers':
                $query = DB::connection('core')->table('transfers as t')
                    ->join('transactions as trx', 'trx.id', '=', 't.transaction_id')
                    ->select(
                        't.id',
                        'trx.agent_id',
                        'trx.type',
                        'trx.amount',
                        'trx.fee',
                        'trx.status',
                        't.bank_code',
                        't.account_number',
                        'trx.reference',
                        'trx.created_at'
                    )
                    ->whereBetween('trx.created_at', [$start, $end]);

                if ($agentId) {
                    $query->where('trx.agent_id', $agentId);
                }

                if (!empty($status)) {
                    $query->where('trx.status', $status);
                }

                if ($minAmount !== null) {
                    $query->where('trx.amount', '>=', $minAmount);
                }

                if ($maxAmount !== null) {
                    $query->where('trx.amount', '<=', $maxAmount);
                }

                return $query->get();

            case 'lending':
                $query = DB::connection('core')->table('loans')
                    ->select(
                        'id',
                        'agent_id',
                        'amount',
                        'status',
                        'due_date',
                        'created_at'
                    )
                    ->whereBetween('created_at', [$start, $end]);

                if ($agentId) {
                    $query->where('agent_id', $agentId);
                }

                if (!empty($status)) {
                    $query->where('status', $status);
                }

                if ($minAmount !== null) {
                    $query->where('amount', '>=', $minAmount);
                }

                if ($maxAmount !== null) {
                    $query->where('amount', '<=', $maxAmount);
                }

                return $query->get();

            case 'gift_cards':
                $query = DB::connection('core')->table('gift_card_orders')
                    ->select(
                        'id',
                        'agent_id',
                        'gift_card_id',
                        'status',
                        'quantity',
                        'total_amount',
                        'created_at'
                    )
                    ->whereBetween('created_at', [$start, $end]);

                if ($agentId) {
                    $query->where('agent_id', $agentId);
                }

                if (!empty($status)) {
                    $query->where('status', $status);
                }

                if ($minAmount !== null) {
                    $query->where('total_amount', '>=', $minAmount);
                }

                if ($maxAmount !== null) {
                    $query->where('total_amount', '<=', $maxAmount);
                }

                return $query->get();

            case 'stablecoins':
                $query = DB::connection('core')->table('stablecoin_orders')
                    ->select(
                        'id',
                        'agent_id',
                        'asset_symbol',
                        'side',
                        'amount_fiat',
                        'amount_crypto',
                        'status',
                        'created_at'
                    )
                    ->whereBetween('created_at', [$start, $end]);

                if ($agentId) {
                    $query->where('agent_id', $agentId);
                }

                if (!empty($status)) {
                    $query->where('status', $status);
                }

                if ($minAmount !== null) {
                    $query->where('amount_fiat', '>=', $minAmount);
                }

                if ($maxAmount !== null) {
                    $query->where('amount_fiat', '<=', $maxAmount);
                }

                return $query->get();

            case 'transactions':
            default:
                $query = DB::connection('core')->table('transactions')
                    ->select('id', 'agent_id', 'type', 'amount', 'fee', 'status', 'reference', 'created_at')
                    ->whereBetween('created_at', [$start, $end]);

                if ($agentId) {
                    $query->where('agent_id', $agentId);
                }

                if (!empty($status)) {
                    $query->where('status', $status);
                }

                if ($minAmount !== null) {
                    $query->where('amount', '>=', $minAmount);
                }

                if ($maxAmount !== null) {
                    $query->where('amount', '<=', $maxAmount);
                }

                return $query->get();
        }
    }
}
