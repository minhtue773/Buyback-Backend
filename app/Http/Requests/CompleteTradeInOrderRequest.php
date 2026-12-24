<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CompleteTradeInOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('complete', $this->route('tradeInOrder')) ?? false;
    }

    public function rules(): array
    {
        return [
            'final_price' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'status' => ['prohibited'],
            'supported_price' => ['prohibited'],
            'supported_by' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }
}
