<?php

namespace App\Http\Requests;

use App\Models\TradeInOrder;
use Illuminate\Foundation\Http\FormRequest;

class StoreTradeInOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', TradeInOrder::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'pkd_device_id' => ['required', 'string', 'max:100'],
            'storage' => ['required', 'string', 'max:50'],
            'color' => ['required', 'string', 'max:100'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'imei' => ['nullable', 'string', 'max:32'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'internal_note' => ['nullable', 'string', 'max:10000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'receipt' => ['nullable', 'array'],
            'receipt.branch_name' => ['nullable', 'string', 'max:255'],
            'receipt.source_label' => ['required_with:receipt', 'string', 'max:100'],
            'receipt.price_label' => ['required_with:receipt', 'string', 'max:100'],
            'receipt.starting_price' => ['required_with:receipt', 'integer', 'min:0', 'max:1000000000000'],
            'receipt.rate' => ['required_with:receipt', 'numeric', 'min:0', 'max:1'],
            'receipt.rate_amount' => ['required_with:receipt', 'integer', 'min:0', 'max:1000000000000'],
            'receipt.deductions' => ['required_with:receipt', 'array', 'max:20'],
            'receipt.deductions.*.label' => ['required', 'string', 'max:100'],
            'receipt.deductions.*.amount' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            'receipt.battery' => ['nullable', 'integer', 'min:0', 'max:100'],
            'receipt.battery_upgrade_threshold' => ['required_with:receipt', 'integer', 'min:0', 'max:100'],
            'receipt.final_price' => ['required_with:receipt', 'integer', 'min:0', 'max:1000000000000'],
            'receipt.customer_note' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'employee_name' => ['prohibited'],
            'created_by' => ['prohibited'],
            'assigned_to' => ['prohibited'],
            'quoted_price' => ['prohibited'],
            'supported_price' => ['prohibited'],
            'supported_by' => ['prohibited'],
            'supported_at' => ['prohibited'],
            'support_note' => ['prohibited'],
            'final_price' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
