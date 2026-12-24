<?php

namespace App\Services;

use App\Enums\TradeInOrderStatus;
use App\Jobs\EditTelegramTradeInOrderMessage;
use App\Models\TradeInOrder;
use App\Models\TradeInPriceSupportLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TradeInPriceSupportService
{
    public function __construct(
        private readonly TradeInStatusService $tradeInStatusService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function support(
        User $actor,
        TradeInOrder $order,
        int $supportedPrice,
        ?string $note = null,
    ): TradeInOrder {
        $validated = Validator::make([
            'supported_price' => $supportedPrice,
            'support_note' => $note,
        ], [
            'supported_price' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'support_note' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($actor, $order, $validated): TradeInOrder {
            $lockedOrder = TradeInOrder::query()->lockForUpdate()->findOrFail($order->id);
            Gate::forUser($actor)->authorize('supportPrice', $lockedOrder);
            $previousSupportedPrice = $lockedOrder->supported_price;

            if (! in_array($lockedOrder->status, [
                TradeInOrderStatus::Pending,
                TradeInOrderStatus::PriceSupported,
                TradeInOrderStatus::WaitingCustomer,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Không thể hỗ trợ giá cho đơn ở trạng thái hiện tại.'],
                ]);
            }

            $supportedAt = now();
            $lockedOrder->supported_price = $validated['supported_price'];
            $lockedOrder->supported_by = $actor->id;
            $lockedOrder->supported_at = $supportedAt;
            $lockedOrder->support_note = $validated['support_note'] ?? null;
            $lockedOrder->save();

            TradeInPriceSupportLog::query()->create([
                'order_id' => $lockedOrder->id,
                'supported_by' => $actor->id,
                'quoted_price' => $lockedOrder->quoted_price,
                'supported_price' => $validated['supported_price'],
                'support_note' => $validated['support_note'] ?? null,
                'supported_at' => $supportedAt,
            ]);

            $supportedOrder = $this->tradeInStatusService->markPriceSupported($actor, $lockedOrder);
            $this->auditLogger->record($actor, $supportedOrder, 'trade_in.price_supported', [
                'supported_price' => $previousSupportedPrice,
            ], [
                'supported_price' => $supportedOrder->supported_price,
                'quoted_price' => $supportedOrder->quoted_price,
            ]);
            EditTelegramTradeInOrderMessage::dispatch($supportedOrder->id)->afterCommit();

            return $supportedOrder;
        });
    }
}
