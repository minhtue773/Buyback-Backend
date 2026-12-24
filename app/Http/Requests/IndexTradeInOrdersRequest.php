<?php

namespace App\Http\Requests;

use App\Enums\TradeInOrderStatus;
use App\Models\TradeInOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexTradeInOrdersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', TradeInOrder::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(TradeInOrderStatus::class)],
            'search' => ['sometimes', 'string', 'max:255'],
            'employee' => ['sometimes', 'string', 'max:255'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
