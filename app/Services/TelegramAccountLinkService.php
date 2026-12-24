<?php

namespace App\Services;

use App\Models\TelegramAccount;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TelegramAccountLinkService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function requestLink(User $user, string $telegramUserId, ?string $username = null): TelegramAccount
    {
        if (! $user->is_active) {
            throw new AuthorizationException('Chỉ nhân viên đang hoạt động mới được liên kết Telegram.');
        }

        if (TelegramAccount::query()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'telegram_user_id' => ['Tài khoản nhân viên đã có yêu cầu hoặc liên kết Telegram.'],
            ]);
        }

        if (TelegramAccount::query()->where('telegram_user_id', $telegramUserId)->exists()) {
            throw ValidationException::withMessages([
                'telegram_user_id' => ['Telegram user ID này đã được yêu cầu hoặc liên kết với nhân viên khác.'],
            ]);
        }

        try {
            return DB::transaction(function () use ($user, $telegramUserId, $username): TelegramAccount {
                $account = TelegramAccount::query()->create([
                    'user_id' => $user->id,
                    'telegram_user_id' => $telegramUserId,
                    'username' => $username,
                    'is_verified' => false,
                    'linked_at' => null,
                ]);

                $this->auditLogger->record($user, $account, 'telegram.account_link_requested', null, [
                    'telegram_account_id' => $account->id,
                    'verified' => false,
                ]);

                return $account;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'telegram_user_id' => ['Tài khoản nhân viên hoặc Telegram user ID đã có yêu cầu liên kết.'],
            ]);
        }
    }

    public function approve(User $approver, TelegramAccount $account): TelegramAccount
    {
        if (! $approver->hasPermission('employee.update')) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($approver, $account): TelegramAccount {
            $lockedAccount = TelegramAccount::query()->lockForUpdate()->findOrFail($account->id);
            $user = User::query()->lockForUpdate()->findOrFail($lockedAccount->user_id);

            if (! $user->is_active) {
                throw ValidationException::withMessages([
                    'user' => ['Không thể duyệt liên kết cho nhân viên đã bị vô hiệu hóa.'],
                ]);
            }

            if ($lockedAccount->is_verified) {
                throw ValidationException::withMessages([
                    'telegram_account' => ['Yêu cầu liên kết này đã được duyệt.'],
                ]);
            }

            $lockedAccount->forceFill([
                'is_verified' => true,
                'linked_at' => now(),
            ])->save();
            $this->auditLogger->record($approver, $lockedAccount, 'telegram.account_link_approved', null, [
                'telegram_account_id' => $lockedAccount->id,
                'user_id' => $user->id,
                'verified' => true,
            ]);

            return $lockedAccount->refresh()->load('user:id,name,email,is_active');
        });
    }
}
