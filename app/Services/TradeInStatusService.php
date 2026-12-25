<?php

namespace App\Services;

use App\Enums\CustomerResponse;
use App\Enums\TradeInOrderStatus;
use App\Events\TradeInOrderChanged;
use App\Models\TradeInOrder;
use App\Models\TradeInStatusLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TradeInStatusService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @var array<string, list<TradeInOrderStatus>>
     */
    private const ALLOWED_TRANSITIONS = [
        'pending' => [TradeInOrderStatus::PriceSupported, TradeInOrderStatus::Cancelled],
        'price_supported' => [TradeInOrderStatus::WaitingCustomer, TradeInOrderStatus::Cancelled],
        'waiting_customer' => [
            TradeInOrderStatus::PriceSupported,
            TradeInOrderStatus::CustomerAccepted,
            TradeInOrderStatus::CustomerRejected,
            TradeInOrderStatus::Cancelled,
        ],
        'customer_accepted' => [TradeInOrderStatus::Completed, TradeInOrderStatus::Cancelled],
        'customer_rejected' => [TradeInOrderStatus::Cancelled],
        'completed' => [],
        'cancelled' => [],
    ];

    public function markPriceSupported(User $actor, TradeInOrder $order): TradeInOrder
    {
        return DB::transaction(function () use ($actor, $order): TradeInOrder {
            $lockedOrder = $this->lockOrder($order);
            Gate::forUser($actor)->authorize('supportPrice', $lockedOrder);

            if ($lockedOrder->supported_price === null) {
                throw ValidationException::withMessages([
                    'supported_price' => ['Đơn cần có giá hỗ trợ trước khi chuyển trạng thái.'],
                ]);
            }

            $this->transitionTo($actor, $lockedOrder, TradeInOrderStatus::PriceSupported, 'Đã hỗ trợ giá');
            event(new TradeInOrderChanged($lockedOrder->id));

            return $lockedOrder->refresh();
        });
    }

    public function markCustomerQuoted(User $actor, TradeInOrder $order): TradeInOrder
    {
        return DB::transaction(function () use ($actor, $order): TradeInOrder {
            $lockedOrder = $this->lockOrder($order);
            Gate::forUser($actor)->authorize('quoteCustomer', $lockedOrder);

            if ($lockedOrder->supported_price === null
                || ! in_array($lockedOrder->status, [
                    TradeInOrderStatus::PriceSupported,
                    TradeInOrderStatus::WaitingCustomer,
                ], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Chỉ có thể báo giá khách sau khi đơn được hỗ trợ giá.'],
                ]);
            }

            $lockedOrder->customer_quoted_at = now();
            $lockedOrder->save();
            $this->transitionTo($actor, $lockedOrder, TradeInOrderStatus::WaitingCustomer, 'Đã báo giá khách hàng');
            $this->auditLogger->record($actor, $lockedOrder, 'trade_in.customer_quoted', null, [
                'status' => $lockedOrder->status->value,
                'customer_quoted_at' => $lockedOrder->customer_quoted_at?->toISOString(),
            ]);
            event(new TradeInOrderChanged($lockedOrder->id));

            return $lockedOrder->refresh();
        });
    }

    public function updateCustomerResponse(
        User $actor,
        TradeInOrder $order,
        CustomerResponse $response,
        ?string $note = null,
    ): TradeInOrder {
        $validated = Validator::make(['note' => $note], [
            'note' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($actor, $order, $response, $validated): TradeInOrder {
            $lockedOrder = $this->lockOrder($order);
            Gate::forUser($actor)->authorize('updateCustomerResponse', $lockedOrder);

            if ($lockedOrder->status !== TradeInOrderStatus::WaitingCustomer) {
                throw ValidationException::withMessages([
                    'status' => ['Đơn chưa ở trạng thái chờ phản hồi khách hàng.'],
                ]);
            }

            $oldResponse = $lockedOrder->customer_response?->value;
            $oldStatus = $lockedOrder->status->value;
            $lockedOrder->customer_response = $response;
            $lockedOrder->customer_response_note = $validated['note'] ?? null;
            $lockedOrder->customer_responded_at = now();
            $lockedOrder->save();

            $targetStatus = match ($response) {
                CustomerResponse::Accepted => TradeInOrderStatus::CustomerAccepted,
                CustomerResponse::Rejected => TradeInOrderStatus::CustomerRejected,
                CustomerResponse::Negotiating, CustomerResponse::NoResponse => TradeInOrderStatus::WaitingCustomer,
            };

            $this->transitionTo($actor, $lockedOrder, $targetStatus, 'Cập nhật phản hồi khách hàng');
            $this->auditLogger->record($actor, $lockedOrder, 'trade_in.customer_response_updated', [
                'response' => $oldResponse,
                'status' => $oldStatus,
            ], [
                'response' => $response->value,
                'status' => $lockedOrder->status->value,
            ]);
            event(new TradeInOrderChanged($lockedOrder->id));

            return $lockedOrder->refresh();
        });
    }

    public function cancel(User $actor, TradeInOrder $order, string $reason): TradeInOrder
    {
        $validated = Validator::make(['reason' => $reason], [
            'reason' => ['required', 'string', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($actor, $order, $validated): TradeInOrder {
            $lockedOrder = $this->lockOrder($order);
            Gate::forUser($actor)->authorize('cancel', $lockedOrder);
            $oldStatus = $lockedOrder->status->value;
            $lockedOrder->cancellation_reason = $validated['reason'];
            $lockedOrder->cancelled_at = now();
            $lockedOrder->save();
            $this->transitionTo($actor, $lockedOrder, TradeInOrderStatus::Cancelled, 'Hủy đơn thu mua');
            $this->auditLogger->record($actor, $lockedOrder, 'trade_in.cancelled', ['status' => $oldStatus], [
                'status' => $lockedOrder->status->value,
                'reason_recorded' => true,
            ]);
            event(new TradeInOrderChanged($lockedOrder->id));

            return $lockedOrder->refresh();
        });
    }

    public function complete(User $actor, TradeInOrder $order, int $finalPrice): TradeInOrder
    {
        $validated = Validator::make(['final_price' => $finalPrice], [
            'final_price' => ['required', 'integer', 'min:1'],
        ])->validate();

        return DB::transaction(function () use ($actor, $order, $validated): TradeInOrder {
            $lockedOrder = $this->lockOrder($order);
            Gate::forUser($actor)->authorize('complete', $lockedOrder);

            if ($lockedOrder->status !== TradeInOrderStatus::CustomerAccepted) {
                throw ValidationException::withMessages([
                    'status' => ['Chỉ hoàn tất đơn khi khách đã đồng ý.'],
                ]);
            }

            $oldStatus = $lockedOrder->status->value;
            $oldFinalPrice = $lockedOrder->final_price;
            $lockedOrder->final_price = $validated['final_price'];
            $lockedOrder->completed_at = now();
            $lockedOrder->save();
            $this->transitionTo($actor, $lockedOrder, TradeInOrderStatus::Completed, 'Hoàn tất thu mua');
            $this->auditLogger->record($actor, $lockedOrder, 'trade_in.completed', [
                'status' => $oldStatus,
                'final_price' => $oldFinalPrice,
            ], [
                'status' => $lockedOrder->status->value,
                'final_price' => $lockedOrder->final_price,
            ]);
            event(new TradeInOrderChanged($lockedOrder->id));

            return $lockedOrder->refresh();
        });
    }

    private function lockOrder(TradeInOrder $order): TradeInOrder
    {
        return TradeInOrder::query()->lockForUpdate()->findOrFail($order->id);
    }

    private function transitionTo(
        User $actor,
        TradeInOrder $order,
        TradeInOrderStatus $targetStatus,
        string $note,
    ): void {
        $currentStatus = $order->status;

        if ($currentStatus === $targetStatus) {
            return;
        }

        if (! in_array($targetStatus, self::ALLOWED_TRANSITIONS[$currentStatus->value] ?? [], true)) {
            throw ValidationException::withMessages([
                'status' => ['Không thể chuyển đơn từ trạng thái hiện tại sang trạng thái yêu cầu.'],
            ]);
        }

        $order->status = $targetStatus;
        $order->save();

        TradeInStatusLog::query()->create([
            'order_id' => $order->id,
            'actor_id' => $actor->id,
            'from_status' => $currentStatus->value,
            'to_status' => $targetStatus->value,
            'note' => $note,
        ]);
        $this->auditLogger->record($actor, $order, 'trade_in.status_changed',
            ['status' => $currentStatus->value], ['status' => $targetStatus->value]);
    }
}
