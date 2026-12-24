<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $role = $this->whenLoaded('role');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'role' => $role ? [
                'name' => $role->name,
                'label' => $role->label,
            ] : null,
            'permissions' => $role && $role->relationLoaded('permissions')
                ? $role->permissions->pluck('name')->values()
                : [],
            'telegram' => $this->whenLoaded('telegramAccount', fn () => [
                'linked' => (bool) ($this->telegramAccount?->is_verified && $this->telegramAccount?->linked_at),
                'pending' => (bool) ($this->telegramAccount && ! $this->telegramAccount->is_verified),
                'username' => $this->telegramAccount?->username,
                'linked_at' => $this->telegramAccount?->is_verified ? $this->telegramAccount->linked_at?->toISOString() : null,
            ]),
        ];
    }
}
