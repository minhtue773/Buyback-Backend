<?php

namespace App\Models;

use Database\Factories\TelegramPendingActionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id', 'telegram_user_id', 'chat_id', 'prompt_message_id', 'action', 'expires_at', 'consumed_at',
])]
class TelegramPendingAction extends Model
{
    /** @use HasFactory<TelegramPendingActionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'telegram_user_id' => 'string',
            'prompt_message_id' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TradeInOrder::class, 'order_id');
    }
}
