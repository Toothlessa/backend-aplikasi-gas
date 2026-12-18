<?php

namespace App\Http\Resources\User;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'email' =>$this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'token' =>$this->whenNotNull($this->token),
            'token_expires_at' => $this->token_expires_at?->toIso8601String(),
            'expiresIn' => (int) ceil(((int) config('auth.token_ttl_hours', 24)) / 24),
        ];
    }

}
