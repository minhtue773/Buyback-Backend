<?php

namespace App\Services;

use App\Enums\TradeInOrderStatus;
use App\Exceptions\TelegramApiException;
use App\Models\TelegramAccount;
use App\Models\TelegramCallbackLog;
use App\Models\TelegramPendingAction;
use App\Models\TradeInOrder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

class TelegramCallbackService
{
    public function __construct(private readonly TelegramBotApiClient $telegram) {}

    /** @param array<string, mixed> $callback */
    public function handle(array $callback, string $chatId): void
    {
        $callbackId = (string) ($callback['id'] ?? '');
        $telegramUserId = $this->positiveInteger($callback['from']['id'] ?? null);
        $messageId = $this->positiveInteger($callback['message']['message_id'] ?? null);
        $data = $callback['data'] ?? null;
        $parsedOrderId = is_string($data) ? $this->orderIdFromCallbackData($data) : null;

        $callbackLog = $this->createCallbackLog($callbackId, $telegramUserId, $chatId, $messageId);
        if ($callbackLog === null) {
            $this->answer($callbackId, 'Callback này đã được nhận trước đó.');

            return;
        }

        if ($chatId !== (string) config('services.telegram.group_chat_id')) {
            $this->reject($callbackLog, 'Callback không thuộc group đã cấu hình.', $callbackId);

            return;
        }

        if ($telegramUserId === null || $messageId === null || $parsedOrderId === null) {
            $this->reject($callbackLog, 'Callback không hợp lệ.', $callbackId);

            return;
        }

        $callbackLog->action = 'support_price';
        $callbackLog->save();

        $account = TelegramAccount::query()
            ->verified()
            ->with('user.role.permissions')
            ->where('telegram_user_id', $telegramUserId)
            ->first();

        if ($account === null || ! $account->isUsableForManagement()) {
            $this->reject($callbackLog, 'Telegram account chưa được liên kết và xác minh.', $callbackId);

            return;
        }

        $actor = $account->user;
        if (! $actor->hasPermission('trade_in.support_price')) {
            $this->reject($callbackLog, 'Tài khoản không có quyền hỗ trợ giá.', $callbackId);

            return;
        }

        $order = TradeInOrder::query()->find($parsedOrderId);
        if ($order === null || ! in_array($order->status, [
            TradeInOrderStatus::Pending,
            TradeInOrderStatus::PriceSupported,
            TradeInOrderStatus::WaitingCustomer,
        ], true) || ! Gate::forUser($actor)->allows('supportPrice', $order)) {
            $this->reject($callbackLog, 'Đơn không tồn tại hoặc hiện không thể hỗ trợ giá.', $callbackId);

            return;
        }

        $callbackLog->forceFill(['order_id' => $order->id])->save();

        $this->answer($callbackId, 'Đã nhận yêu cầu. Đang mở bước nhập giá.');

        try {
            $prompt = $this->telegram->sendMessage($chatId, implode("\n", [
                'Hỗ trợ giá cho đơn '.$order->order_code.'.',
                'Nhập giá theo định dạng: 22500000 | Ghi chú (không bắt buộc)',
                'Yêu cầu hết hạn sau 15 phút.',
            ]), [
                'reply_markup' => [
                    'force_reply' => true,
                    'input_field_placeholder' => '22500000 | Ghi chú',
                ],
            ]);
            $promptMessageId = $this->positiveInteger($prompt['message_id'] ?? null);
            if ($promptMessageId === null) {
                throw new TelegramApiException('Telegram prompt result is invalid.');
            }

            DB::transaction(function () use ($order, $telegramUserId, $chatId, $promptMessageId, $callbackLog): void {
                TelegramPendingAction::query()->create([
                    'order_id' => $order->id,
                    'telegram_user_id' => $telegramUserId,
                    'chat_id' => $chatId,
                    'prompt_message_id' => $promptMessageId,
                    'action' => 'support_price',
                    'expires_at' => now()->addMinutes(15),
                ]);
                $callbackLog->forceFill([
                    'status' => 'prompted',
                    'error' => null,
                ])->save();
            });
        } catch (Throwable) {
            $callbackLog->forceFill([
                'status' => 'failed',
                'error' => 'Không gửi được prompt nhập giá.',
            ])->save();
        }
    }

    private function createCallbackLog(
        string $callbackId,
        ?string $telegramUserId,
        string $chatId,
        ?int $messageId,
    ): ?TelegramCallbackLog {
        try {
            return TelegramCallbackLog::query()->create([
                'callback_query_id' => $callbackId,
                'telegram_user_id' => $telegramUserId ?? '0',
                'chat_id' => $chatId,
                'message_id' => $messageId,
                'order_id' => null,
                'action' => null,
                'status' => 'received',
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    private function reject(TelegramCallbackLog $log, string $reason, string $callbackId): void
    {
        $log->forceFill(['status' => 'rejected', 'error' => $reason])->save();
        $this->answer($callbackId, $reason);
    }

    private function answer(string $callbackId, string $text): void
    {
        if ($callbackId === '') {
            return;
        }

        try {
            $this->telegram->answerCallbackQuery($callbackId, $text);
        } catch (Throwable) {
            // Telegram webhook still returns successfully; the callback is recorded locally.
        }
    }

    private function orderIdFromCallbackData(string $data): ?int
    {
        if (strlen($data) > 64 || preg_match('/^support_price:([1-9][0-9]{0,18})$/D', $data, $matches) !== 1) {
            return null;
        }

        return $this->positiveInteger($matches[1]);
    }

    private function positiveInteger(mixed $value): ?int
    {
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer !== false && $integer > 0 ? $integer : null;
    }
}
