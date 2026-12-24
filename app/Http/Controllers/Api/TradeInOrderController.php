<?php

namespace App\Http\Controllers\Api;

use App\Enums\CustomerResponse;
use App\Enums\TradeInOrderStatus;
use App\Exceptions\IdempotencyKeyConflictException;
use App\Exceptions\InvalidPkdDeviceSelectionException;
use App\Exceptions\PkdMockDataUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelTradeInOrderRequest;
use App\Http\Requests\CompleteTradeInOrderRequest;
use App\Http\Requests\CustomerResponseRequest;
use App\Http\Requests\IndexTradeInOrdersRequest;
use App\Http\Requests\StoreTradeInOrderRequest;
use App\Http\Requests\SupportTradeInPriceRequest;
use App\Http\Requests\UpdateTradeInOrderRequest;
use App\Http\Resources\TradeInOrderResource;
use App\Http\Resources\TradeInPriceSupportLogResource;
use App\Http\Resources\TradeInStatusLogResource;
use App\Models\TradeInOrder;
use App\Services\TradeInOrderService;
use App\Services\TradeInOrderUpdateService;
use App\Services\TradeInPriceSupportService;
use App\Services\TradeInStatusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TradeInOrderController extends Controller
{
    public function __construct(
        private readonly TradeInOrderService $orders,
        private readonly TradeInOrderUpdateService $updates,
        private readonly TradeInPriceSupportService $priceSupport,
        private readonly TradeInStatusService $statuses,
    ) {}

    public function index(IndexTradeInOrdersRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $orders = TradeInOrder::query()
            ->visibleTo($request->user())
            ->with(['creator:id,name', 'assignee:id,name', 'supporter:id,name'])
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['from']), fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->when(isset($filters['employee']), function (Builder $query) use ($filters): void {
                $term = '%'.addcslashes($filters['employee'], '%_\\').'%';
                $query->where(function (Builder $employees) use ($term): void {
                    $employees->whereHas('creator', fn (Builder $users) => $users->where('name', 'like', $term))
                        ->orWhereHas('assignee', fn (Builder $users) => $users->where('name', 'like', $term));
                });
            })
            ->when(isset($filters['search']), function (Builder $query) use ($filters): void {
                $term = '%'.addcslashes($filters['search'], '%_\\').'%';
                $query->where(function (Builder $search) use ($term): void {
                    $search->where('order_code', 'like', $term)
                        ->orWhere('customer_name', 'like', $term)
                        ->orWhere('customer_phone', 'like', $term)
                        ->orWhere('device_name', 'like', $term)
                        ->orWhere('imei', 'like', $term);
                });
            })
            ->latest('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return TradeInOrderResource::collection($orders);
    }

    public function summary(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', TradeInOrder::class);

        $counts = TradeInOrder::query()
            ->visibleTo($request->user())
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $recent = TradeInOrder::query()
            ->visibleTo($request->user())
            ->with(['creator:id,name', 'assignee:id,name', 'supporter:id,name'])
            ->latest('id')
            ->limit(6)
            ->get();

        return response()->json([
            'data' => [
                'total' => (int) $counts->sum(),
                'counts' => collect(TradeInOrderStatus::cases())
                    ->mapWithKeys(fn (TradeInOrderStatus $status) => [$status->value => (int) ($counts[$status->value] ?? 0)]),
                'recent' => $recent->map(fn (TradeInOrder $order) => TradeInOrderResource::make($order)->resolve($request))->values(),
            ],
        ]);
    }

    public function store(StoreTradeInOrderRequest $request): JsonResponse
    {
        try {
            $order = $this->orders->create($request->user(), $request->validated());
        } catch (InvalidPkdDeviceSelectionException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (PkdMockDataUnavailableException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        } catch (IdempotencyKeyConflictException) {
            return response()->json(['message' => 'Idempotency key đã được dùng cho dữ liệu đơn khác.'], 409);
        }

        $order->load(['creator:id,name', 'assignee:id,name', 'supporter:id,name', 'photos']);

        return TradeInOrderResource::make($order)->response()->setStatusCode(201);
    }

    public function show(TradeInOrder $tradeInOrder): TradeInOrderResource
    {
        Gate::authorize('view', $tradeInOrder);
        $tradeInOrder->load([
            'creator:id,name', 'assignee:id,name', 'supporter:id,name',
            'priceSupportLogs' => fn ($query) => $query->latest('supported_at'),
            'priceSupportLogs.supporter:id,name',
            'statusLogs' => fn ($query) => $query->latest('created_at'),
            'statusLogs.actor:id,name',
            'photos',
        ]);

        return TradeInOrderResource::make($tradeInOrder);
    }

    public function update(UpdateTradeInOrderRequest $request, TradeInOrder $tradeInOrder): TradeInOrderResource
    {
        return TradeInOrderResource::make($this->updates->update(
            $request->user(),
            $tradeInOrder,
            $request->validated(),
        )->load(['creator:id,name', 'assignee:id,name', 'supporter:id,name']));
    }

    public function support(SupportTradeInPriceRequest $request, TradeInOrder $tradeInOrder): TradeInOrderResource
    {
        $order = $this->priceSupport->support(
            $request->user(),
            $tradeInOrder,
            $request->integer('supported_price'),
            $request->input('support_note'),
        );

        return TradeInOrderResource::make($order->load(['creator:id,name', 'assignee:id,name', 'supporter:id,name']));
    }

    public function quoteCustomer(Request $request, TradeInOrder $tradeInOrder): TradeInOrderResource
    {
        return TradeInOrderResource::make($this->statuses
            ->markCustomerQuoted($request->user(), $tradeInOrder)
            ->load(['creator:id,name', 'assignee:id,name', 'supporter:id,name']));
    }

    public function customerResponse(CustomerResponseRequest $request, TradeInOrder $tradeInOrder): TradeInOrderResource
    {
        return TradeInOrderResource::make($this->statuses->updateCustomerResponse(
            $request->user(),
            $tradeInOrder,
            CustomerResponse::from($request->validated('response')),
            $request->validated('note'),
        )->load(['creator:id,name', 'assignee:id,name', 'supporter:id,name']));
    }

    public function cancel(CancelTradeInOrderRequest $request, TradeInOrder $tradeInOrder): TradeInOrderResource
    {
        return TradeInOrderResource::make($this->statuses->cancel(
            $request->user(),
            $tradeInOrder,
            $request->validated('reason'),
        )->load(['creator:id,name', 'assignee:id,name', 'supporter:id,name']));
    }

    public function complete(CompleteTradeInOrderRequest $request, TradeInOrder $tradeInOrder): TradeInOrderResource
    {
        return TradeInOrderResource::make($this->statuses->complete(
            $request->user(),
            $tradeInOrder,
            $request->integer('final_price'),
        )->load(['creator:id,name', 'assignee:id,name', 'supporter:id,name']));
    }

    public function priceSupportHistory(Request $request, TradeInOrder $tradeInOrder): AnonymousResourceCollection
    {
        Gate::authorize('view', $tradeInOrder);

        return TradeInPriceSupportLogResource::collection($tradeInOrder->priceSupportLogs()
            ->with('supporter:id,name')->latest('supported_at')->paginate(50));
    }

    public function statusHistory(Request $request, TradeInOrder $tradeInOrder): AnonymousResourceCollection
    {
        Gate::authorize('view', $tradeInOrder);

        return TradeInStatusLogResource::collection($tradeInOrder->statusLogs()
            ->with('actor:id,name')->latest()->paginate(50));
    }
}
