<?php

namespace App\Modules\VirtualCard\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validate a new Bridgecard cardholder KYC registration request.
 *
 * KYC strategy for Nigeria:
 *   Primary:  NIGERIAN_BVN_VERIFICATION (BVN + selfie image URL).
 *             BVN is mandatory for all methods.
 *   Fallback: NIGERIAN_NIN, NIGERIAN_DRIVERS_LICENSE, or NIGERIAN_INTERNATIONAL_PASSPORT
 *             (id_no + id_image + BVN + selfie_image)
 *
 * A selfie_image (external URL) is always required. The actual verification is
 * performed synchronously by Bridgecard — this endpoint may take up to 45 seconds.
 */
class RegisterCardholderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Address details
            'address'       => ['required', 'string', 'max:255'],
            'city'          => ['required', 'string', 'max:100'],
            'state'         => [
                'required',
                'string',
                'in:Abia,Abuja,Adamawa,Akwa Ibom,Anambra,Bauchi,Bayelsa,Benue,Borno,Cross River,Delta,Ebonyi,Edo,Ekiti,Enugu,FCT,Gombe,Imo,Jigawa,Kaduna,Kano,Katsina,Kebbi,Kogi,Kwara,Lagos,Nasarawa,Niger,Ogun,Ondo,Osun,Oyo,Plateau,Rivers,Sokoto,Taraba,Yobe,Zamfara',
            ],
            'postal_code'   => ['required', 'string', 'max:20'],
            'house_no'      => ['required', 'string', 'max:20'],

            // Identity method
            'id_type'       => [
                'required',
                'string',
                'in:NIGERIAN_BVN_VERIFICATION,NIGERIAN_NIN,NIGERIAN_DRIVERS_LICENSE,NIGERIAN_INTERNATIONAL_PASSPORT',
            ],

            // BVN is mandatory for all identity types (Bridgecard requirement)
            'bvn'           => ['required', 'string', 'digits:11'],

            // Selfie image — a publicly accessible URL to the agent's selfie photo
            'selfie_image'  => ['required', 'url', 'max:2000'],

            // Optional — only required for NIN, Drivers License, Passport
            'id_no'         => ['nullable', 'string', 'max:50'],
            'id_image'      => ['nullable', 'url', 'max:2000'],
            'back_id_image' => ['nullable', 'url', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'bvn.digits'             => 'BVN must be exactly 11 digits.',
            'id_type.in'             => 'Please select a valid identity verification type.',
            'selfie_image.url'       => 'Selfie image must be a valid public URL.',
            'id_image.url'           => 'ID image must be a valid public URL.',
        ];
    }

    /**
     * Add custom validation logic for id_type-specific required fields.
     *
     * @return array<string, mixed>
     */
    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($validator) {
            $idType = $this->input('id_type');

            // Non-BVN methods require id_no and id_image
            if (in_array($idType, ['NIGERIAN_NIN', 'NIGERIAN_DRIVERS_LICENSE', 'NIGERIAN_INTERNATIONAL_PASSPORT'], true)) {
                if (empty($this->input('id_no'))) {
                    $validator->errors()->add('id_no', 'ID number is required for the selected identity type.');
                }
                if (empty($this->input('id_image'))) {
                    $validator->errors()->add('id_image', 'ID image URL is required for the selected identity type.');
                }
            }
        });
    }
}
