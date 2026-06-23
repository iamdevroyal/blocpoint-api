<?php

namespace App\Modules\Agent\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\KycCase;
use App\Modules\Agent\Models\KycDocument;
use App\Modules\Agent\Models\Tier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * KycService — KYC case management service.
 *
 * Handles KYC case submission, document upload, and admin review (approve/reject).
 * Events dispatched here drive tier upgrades and agent notifications.
 */
class KycService
{
    /**
     * Submit a new KYC case for tier upgrade.
     *
     * Validates there is no existing pending case for the same tier.
     * Creates the case and uploads all provided documents atomically.
     * Dispatches `KycSubmitted` event after commit.
     *
     * @param  Agent   $agent
     * @param  string  $targetTierId
     * @param  array<string, UploadedFile>  $documents  Keyed by document_type
     * @return KycCase
     *
     * @throws ValidationException If a pending case already exists for this target tier
     */
    public function submitCase(Agent $agent, string $targetTierId, array $documents): KycCase
    {
        // Guard: no duplicate pending case for the same target tier
        $existing = KycCase::where('agent_id', $agent->id)
            ->where('target_tier_id', $targetTierId)
            ->where('status', 'pending')
            ->exists();

        if ($existing) {
            throw ValidationException::withMessages([
                'target_tier_id' => ['A pending KYC case for this tier already exists.'],
            ]);
        }

        $case = DB::connection('core')->transaction(function () use ($agent, $targetTierId, $documents) {
            $case = KycCase::create([
                'agent_id'       => $agent->id,
                'target_tier_id' => $targetTierId,
                'status'         => 'pending',
                'submitted_at'   => now(),
            ]);

            foreach ($documents as $type => $file) {
                $this->uploadDocument($case, $type, $file);
            }

            return $case->load('documents');
        });

        // Dispatch event after DB commit so listeners have a consistent snapshot
        event(new \App\Modules\Agent\Events\KycSubmitted($agent, $case));

        return $case;
    }

    /**
     * Retrieve a single KYC case by ID.
     *
     * @param  string  $caseId
     * @return KycCase
     */
    public function getCase(string $caseId): KycCase
    {
        return KycCase::with(['agent', 'targetTier', 'documents'])
            ->findOrFail($caseId);
    }

    /**
     * Get all KYC cases submitted by a specific agent.
     *
     * @param  string  $agentId
     * @return Collection<int, KycCase>
     */
    public function getCasesForAgent(string $agentId): Collection
    {
        return KycCase::where('agent_id', $agentId)
            ->with(['targetTier', 'documents'])
            ->latest()
            ->get();
    }

    /**
     * Approve a KYC case and upgrade the agent to the target tier.
     *
     * Sets case status to 'approved', upgrades the agent's tier via a DB transaction,
     * then dispatches `KycApproved` and `TierUpgraded` events.
     *
     * @param  KycCase  $case
     * @param  string   $reviewerId   AdminUser UUID
     * @return KycCase
     *
     * @throws \RuntimeException If the case is not in pending state
     */
    public function approve(KycCase $case, string $reviewerId): KycCase
    {
        if (!$case->isPending()) {
            throw new \RuntimeException("Cannot approve a KYC case that is not pending. Current status: {$case->status}");
        }

        $agent   = $case->agent;
        $oldTier = $agent->tier;
        $newTier = $case->targetTier;

        DB::connection('core')->transaction(function () use ($case, $agent, $newTier, $reviewerId) {
            $case->update([
                'status'      => 'approved',
                'reviewed_at' => now(),
                'reviewed_by' => $reviewerId,
            ]);

            $agent->update(['tier_id' => $newTier->id]);
        });

        $case->refresh();

        event(new \App\Modules\Agent\Events\KycApproved($agent->fresh(), $case));
        event(new \App\Modules\Agent\Events\TierUpgraded($agent->fresh(), $oldTier, $newTier));

        return $case;
    }

    /**
     * Reject a KYC case with a reason.
     *
     * Sets case status to 'rejected' and dispatches `KycRejected` event.
     *
     * @param  KycCase  $case
     * @param  string   $reviewerId   AdminUser UUID
     * @param  string   $reason       Human-readable rejection reason
     * @return KycCase
     *
     * @throws \RuntimeException If the case is not in pending state
     */
    public function reject(KycCase $case, string $reviewerId, string $reason): KycCase
    {
        if (!$case->isPending()) {
            throw new \RuntimeException("Cannot reject a KYC case that is not pending. Current status: {$case->status}");
        }

        $case->update([
            'status'           => 'rejected',
            'reviewed_at'      => now(),
            'reviewed_by'      => $reviewerId,
            'rejection_reason' => $reason,
        ]);

        event(new \App\Modules\Agent\Events\KycRejected($case->agent, $case, $reason));

        return $case->refresh();
    }

    /**
     * Get all available tiers for upgrade display.
     *
     * @return Collection<int, Tier>
     */
    public function getAvailableTiers(): Collection
    {
        return Tier::orderBy('level')->get();
    }

    /**
     * Upload a KYC document file to storage and persist the record.
     *
     * Files are stored under `kyc/{agent_id}/{case_id}/{type}_{original_name}`.
     * The raw file path is never returned via API responses (see KycDocument.$hidden).
     *
     * @param  KycCase       $case
     * @param  string        $type  Document type key: passport|nin|bvn_slip|utility_bill|cac
     * @param  UploadedFile  $file
     * @return KycDocument
     */
    protected function uploadDocument(KycCase $case, string $type, UploadedFile $file): KycDocument
    {
        $directory = "kyc/{$case->agent_id}/{$case->id}";
        $filename  = "{$type}_{" . time() . "}_{$file->getClientOriginalName()}";
        $path      = Storage::putFileAs($directory, $file, $filename);

        return $case->documents()->create([
            'document_type' => $type,
            'file_path'     => $path,
            'file_size'     => $file->getSize(),
            'mime_type'     => $file->getMimeType(),
            'uploaded_at'   => now(),
        ]);
    }
}
