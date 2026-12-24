<?php

namespace App\Models;

use App\Enums\CustomerResponse;
use App\Enums\TradeInOrderStatus;
use Database\Factories\TradeInOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'order_code', 'created_by', 'assigned_to', 'customer_name', 'customer_phone',
    'pkd_device_id', 'pkd_variant_id', 'device_name', 'variant_name', 'storage', 'color',
    'imei', 'serial_number', 'device_snapshot', 'quoted_price', 'quote_snapshot', 'receipt_snapshot', 'quoted_at',
    'supported_price', 'supported_by', 'supported_at', 'support_note', 'customer_quoted_at',
    'customer_response', 'customer_response_note', 'customer_responded_at', 'final_price',
    'status', 'internal_note', 'cancellation_reason', 'completed_at', 'cancelled_at', 'idempotency_key',
])]
class TradeInOrder extends Model
{
    /** @use HasFactory<TradeInOrderFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'device_snapshot' => 'array',
            'quote_snapshot' => 'array',
            'receipt_snapshot' => 'array',
            'quoted_price' => 'integer',
            'supported_price' => 'integer',
            'final_price' => 'integer',
            'status' => TradeInOrderStatus::class,
            'customer_response' => CustomerResponse::class,
            'quoted_at' => 'datetime',
            'supported_at' => 'datetime',
            'customer_quoted_at' => 'datetime',
            'customer_responded_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function supporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supported_by');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(TradeInStatusLog::class, 'order_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(TradeInNote::class, 'order_id');
    }

    public function priceSupportLogs(): HasMany
    {
        return $this->hasMany(TradeInPriceSupportLog::class, 'order_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(TradeInOrderPhoto::class, 'order_id')->orderBy('position');
    }

    public function pendingTelegramActions(): HasMany
    {
        return $this->hasMany(TelegramPendingAction::class, 'order_id');
    }

    public function telegramCallbackLogs(): HasMany
    {
        return $this->hasMany(TelegramCallbackLog::class, 'order_id');
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'order_id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasPermission('trade_in.view_all')) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where('created_by', $user->id)
                ->orWhere('assigned_to', $user->id);
        });
    }
}
