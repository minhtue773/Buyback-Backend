<?php

namespace App\Models;

use Database\Factories\TradeInPriceSupportLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'supported_by', 'quoted_price', 'supported_price', 'support_note', 'supported_at'])]
class TradeInPriceSupportLog extends Model
{
    /** @use HasFactory<TradeInPriceSupportLogFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'quoted_price' => 'integer',
            'supported_price' => 'integer',
            'supported_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TradeInOrder::class, 'order_id');
    }

    public function supporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supported_by');
    }
}
