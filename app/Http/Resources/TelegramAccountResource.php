<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TelegramAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'telegram_user_id' => $this->telegram_user_id,
            'username' => $this->username,
            'is_verified' => $this->is_verified,
            'linked_at' => $this->linked_at?->toISOString(),
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'is_active' => $this->user->is_active,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
