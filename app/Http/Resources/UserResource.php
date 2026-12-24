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
        ];
    }
}
