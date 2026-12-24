<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RequestTelegramLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return [
            'telegram_user_id' => ['required', 'string', 'regex:/^[1-9][0-9]{0,19}$/'],
            'username' => ['nullable', 'string', 'max:255'],
            'is_verified' => ['prohibited'],
            'linked_at' => ['prohibited'],
            'user_id' => ['prohibited'],
        ];
    }
}
