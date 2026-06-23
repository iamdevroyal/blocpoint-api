<?php

namespace App\Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SystemConfigResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'key'         => $this->key,
            // Redact encrypted values — never expose raw ciphertext or decrypted secrets
            'value'       => $this->is_encrypted ? '[ENCRYPTED]' : $this->typedValue(),
            'type'        => $this->type,
            'description' => $this->description,
            'is_encrypted'=> $this->is_encrypted,
            'updated_by'  => $this->whenLoaded('updatedBy', fn () => [
                'id'   => $this->updatedBy->id,
                'name' => $this->updatedBy->name,
            ]),
            'updated_at'  => $this->updated_at->toIso8601String(),
        ];
    }
}
