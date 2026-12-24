<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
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
            'name' => $this->name,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'role' => $this->whenLoaded('role', fn () => $this->role ? [
                'id' => $this->role->id,
                'name' => $this->role->name,
                'label' => $this->role->label,
            ] : null),
            'telegram' => $this->whenLoaded('telegramAccount', fn () => [
                'linked' => (bool) ($this->telegramAccount?->is_verified && $this->telegramAccount?->linked_at),
                'pending' => (bool) ($this->telegramAccount && ! $this->telegramAccount->is_verified),
                'username' => $this->telegramAccount?->is_verified ? $this->telegramAccount->username : null,
                'linked_at' => $this->telegramAccount?->is_verified ? $this->telegramAccount->linked_at?->toISOString() : null,
            ]),
            'last_login_at' => $this->last_login_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
