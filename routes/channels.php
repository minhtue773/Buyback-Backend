<?php

use App\Models\TradeInOrder;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('trade-in-orders.{orderId}', function (User $user, int $orderId): bool {
    $order = TradeInOrder::query()->find($orderId);

    return $order !== null && $user->can('view', $order);
});
