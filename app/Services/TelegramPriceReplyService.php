<?php

namespace App\Services;

use App\Models\TelegramAccount;
use App\Models\TelegramPendingAction;
use App\Models\TradeInOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class TelegramPriceReplyService
{
    public function __construct(
        private readonly TelegramBotApiClient $telegram,
        private readonly TradeInPriceSupportService $priceSupport,
    ) {}

    /** @param array<string, mixed> $message */
    public function handle(array $message, string $chatId): void
    {
        $replyToMessageId = $this->positiveInteger($message['reply_to_message']['message_id'] ?? null);
        $messageId = $this->positiveInteger($message['message_id'] ?? null);
        $telegramUserId = $this->positiveInteger($message['from']['id'] ?? null);
        $text = $message['text'] ?? null;

        if ($replyToMessageId === null || $messageId === null || $telegramUserId === null || ! is_string($text)) {
            return;
        }

        $pending = TelegramPendingAction::query()
            ->where('chat_id', $chatId)
            ->where('prompt_message_id', $replyToMessageId)
            ->where('action', 'support_price')
            ->first();

        if ($pending === null) {
            $this->sendReply($chatId, $messageId, 'Không tìm thấy yêu cầu hỗ trợ giá tương ứng với tin nhắn bạn trả lời.');

            return;
        }

        if ($pending->telegram_user_id !== (string) $telegramUserId) {
            $this->sendReply($chatId, $messageId, 'Chỉ người đã bấm nút hỗ trợ giá mới được trả lời prompt này.');

            return;
        }

        if ($pending->consumed_at !== null) {
            $this->sendReply($chatId, $messageId, 'Yêu cầu nhập giá này đã được sử dụng.');

            return;
        }

        if ($pending->expires_at->isPast()) {
            $this->sendReply($chatId, $messageId, 'Yêu cầu nhập giá đã hết hạn. Hãy bấm nút Hỗ trợ giá để tạo yêu cầu mới.');

            return;
        }

        $price = $this->parsePrice($text);
        if ($price === null) {
            $this->sendRetryPrompt($pending, $chatId, $messageId);

            return;
        }

        try {
            $result = DB::transaction(function () use ($pending, $chatId, $replyToMessageId, $telegramUserId, $price): array {
                $lockedPending = TelegramPendingAction::query()
                    ->whereKey($pending->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedPending->chat_id !== $chatId
                    || $lockedPending->prompt_message_id !== $replyToMessageId
                    || $lockedPending->telegram_user_id !== (string) $telegramUserId
                    || $lockedPending->consumed_at !== null
                    || $lockedPending->expires_at->isPast()) {
                    throw ValidationException::withMessages([
                        'reply' => ['Yêu cầu nhập giá không còn hiệu lực hoặc không thuộc tài khoản này.'],
                    ]);
                }

                $account = TelegramAccount::query()
                    ->verified()
                    ->with('user.role.permissions')
                    ->where('telegram_user_id', $telegramUserId)
                    ->first();

                if ($account === null || ! $account->isUsableForManagement()
                    || ! $account->user->hasPermission('trade_in.support_price')) {
                    throw ValidationException::withMessages([
                        'user' => ['Tài khoản Telegram không còn quyền hỗ trợ giá.'],
                    ]);
                }

                $order = TradeInOrder::query()->findOrFail($lockedPending->order_id);
                $supportedOrder = $this->priceSupport->support(
                    $account->user,
                    $order,
                    $price['supported_price'],
                    $price['support_note'],
                );
                $lockedPending->forceFill(['consumed_at' => now()])->save();

                return [
                    'order_code' => $supportedOrder->order_code,
                    'supported_price' => $supportedOrder->supported_price,
                    'supporter_name' => $account->user->name,
                ];
            });
        } catch (ValidationException) {
            $this->sendReply($chatId, $messageId, 'Đơn đã thay đổi hoặc không còn cho phép hỗ trợ giá. Hãy kiểm tra lại đơn.');

            return;
        } catch (Throwable) {
            $this->sendReply($chatId, $messageId, 'Không lưu được giá hỗ trợ. Yêu cầu vẫn còn hiệu lực, vui lòng thử lại.');

            return;
        }

        $this->sendReply($chatId, $messageId, sprintf(
            'Đã lưu giá hỗ trợ cho đơn %s: %s ₫ (%s).',
            $result['order_code'],
            number_format($result['supported_price'], 0, ',', '.'),
            $result['supporter_name'],
        ));
    }

    /** @return array{supported_price: int, support_note: ?string}|null */
    private function parsePrice(string $text): ?array
    {
        if (preg_match('/^\s*([0-9]+)(?:\s*\|\s*(.*))?\s*$/us', $text, $matches) !== 1) {
            return null;
        }

        $digits = ltrim($matches[1], '0');
        $digits = $digits === '' ? '0' : $digits;
        $supportedPrice = filter_var($digits, FILTER_VALIDATE_INT);
        if ($supportedPrice === false) {
            return null;
        }

        $note = isset($matches[2]) ? trim($matches[2]) : null;
        $note = $note === '' ? null : $note;

        try {
            validator([
                'supported_price' => $supportedPrice,
                'support_note' => $note,
            ], [
                'supported_price' => ['required', 'integer', 'min:1', 'max:1000000000000'],
                'support_note' => ['nullable', 'string', 'max:1000'],
            ])->validate();
        } catch (ValidationException) {
            return null;
        }

        return ['supported_price' => $supportedPrice, 'support_note' => $note];
    }

    private function sendRetryPrompt(TelegramPendingAction $pending, string $chatId, int $replyToMessageId): void
    {
        try {
            $prompt = $this->telegram->sendMessage($chatId, implode("\n", [
                'Giá hoặc ghi chú chưa đúng định dạng.',
                'Hãy nhập lại: 22500000 | Ghi chú (không bắt buộc)',
                'Yêu cầu hết hạn lúc '.$pending->expires_at->format('H:i:s').'.',
            ]), [
                'reply_to_message_id' => $replyToMessageId,
                'reply_markup' => [
                    'force_reply' => true,
                    'input_field_placeholder' => '22500000 | Ghi chú',
                ],
            ]);
            $newPromptId = $this->positiveInteger($prompt['message_id'] ?? null);
            if ($newPromptId === null) {
                return;
            }

            TelegramPendingAction::query()
                ->whereKey($pending->id)
                ->whereNull('consumed_at')
                ->where('prompt_message_id', $pending->prompt_message_id)
                ->where('expires_at', '>', now())
                ->update(['prompt_message_id' => $newPromptId, 'updated_at' => now()]);
        } catch (Throwable) {
            $this->sendReply($chatId, $replyToMessageId, 'Định dạng chưa đúng. Hãy nhập số tiền dương, có thể thêm ghi chú sau dấu |.');
        }
    }

    private function sendReply(string $chatId, int $replyToMessageId, string $text): void
    {
        try {
            $this->telegram->sendMessage($chatId, $text, ['reply_to_message_id' => $replyToMessageId]);
        } catch (Throwable) {
            // Price writes and pending-action consumption are completed independently of Telegram replies.
        }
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
