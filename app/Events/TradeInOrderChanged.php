<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;

class TradeInOrderChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use SerializesModels;

    public function __construct(public int $orderId) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("trade-in-orders.{$this->orderId}")];
    }

    public function broadcastAs(): string
    {
        return 'trade-in-order.changed';
    }

    /** @return array{order_id: int} */
    public function broadcastWith(): array
    {
        return ['order_id' => $this->orderId];
    }
}
