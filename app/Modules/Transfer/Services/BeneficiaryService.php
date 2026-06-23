<?php

namespace App\Modules\Transfer\Services;

use App\Modules\Transfer\Events\BeneficiaryAdded;
use App\Modules\Transfer\Models\Beneficiary;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Manages beneficiary CRUD and favorite marking.
 */
class BeneficiaryService
{
    /**
     * List all beneficiaries for an agent, favorites first.
     *
     * @param  string $agentId
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function listForAgent(string $agentId, int $perPage = 20): LengthAwarePaginator
    {
        return Beneficiary::where('agent_id', $agentId)
            ->orderByDesc('is_favorite')
            ->orderBy('account_name')
            ->paginate($perPage);
    }

    /**
     * Save a new beneficiary for the agent.
     *
     * @param  string $agentId
     * @param  array  $data  ['bank_code', 'bank_name', 'account_number', 'account_name', 'nickname?']
     * @return Beneficiary
     */
    public function create(string $agentId, array $data): Beneficiary
    {
        $beneficiary = Beneficiary::create([
            'agent_id'       => $agentId,
            'bank_code'      => $data['bank_code'],
            'bank_name'      => $data['bank_name'],
            'account_number' => $data['account_number'],
            'account_name'   => $data['account_name'],
            'nickname'       => $data['nickname'] ?? null,
            'is_favorite'    => false,
        ]);

        event(new BeneficiaryAdded($beneficiary));

        return $beneficiary;
    }

    /**
     * Delete a beneficiary.
     *
     * @param  string $agentId
     * @param  string $beneficiaryId
     * @return void
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function delete(string $agentId, string $beneficiaryId): void
    {
        $beneficiary = Beneficiary::where('agent_id', $agentId)->findOrFail($beneficiaryId);
        $beneficiary->delete();
    }

    /**
     * Toggle a beneficiary as favorite / unfavorite.
     *
     * @param  string $agentId
     * @param  string $beneficiaryId
     * @return Beneficiary
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function toggleFavorite(string $agentId, string $beneficiaryId): Beneficiary
    {
        $beneficiary = Beneficiary::where('agent_id', $agentId)->findOrFail($beneficiaryId);
        $beneficiary->update(['is_favorite' => !$beneficiary->is_favorite]);
        return $beneficiary->fresh();
    }

    /**
     * Find or create a beneficiary from transfer data.
     *
     * @param  string $agentId
     * @param  array  $data
     * @return Beneficiary
     */
    public function findOrCreate(string $agentId, array $data): Beneficiary
    {
        return Beneficiary::firstOrCreate(
            [
                'agent_id'       => $agentId,
                'bank_code'      => $data['bank_code'],
                'account_number' => $data['account_number'],
            ],
            [
                'bank_name'    => $data['bank_name'],
                'account_name' => $data['account_name'],
                'nickname'     => $data['nickname'] ?? null,
            ]
        );
    }
}
