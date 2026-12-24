<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateTradeInOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('tradeInOrder')) ?? false;
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'customer_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'imei' => ['sometimes', 'nullable', 'string', 'max:32'],
            'serial_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'internal_note' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'created_by' => ['prohibited'],
            'assigned_to' => ['prohibited'],
            'pkd_device_id' => ['prohibited'],
            'quoted_price' => ['prohibited'],
            'quote_snapshot' => ['prohibited'],
            'supported_price' => ['prohibited'],
            'supported_by' => ['prohibited'],
            'supported_at' => ['prohibited'],
            'support_note' => ['prohibited'],
            'final_price' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->safe()->except([
                'created_by', 'assigned_to', 'pkd_device_id', 'quoted_price', 'quote_snapshot',
                'supported_price', 'supported_by', 'supported_at', 'support_note', 'final_price', 'status',
            ]) === []) {
                $validator->errors()->add('data', 'Cần cung cấp ít nhất một trường được phép cập nhật.');
            }
        }];
    }
}
