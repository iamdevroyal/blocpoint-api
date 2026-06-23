<?php

namespace App\Modules\Auth\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuthResource extends JsonResource
{
    /**
     * The token string issued for this session.
     *
     * @var string
     */
    protected string $token;

    /**
     * Token expiry timestamp.
     *
     * @var \Carbon\Carbon|null
     */
    protected $expiresAt;

    /**
     * @param  mixed   $resource   The Agent model
     * @param  string  $token
     * @param  mixed   $expiresAt
     */
    public function __construct($resource, string $token, $expiresAt = null)
    {
        parent::__construct($resource);
        $this->token     = $token;
        $this->expiresAt = $expiresAt;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token'      => $this->token,
            'expires_at' => $this->expiresAt?->toIso8601String(),
            'agent'      => [
                'id'            => $this->resource->id,
                'phone'         => $this->resource->phone,
                'status'        => $this->resource->status,
                'referral_code' => $this->resource->referral_code,
                'first_name' => $this->whenLoaded('profile', fn () => $this->resource->profile?->first_name),
                'last_name'  => $this->whenLoaded('profile', fn () => $this->resource->profile?->last_name),
                'full_name'  => $this->whenLoaded('profile', fn () => $this->resource->profile?->full_name),
                'tier'   => $this->whenLoaded('tier', fn () => [
                    'id'    => $this->resource->tier->id,
                    'name'  => $this->resource->tier->name,
                    'level' => $this->resource->tier->level,
                ]),
            ],
        ];
    }
}
