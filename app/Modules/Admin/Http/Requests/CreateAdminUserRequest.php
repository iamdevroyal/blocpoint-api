<?php

namespace App\Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateAdminUserRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'         => ['required', 'string', 'max:100'],
            'email'        => ['required', 'email', 'max:255'],
            'password'     => ['required', 'string', 'min:12', 'confirmed'],
            'role'         => ['nullable', 'string', 'in:super_admin,kyc_reviewer,risk_analyst,support,finance'],
            'allowed_ips'  => ['nullable', 'array'],
            'allowed_ips.*'=> ['ip'],
        ];
    }
}
