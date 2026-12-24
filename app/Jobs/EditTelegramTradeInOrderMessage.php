<?php

namespace App\Jobs;

use App\Exceptions\TelegramApiException;
use App\Models\NotificationLog;
use App\Models\TradeInOrder;
use App\Services\TelegramBotApiClient;
use App\Services\TelegramOrderMessageFormatter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class EditTelegramTradeInOrderMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** @var array<int> */
    public array $backoff = [10, 30, 60, 180];

    public function __construct(public int $orderId) {}

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('telegram-edit-order-'.$this->orderId))->expireAfter(180)];
    }

    public function handle(
        TelegramBotApiClient $telegram,
        TelegramOrderMessageFormatter $formatter,
    ): void {
        $order = TradeInOrder::query()->with(['creator:id,name', 'supporter:id,name'])->find($this->orderId);
        if ($order === null) {
            return;
        }

        $payload = $formatter->format($order);
        $notification = NotificationLog::query()
            ->where('order_id', $order->id)
            ->where('channel', 'telegram')
            ->where('notification_type', 'new_order')
            ->first();

        if ($notification === null) {
            return;
        }

        $shouldEdit = $this->claimEdit($notification, $payload);
        if (! $shouldEdit) {
            return;
        }

        try {
            if ($notification->message_kind === 'photo') {
                $options = $notification->action_message_id === null
                    ? ['parse_mode' => $payload['parse_mode'], 'reply_markup' => $payload['reply_markup']]
                    : ['parse_mode' => $payload['parse_mode']];
                $telegram->editMessageCaption($notification->chat_id, $notification->message_id, $payload['text'], $options);
            } else {
                $telegram->editMessageText($notification->chat_id, $notification->message_id, $payload['text'], [
                    'parse_mode' => $payload['parse_mode'], 'reply_markup' => $payload['reply_markup'],
                ]);
            }
            $notification->forceFill([
                'payload' => $payload,
                'edit_status' => 'edited',
                'edited_at' => now(),
                'edit_error' => null,
            ])->save();
        } catch (Throwable $exception) {
            $notification->forceFill([
                'payload' => $payload,
                'edit_status' => 'failed',
                'edit_error' => 'Không cập nhật được tin nhắn Telegram.',
            ])->save();

            throw $exception instanceof TelegramApiException
                ? $exception
                : new TelegramApiException('Telegram message edit failed.');
        }
    }

    /** @param array{text: string, reply_markup: array<string, mixed>, support_version: ?string} $payload */
    private function claimEdit(NotificationLog $notification, array $payload): bool
    {
        return DB::transaction(function () use ($notification, $payload): bool {
            $lockedLog = NotificationLog::query()->lockForUpdate()->findOrFail($notification->id);

            if ($lockedLog->status !== 'sent' || $lockedLog->message_id === null) {
                return false;
            }

            if ($lockedLog->edit_status === 'edited'
                && ($lockedLog->payload['support_version'] ?? null) === $payload['support_version']) {
                return false;
            }

            $lockedLog->forceFill([
                'payload' => $payload,
                'edit_status' => 'sending',
                'edit_attempts' => $lockedLog->edit_attempts + 1,
                'edit_error' => null,
                'edited_at' => null,
            ])->save();

            return true;
        });
    }
}
