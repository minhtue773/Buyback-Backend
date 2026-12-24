<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TradeInOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_code' => $this->order_code,
            'status' => $this->status->value,
            'customer' => [
                'name' => $this->customer_name,
                'phone' => $this->customer_phone,
            ],
            'device' => [
                'pkd_device_id' => $this->pkd_device_id,
                'name' => $this->device_name,
                'variant_name' => $this->variant_name,
                'storage' => $this->storage,
                'color' => $this->color,
                'imei' => $this->imei,
                'serial_number' => $this->serial_number,
                'snapshot' => $this->device_snapshot,
            ],
            'pricing' => [
                'quoted_price' => $this->quoted_price,
                'quoted_at' => $this->quoted_at?->toISOString(),
                'supported_price' => $this->supported_price,
                'support_note' => $this->support_note,
                'supported_at' => $this->supported_at?->toISOString(),
                'final_price' => $this->final_price,
            ],
            'receipt' => $this->receipt_snapshot,
            'photos' => $this->whenLoaded('photos', fn () => $this->photos->map(fn ($photo) => [
                'id' => $photo->id,
                'mime_type' => $photo->mime_type,
                'size' => $photo->size,
                'position' => $photo->position,
            ])->values()),
            'customer_follow_up' => [
                'quoted_at' => $this->customer_quoted_at?->toISOString(),
                'response' => $this->customer_response?->value,
                'response_note' => $this->customer_response_note,
                'responded_at' => $this->customer_responded_at?->toISOString(),
            ],
            'internal_note' => $this->internal_note,
            'cancellation_reason' => $this->cancellation_reason,
            'completed_at' => $this->completed_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
            ] : null),
            'supporter' => $this->whenLoaded('supporter', fn () => $this->supporter ? [
                'id' => $this->supporter->id,
                'name' => $this->supporter->name,
            ] : null),
            'price_support_history' => TradeInPriceSupportLogResource::collection($this->whenLoaded('priceSupportLogs')),
            'status_history' => TradeInStatusLogResource::collection($this->whenLoaded('statusLogs')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
