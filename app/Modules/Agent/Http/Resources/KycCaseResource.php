<?php

namespace App\Modules\Agent\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * KycCaseResource — Shapes a KYC case for API responses.
 *
 * Includes nested target tier and documents (when loaded).
 * The rejection_reason is only included for rejected cases.
 */
class KycCaseResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'status'          => $this->status,
            'target_tier'     => new TierResource($this->whenLoaded('targetTier')),
            'documents'       => KycDocumentResource::collection($this->whenLoaded('documents')),
            'submitted_at'    => $this->submitted_at?->toIso8601String(),
            'reviewed_at'     => $this->reviewed_at?->toIso8601String(),
            // Only include rejection_reason when the case was actually rejected
            'rejection_reason' => $this->when(
                $this->status === 'rejected',
                $this->rejection_reason
            ),
        ];
    }
}
