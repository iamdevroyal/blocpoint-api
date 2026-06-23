<?php

namespace App\Modules\Agent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * KycDocument Eloquent Model
 *
 * Represents an individual document file uploaded as part of a KYC case.
 *
 * @property string              $id
 * @property string              $kyc_case_id
 * @property string              $document_type   passport|nin|bvn_slip|utility_bill|cac
 * @property string              $file_path        Internal storage path — not exposed via API
 * @property int                 $file_size        In bytes
 * @property string              $mime_type
 * @property \Carbon\Carbon      $uploaded_at
 */
class KycDocument extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'core';
    protected $table      = 'kyc_documents';

    protected $fillable = [
        'kyc_case_id',
        'document_type',
        'file_path',
        'file_size',
        'mime_type',
        'uploaded_at',
    ];

    protected $hidden = [
        'file_path', // Never expose raw storage paths in API responses
    ];

    protected $casts = [
        'uploaded_at' => 'datetime',
        'file_size'   => 'integer',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * Get the KYC case that this document belongs to.
     *
     * @return BelongsTo
     */
    public function kycCase(): BelongsTo
    {
        return $this->belongsTo(KycCase::class);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Generate a temporary signed URL for the document.
     *
     * Used by admin reviewers to securely view uploaded KYC documents.
     * The URL expires after 15 minutes.
     *
     * @param  int  $expiresInMinutes
     * @return string
     */
    public function signedUrl(int $expiresInMinutes = 15): string
    {
        return Storage::temporaryUrl(
            $this->file_path,
            now()->addMinutes($expiresInMinutes)
        );
    }

    /**
     * Return the file size in a human-readable format.
     *
     * @return string  e.g. "1.2 MB"
     */
    public function humanFileSize(): string
    {
        $bytes = $this->file_size;
        if ($bytes < 1024) {
            return "{$bytes} B";
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return round($bytes / 1048576, 1) . ' MB';
    }
}
