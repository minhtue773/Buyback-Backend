<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

class TradeInOrderCreated
{
    use Dispatchable;

    public function __construct(public int $orderId) {}
}
