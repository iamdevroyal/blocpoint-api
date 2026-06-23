<?php

namespace App\Modules\Risk\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Risk\Events\HighRiskTransactionDetected;
use App\Modules\Risk\Repositories\RiskRepositoryInterface;
use App\Modules\Transaction\Models\Transaction;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;

class RiskService
{
    public function __construct(
        protected RiskRepositoryInterface $riskRepository
    ) {}

    /**
     * Calculate a fraud risk score for a transaction based on active rules.
     * 
     * Returns a score from 0 (Safe) to 100 (High Risk).
     */
    public function scoreTransaction(Agent $agent, float $amount, array $metadata = []): int
    {
        $score = 0;
        $triggeredRules = [];
        $rules = $this->riskRepository->getActiveRules();

        foreach ($rules as $rule) {
            if ($this->evaluateRule($rule->criteria, $agent, $amount, $metadata)) {
                $score += $rule->weight;
                $triggeredRules[] = $rule->name;
            }
        }

        // Cap at 100 maximum risk severity
        return min(100, $score);
    }

    /**
     * Helper to evaluate a specific rule criterion block against transaction details.
     *
     * Supported criteria keys (extensible via JSON column on RiskRule):
     *  - max_amount: float            → trigger if amount > max_amount
     *  - require_tier: int            → trigger if agent tier level < require_tier
     *  - suspicious_ip: string[]      → trigger if metadata.ip_address is in list
     *  - type: string                 → only apply rule when metadata.type matches
     *  - velocity_window_minutes: int → lookback window for velocity checks
     *  - velocity_max_txn_count: int  → max transactions in window (inclusive of current)
     *  - velocity_max_total_amount: float → max cumulative NGN amount in window (inclusive of current)
     */
    private function evaluateRule(array $criteria, Agent $agent, float $amount, array $metadata): bool
    {
        // If rule is scoped to a specific transaction type, ensure we only evaluate when it matches.
        if (isset($criteria['type'])) {
            $txType = $metadata['type'] ?? null;

            if ($txType !== $criteria['type']) {
                return false;
            }
        }

        // Simple amount / tier / IP criteria
        if (isset($criteria['max_amount']) && $amount > $criteria['max_amount']) {
            return true;
        }

        if (isset($criteria['require_tier']) && $agent->tier && $agent->tier->level < $criteria['require_tier']) {
            return true;
        }
        
        if (isset($criteria['suspicious_ip']) && isset($metadata['ip_address']) && in_array($metadata['ip_address'], $criteria['suspicious_ip'])) {
            return true;
        }

        // Per‑agent velocity checks (e.g. gift card abuse detection)
        if (isset($criteria['velocity_window_minutes'])) {
            $windowMinutes = (int) $criteria['velocity_window_minutes'];
            $since         = Carbon::now()->subMinutes($windowMinutes);

            $query = Transaction::on('core')
                ->where('agent_id', $agent->id)
                ->where('created_at', '>=', $since);

            // If the rule is scoped to a type, narrow the query
            if (isset($criteria['type'])) {
                $query->where('type', $criteria['type']);
            }

            $txnCount  = (int) $query->count();
            $totalNs   = (float) $query->sum('total_amount');

            // Include the in‑flight amount in velocity checks (conservative)
            if (isset($criteria['velocity_max_txn_count']) && $txnCount + 1 > (int) $criteria['velocity_max_txn_count']) {
                return true;
            }

            if (isset($criteria['velocity_max_total_amount']) && ($totalNs + $amount) > (float) $criteria['velocity_max_total_amount']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Evaluate transaction risk and dispatch alert if threshold exceeded.
     */
    public function evaluateAndAlert(string $transactionId, Agent $agent, float $amount, array $metadata = []): int
    {
        $score = $this->scoreTransaction($agent, $amount, $metadata);

        if ($score >= 60) {
            $reasons = ["Score calculated at: {$score}"];
            HighRiskTransactionDetected::dispatch($transactionId, $score, $reasons);
            Log::warning("High Risk Transaction Detected: {$transactionId} - Score: {$score}");
        }

        return $score;
    }
}
