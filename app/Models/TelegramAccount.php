<?php

namespace App\Models;

use Database\Factories\TelegramAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'telegram_user_id', 'username', 'is_verified', 'linked_at'])]
class TelegramAccount extends Model
{
    /** @use HasFactory<TelegramAccountFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'telegram_user_id' => 'string',
            'is_verified' => 'boolean',
            'linked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('is_verified', true);
    }

    public function isUsableForManagement(): bool
    {
        return $this->is_verified && $this->user?->is_active === true;
    }

    public function pendingActions(): HasMany
    {
        return $this->hasMany(TelegramPendingAction::class, 'telegram_user_id', 'telegram_user_id');
    }

    public function callbackLogs(): HasMany
    {
        return $this->hasMany(TelegramCallbackLog::class, 'telegram_user_id', 'telegram_user_id');
    }
}
