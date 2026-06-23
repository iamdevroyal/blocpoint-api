<?php

namespace App\Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuickLoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * PHP validators run top to bottom, so device_id is checked first —
     * if the device is unknown, PIN verification is never attempted.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'device_id' => ['required', 'string', 'min:10'],
            'pin'       => ['required', 'string', 'size:4', 'regex:/^\d{4}$/'],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pin.size'  => 'PIN must be exactly 4 digits.',
            'pin.regex' => 'PIN must contain only digits.',
        ];
    }

    /**
     * Handle a failed validation attempt.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        \Illuminate\Support\Facades\Log::error('QuickLogin Validation Failed - 422 Details', [
            'errors' => $validator->errors()->toArray(),
            'input' => $this->all(),
            'headers' => $this->headers->all(),
        ]);

        parent::failedValidation($validator);
    }
}
