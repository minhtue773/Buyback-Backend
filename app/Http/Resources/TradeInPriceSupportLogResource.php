<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TradeInPriceSupportLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quoted_price' => $this->quoted_price,
            'supported_price' => $this->supported_price,
            'support_note' => $this->support_note,
            'supported_at' => $this->supported_at?->toISOString(),
            'supporter' => $this->whenLoaded('supporter', fn () => $this->supporter ? [
                'id' => $this->supporter->id,
                'name' => $this->supporter->name,
            ] : null),
        ];
    }
}
