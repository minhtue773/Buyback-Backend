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

class SendNewTradeInOrderTelegramNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int> */
    public array $backoff = [10, 60, 180];

    public function __construct(public int $orderId) {}

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('telegram-new-order-'.$this->orderId))->expireAfter(180)];
    }

    public function handle(TelegramBotApiClient $telegram, TelegramOrderMessageFormatter $formatter): void
    {
        $order = TradeInOrder::query()->with(['creator:id,name', 'supporter:id,name', 'photos'])->find($this->orderId);

        if (! $order) {
            return;
        }

        $chatId = (string) config('services.telegram.group_chat_id');
        $payload = $formatter->format($order);
        $notification = $this->notificationLog($order, $chatId, $payload);

        if ($notification === null) {
            return;
        }

        try {
            if ($chatId === '') {
                throw new TelegramApiException('Telegram group is not configured.');
            }

            $options = ['parse_mode' => $payload['parse_mode'], 'reply_markup' => $payload['reply_markup']];
            if ($notification->message_id === null) {
                if ($order->photos->count() === 1) {
                    $result = $telegram->sendPhoto($chatId, $order->photos->first(), $payload['text'], $options);
                    $primaryId = $this->messageId($result);
                    $notification->forceFill(['message_id' => $primaryId, 'message_kind' => 'photo'])->save();
                } elseif ($order->photos->count() > 1) {
                    $results = $telegram->sendMediaGroup($chatId, $order->photos->all(), $payload['text'], $payload['parse_mode']);
                    $primaryId = isset($results[0]) ? $this->messageId($results[0]) : null;
                    if ($primaryId === null) {
                        throw new TelegramApiException('Telegram Bot API returned an invalid album result.');
                    }
                    $notification->forceFill(['message_id' => $primaryId, 'message_kind' => 'photo'])->save();
                } else {
                    $result = $telegram->sendMessage($chatId, $payload['text'], $options);
                    $notification->forceFill(['message_id' => $this->messageId($result), 'message_kind' => 'text'])->save();
                }
            }
            if ($notification->message_kind === 'photo' && $order->photos->count() > 1 && $notification->action_message_id === null) {
                $result = $telegram->sendMessage($chatId, 'Đơn '.$order->order_code, ['reply_markup' => $payload['reply_markup']]);
                $notification->forceFill(['action_message_id' => $this->messageId($result)])->save();
            }
            $notification->forceFill(['status' => 'sent', 'sent_at' => now(), 'error' => null])->save();
        } catch (Throwable $exception) {
            $notification->forceFill([
                'status' => 'failed',
                'error' => 'Không gửi được thông báo Telegram.',
            ])->save();

            throw $exception instanceof TelegramApiException
                ? $exception
                : new TelegramApiException('Telegram delivery failed.');
        }
    }

    /** @param array<string, mixed> $result */
    private function messageId(array $result): int
    {
        $messageId = filter_var($result['message_id'] ?? null, FILTER_VALIDATE_INT);
        if ($messageId === false || $messageId < 1) {
            throw new TelegramApiException('Telegram Bot API returned an invalid message result.');
        }

        return $messageId;
    }

    private function notificationLog(TradeInOrder $order, string $chatId, array $payload): ?NotificationLog
    {
        return DB::transaction(function () use ($order, $chatId, $payload): ?NotificationLog {
            $idempotencyKey = "trade-in-order:{$order->id}:telegram:new-order";
            $notification = NotificationLog::query()->firstOrCreate(
                ['idempotency_key' => $idempotencyKey],
                [
                    'order_id' => $order->id,
                    'channel' => 'telegram',
                    'notification_type' => 'new_order',
                    'chat_id' => $chatId,
                    'payload' => $payload,
                    'status' => 'pending',
                ],
            );
            $notification = NotificationLog::query()->lockForUpdate()->findOrFail($notification->id);

            if ($notification->status === 'sent') {
                return null;
            }

            $notification->forceFill([
                'status' => 'sending',
                'attempts' => $notification->attempts + 1,
                'error' => null,
            ])->save();

            return $notification;
        });
    }
}
