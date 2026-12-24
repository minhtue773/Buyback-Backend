<?php

namespace App\Models;

use Database\Factories\NotificationLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id', 'channel', 'notification_type', 'chat_id', 'message_id', 'message_kind', 'action_message_id', 'payload', 'status', 'attempts',
    'idempotency_key', 'error', 'sent_at',
    'edit_status', 'edit_attempts', 'edit_error', 'edited_at',
])]
class NotificationLog extends Model
{
    /** @use HasFactory<NotificationLogFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'message_id' => 'integer',
            'action_message_id' => 'integer',
            'payload' => 'array',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'edit_attempts' => 'integer',
            'edited_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TradeInOrder::class, 'order_id');
    }
}
