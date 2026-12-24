<?php

namespace App\Models;

use Database\Factories\TelegramCallbackLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'callback_query_id', 'telegram_user_id', 'chat_id', 'message_id', 'order_id', 'action', 'status', 'error',
])]
class TelegramCallbackLog extends Model
{
    /** @use HasFactory<TelegramCallbackLogFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'telegram_user_id' => 'string',
            'message_id' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TradeInOrder::class, 'order_id');
    }
}
