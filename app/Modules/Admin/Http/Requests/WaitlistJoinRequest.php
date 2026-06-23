<?php

namespace App\Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WaitlistJoinRequest extends FormRequest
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
     */
    public function rules(): array
    {
        return [
            'email'     => ['required', 'email', 'unique:admin.waitlist,email'],
            'full_name' => ['nullable', 'string', 'max:255'],
            'platform'  => ['nullable', 'string', 'in:ios,android,web'],
            'role'      => ['nullable', 'string', 'in:agent,user'],
        ];
    }

    /**
     * Custom messages for validation errors.
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'You are already on the waitlist! We will notify you soon.',
        ];
    }
}
