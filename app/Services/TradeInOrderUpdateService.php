<?php

namespace App\Services;

use App\Events\TradeInOrderChanged;
use App\Models\TradeInOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TradeInOrderUpdateService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /** @param array<string, mixed> $attributes */
    public function update(User $actor, TradeInOrder $order, array $attributes): TradeInOrder
    {
        return DB::transaction(function () use ($actor, $order, $attributes): TradeInOrder {
            $lockedOrder = TradeInOrder::query()->lockForUpdate()->findOrFail($order->id);
            Gate::forUser($actor)->authorize('update', $lockedOrder);

            $changedFields = array_keys($attributes);

            $lockedOrder->fill($attributes);
            $lockedOrder->save();
            $this->auditLogger->record($actor, $lockedOrder, 'trade_in.updated', null, [
                'changed_fields' => $changedFields,
            ]);
            event(new TradeInOrderChanged($lockedOrder->id));

            return $lockedOrder->refresh();
        });
    }
}
