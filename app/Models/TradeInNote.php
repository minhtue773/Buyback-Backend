<?php

namespace App\Models;

use Database\Factories\TradeInNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'user_id', 'body'])]
class TradeInNote extends Model
{
    /** @use HasFactory<TradeInNoteFactory> */
    use HasFactory;

    public function order(): BelongsTo
    {
        return $this->belongsTo(TradeInOrder::class, 'order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
