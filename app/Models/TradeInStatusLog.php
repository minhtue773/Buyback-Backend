<?php

namespace App\Models;

use App\Enums\TradeInOrderStatus;
use Database\Factories\TradeInStatusLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'actor_id', 'from_status', 'to_status', 'note', 'metadata'])]
class TradeInStatusLog extends Model
{
    /** @use HasFactory<TradeInStatusLogFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'from_status' => TradeInOrderStatus::class,
            'to_status' => TradeInOrderStatus::class,
            'metadata' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TradeInOrder::class, 'order_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
