<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateEmployeeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('employee.update') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->route('employee')?->id)],
            'password' => ['sometimes', 'required', 'string', 'min:12', 'confirmed'],
            'role_id' => ['sometimes', 'required', 'integer', Rule::exists('roles', 'id')],
            'is_active' => ['sometimes', 'boolean'],
            'email_verified_at' => ['prohibited'],
            'permissions' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $employee = $this->route('employee');
            $actor = $this->user();

            if (! $employee || ! $actor || $employee->id !== $actor->id) {
                return;
            }

            if ($this->exists('role_id')) {
                $validator->errors()->add('role_id', 'Không thể tự thay đổi vai trò tài khoản của bạn.');
            }

            if ($this->exists('is_active') && ! $this->boolean('is_active')) {
                $validator->errors()->add('is_active', 'Không thể tự vô hiệu hóa tài khoản của bạn.');
            }
        }];
    }
}
