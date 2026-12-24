<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SupportTradeInPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('supportPrice', $this->route('tradeInOrder')) ?? false;
    }

    public function rules(): array
    {
        return [
            'supported_price' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'support_note' => ['nullable', 'string', 'max:1000'],
            'quoted_price' => ['prohibited'],
            'final_price' => ['prohibited'],
            'supported_by' => ['prohibited'],
            'supported_at' => ['prohibited'],
            'status' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }
}
