<?php

namespace App\Policies;

use App\Models\TradeInOrder;
use App\Models\User;

class TradeInOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('trade_in.view') || $user->hasPermission('trade_in.view_all');
    }

    public function view(User $user, TradeInOrder $order): bool
    {
        return $this->canAccessOrder($user, $order, 'trade_in.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('trade_in.create');
    }

    public function update(User $user, TradeInOrder $order): bool
    {
        return $this->canAccessOrder($user, $order, 'trade_in.update');
    }

    public function cancel(User $user, TradeInOrder $order): bool
    {
        return $this->canAccessOrder($user, $order, 'trade_in.cancel');
    }

    public function supportPrice(User $user, TradeInOrder $order): bool
    {
        return $this->canAccessOrder($user, $order, 'trade_in.support_price');
    }

    public function quoteCustomer(User $user, TradeInOrder $order): bool
    {
        return $this->canAccessOrder($user, $order, 'trade_in.quote_customer');
    }

    public function updateCustomerResponse(User $user, TradeInOrder $order): bool
    {
        return $this->canAccessOrder($user, $order, 'trade_in.update_customer_response');
    }

    public function complete(User $user, TradeInOrder $order): bool
    {
        return $this->canAccessOrder($user, $order, 'trade_in.complete');
    }

    public function delete(User $user, TradeInOrder $order): bool
    {
        return false;
    }

    public function restore(User $user, TradeInOrder $order): bool
    {
        return false;
    }

    public function forceDelete(User $user, TradeInOrder $order): bool
    {
        return false;
    }

    private function canAccessOrder(User $user, TradeInOrder $order, string $permission): bool
    {
        if (! $user->hasPermission($permission)) {
            return false;
        }

        return $user->hasPermission('trade_in.view_all')
            || $order->created_by === $user->id
            || $order->assigned_to === $user->id;
    }
}
