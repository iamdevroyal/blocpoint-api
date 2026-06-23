<?php

namespace App\Modules\Agent\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * SubmitKycRequest — Validates a KYC tier upgrade submission.
 *
 * Ensures:
 *  - target_tier_id is a valid tier UUID
 *  - At least one document is provided
 *  - Each document is a valid image or PDF under 5 MB
 */
class SubmitKycRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Any authenticated agent may submit a KYC case.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'target_tier_id'    => 'required|uuid|exists:core.tiers,id',
            'documents'         => 'required|array|min:1|max:5',
            'documents.*'       => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ];
    }

    /**
     * Get human-readable error messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_tier_id.required' => 'A target tier must be specified.',
            'target_tier_id.exists'   => 'The selected tier does not exist.',
            'documents.required'      => 'At least one document must be uploaded.',
            'documents.min'           => 'At least one document must be uploaded.',
            'documents.max'           => 'A maximum of 5 documents can be uploaded per case.',
            'documents.*.mimes'       => 'Documents must be JPG, PNG, or PDF files.',
            'documents.*.max'         => 'Each document must be under 5 MB.',
        ];
    }
}
