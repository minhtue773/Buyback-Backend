<?php

namespace App\Http\Requests;

use App\Enums\CustomerResponse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerResponseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('updateCustomerResponse', $this->route('tradeInOrder')) ?? false;
    }

    public function rules(): array
    {
        return [
            'response' => ['required', Rule::enum(CustomerResponse::class)],
            'note' => ['nullable', 'string', 'max:1000'],
            'status' => ['prohibited'],
            'final_price' => ['prohibited'],
        ];
    }
}
