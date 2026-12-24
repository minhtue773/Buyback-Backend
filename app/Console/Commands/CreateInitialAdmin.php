<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('mtbuyback:create-admin')]
#[Description('Create the first MTBUYBACK administrator using secure interactive prompts')]
class CreateInitialAdmin extends Command
{
    public function handle(): int
    {
        $name = trim((string) $this->ask('Tên quản trị viên'));
        $email = Str::lower(trim((string) $this->ask('Email')));
        $password = (string) $this->secret('Mật khẩu (tối thiểu 12 ký tự)');
        $passwordConfirmation = (string) $this->secret('Nhập lại mật khẩu');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $created = DB::transaction(function () use ($name, $email, $password): bool {
            $adminRole = Role::query()
                ->where('name', 'admin')
                ->lockForUpdate()
                ->first();

            if (! $adminRole || User::query()->where('role_id', $adminRole->id)->exists()) {
                return false;
            }

            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);

            $user->role()->associate($adminRole);
            $user->save();

            return true;
        });

        if (! $created) {
            $this->error('Không thể tạo admin: hãy seed role trước và xác nhận chưa có tài khoản admin.');

            return self::FAILURE;
        }

        $this->info('Đã tạo tài khoản admin. Mật khẩu không được ghi vào terminal output.');

        return self::SUCCESS;
    }
}
