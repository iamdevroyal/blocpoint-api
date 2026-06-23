<?php

namespace App\Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'name'                => $this->name,
            'email'               => $this->email,
            'status'              => $this->status,
            'two_factor_enabled'  => $this->two_factor_enabled,
            'last_login_at'       => $this->last_login_at?->toIso8601String(),
            'last_login_ip'       => $this->last_login_ip,
            'roles'               => RoleResource::collection($this->whenLoaded('roles')),
            'created_at'          => $this->created_at->toIso8601String(),
        ];
    }
}
