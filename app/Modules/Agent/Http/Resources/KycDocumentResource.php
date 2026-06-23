<?php

namespace App\Modules\Agent\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * KycDocumentResource — Shapes a KYC document for API responses.
 *
 * file_path is intentionally excluded (it's in $hidden on the model).
 * Exposes document_type, size, and mime_type for UI display purposes.
 */
class KycDocumentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'document_type' => $this->document_type,
            'mime_type'     => $this->mime_type,
            'file_size'     => $this->file_size,
            'file_size_fmt' => $this->humanFileSize(),
            'uploaded_at'   => $this->uploaded_at?->toIso8601String(),
        ];
    }
}
