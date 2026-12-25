<?php

namespace App\Services;

use App\Enums\TradeInOrderStatus;
use App\Events\TradeInOrderChanged;
use App\Events\TradeInOrderCreated;
use App\Exceptions\IdempotencyKeyConflictException;
use App\Exceptions\InvalidPkdDeviceSelectionException;
use App\Exceptions\PkdMockDataUnavailableException;
use App\Models\TradeInOrder;
use App\Models\TradeInStatusLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TradeInOrderService
{
    public function __construct(
        private readonly PkdApiService $pkdApiService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws InvalidPkdDeviceSelectionException
     * @throws PkdMockDataUnavailableException
     */
    public function create(User $actor, array $attributes): TradeInOrder
    {
        if (! $actor->hasPermission('trade_in.create')) {
            throw new AuthorizationException;
        }

        $data = Validator::make($attributes, [
            'pkd_device_id' => ['required', 'string', 'max:100'],
            'storage' => ['required', 'string', 'max:50'],
            'color' => ['required', 'string', 'max:100'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'imei' => ['nullable', 'string', 'max:32'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'internal_note' => ['nullable', 'string', 'max:10000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'receipt' => ['nullable', 'array'],
            'receipt.branch_name' => ['nullable', 'string', 'max:255'],
            'receipt.source_label' => ['required_with:receipt', 'string', 'max:100'],
            'receipt.price_label' => ['required_with:receipt', 'string', 'max:100'],
            'receipt.starting_price' => ['required_with:receipt', 'integer', 'min:0', 'max:1000000000000'],
            'receipt.rate' => ['required_with:receipt', 'numeric', 'min:0', 'max:1'],
            'receipt.rate_amount' => ['required_with:receipt', 'integer', 'min:0', 'max:1000000000000'],
            'receipt.deductions' => ['required_with:receipt', 'array', 'max:20'],
            'receipt.deductions.*.label' => ['required', 'string', 'max:100'],
            'receipt.deductions.*.amount' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            'receipt.battery' => ['nullable', 'integer', 'min:0', 'max:100'],
            'receipt.battery_upgrade_threshold' => ['required_with:receipt', 'integer', 'min:0', 'max:100'],
            'receipt.final_price' => ['required_with:receipt', 'integer', 'min:0', 'max:1000000000000'],
            'receipt.customer_note' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ])->validate();

        $existingOrder = $this->findExistingOrder($actor, $data);

        if ($existingOrder) {
            return $existingOrder;
        }

        $quote = $this->pkdApiService->quote(
            $data['pkd_device_id'],
            $data['storage'],
            $data['color'],
        );

        if (isset($data['receipt'])) {
            $this->validateReceiptArithmetic($data['receipt'], (int) $quote['quoted_price']);
        }

        $storedPhotoPaths = [];

        try {
            $order = DB::transaction(function () use ($actor, $data, $quote, &$storedPhotoPaths): TradeInOrder {
                $order = TradeInOrder::query()->create([
                    'order_code' => $this->generateOrderCode(),
                    'created_by' => $actor->id,
                    'assigned_to' => $actor->id,
                    'customer_name' => $data['customer_name'] ?? null,
                    'customer_phone' => $data['customer_phone'] ?? null,
                    'pkd_device_id' => $quote['pkd_device_id'],
                    'device_name' => $quote['device_name'],
                    'variant_name' => $quote['color'],
                    'storage' => $quote['storage'],
                    'color' => $quote['color'],
                    'imei' => $data['imei'] ?? null,
                    'serial_number' => $data['serial_number'] ?? null,
                    'device_snapshot' => $quote['device_snapshot'],
                    'quoted_price' => $quote['quoted_price'],
                    'quote_snapshot' => $quote['quote_snapshot'],
                    'receipt_snapshot' => $data['receipt'] ?? null,
                    'quoted_at' => now(),
                    'status' => TradeInOrderStatus::Pending,
                    'internal_note' => $data['internal_note'] ?? null,
                    'idempotency_key' => $data['idempotency_key'] ?? null,
                ]);

                foreach (($data['photos'] ?? []) as $position => $photo) {
                    $path = $photo->store("trade-in-orders/{$order->id}", 'local');
                    if ($path === false) {
                        throw new \RuntimeException('Không lưu được ảnh đơn thu mua.');
                    }
                    $storedPhotoPaths[] = $path;
                    $order->photos()->create([
                        'disk' => 'local',
                        'path' => $path,
                        'mime_type' => $photo->getMimeType() ?: 'application/octet-stream',
                        'size' => $photo->getSize(),
                        'position' => $position,
                    ]);
                }

                TradeInStatusLog::query()->create([
                    'order_id' => $order->id,
                    'actor_id' => $actor->id,
                    'from_status' => null,
                    'to_status' => TradeInOrderStatus::Pending->value,
                    'note' => 'Tạo đơn thu mua',
                ]);

                $this->auditLogger->record($actor, $order, 'trade_in.created', null, [
                    'order_code' => $order->order_code,
                    'status' => $order->status->value,
                    'quoted_price' => $order->quoted_price,
                ]);

                return $order;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($storedPhotoPaths !== []) {
                Storage::disk('local')->delete($storedPhotoPaths);
            }
            if (! isset($data['idempotency_key'])) {
                throw $exception;
            }

            $existingOrder = $this->findExistingOrder($actor, $data);

            if (! $existingOrder) {
                throw $exception;
            }

            return $existingOrder;
        } catch (\Throwable $exception) {
            if ($storedPhotoPaths !== []) {
                Storage::disk('local')->delete($storedPhotoPaths);
            }
            throw $exception;
        }

        event(new TradeInOrderCreated($order->id));
        event(new TradeInOrderChanged($order->id));

        return $order;
    }

    /** @param array<string, mixed> $receipt */
    private function validateReceiptArithmetic(array $receipt, int $quotedPrice): void
    {
        $errors = [];
        $startingPrice = (int) $receipt['starting_price'];
        $rate = (float) $receipt['rate'];
        $rateAmount = (int) $receipt['rate_amount'];
        $deductionTotal = array_sum(array_map(static fn (array $item): int => (int) $item['amount'], $receipt['deductions']));
        $expectedFinal = (int) (floor(($rateAmount - $deductionTotal) / 1000) * 1000);

        if ($startingPrice !== $quotedPrice) {
            $errors['receipt.starting_price'] = 'Giá gốc phải khớp với giá PKD của phiên bản đã chọn.';
        }
        if ((int) round($startingPrice * $rate) !== $rateAmount) {
            $errors['receipt.rate_amount'] = 'Giá thu không khớp với tỷ lệ định giá.';
        }
        if ((int) $receipt['final_price'] !== $expectedFinal) {
            $errors['receipt.final_price'] = 'Giá tạm tính không khớp với tổng khoản trừ.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function findExistingOrder(User $actor, array $data): ?TradeInOrder
    {
        if (! isset($data['idempotency_key'])) {
            return null;
        }

        $order = TradeInOrder::query()
            ->where('idempotency_key', $data['idempotency_key'])
            ->first();

        if (! $order) {
            return null;
        }

        $sameRequest = $order->created_by === $actor->id
            && $order->pkd_device_id === $data['pkd_device_id']
            && $order->storage === $data['storage']
            && $order->color === $data['color']
            && $order->customer_name === ($data['customer_name'] ?? null)
            && $order->customer_phone === ($data['customer_phone'] ?? null)
            && $order->imei === ($data['imei'] ?? null)
            && $order->serial_number === ($data['serial_number'] ?? null)
            && $order->internal_note === ($data['internal_note'] ?? null)
            && $order->receipt_snapshot === ($data['receipt'] ?? null)
            && $order->photos()->count() === count($data['photos'] ?? []);

        if (! $sameRequest) {
            throw new IdempotencyKeyConflictException;
        }

        return $order;
    }

    private function generateOrderCode(): string
    {
        return 'MTB-'.now()->format('ymd').'-'.Str::upper(Str::random(8));
    }
}
