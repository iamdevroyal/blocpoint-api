<?php

namespace App\Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'action'       => $this->action,
            'subject_type' => $this->subject_type,
            'subject_id'   => $this->subject_id,
            'old_values'   => $this->old_values,
            'new_values'   => $this->new_values,
            'ip'           => $this->ip,
            'actor'        => $this->whenLoaded('adminUser', fn () => [
                'id'    => $this->adminUser->id,
                'name'  => $this->adminUser->name,
                'email' => $this->adminUser->email,
            ]),
            'created_at'   => $this->created_at->toIso8601String(),
        ];
    }
}
