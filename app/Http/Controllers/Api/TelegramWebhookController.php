<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TelegramCallbackService;
use App\Services\TelegramPriceReplyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        TelegramCallbackService $callbacks,
        TelegramPriceReplyService $priceReplies,
    ): JsonResponse {
        $update = $request->json()->all();
        $chatId = $this->chatId($update);

        if (filter_var($update['update_id'] ?? null, FILTER_VALIDATE_INT) === false || $chatId === null) {
            return response()->json(['message' => 'Telegram update không hợp lệ.'], 422);
        }

        $configuredChatId = (string) config('services.telegram.group_chat_id');

        if ($configuredChatId === '') {
            return response()->json(['message' => 'Telegram group chưa được cấu hình.'], 503);
        }

        if (! hash_equals($configuredChatId, $chatId)) {
            return response()->json(['message' => 'Update không thuộc Telegram group được cấu hình.'], 403);
        }

        $callback = $update['callback_query'] ?? null;
        if ($callback !== null) {
            if (! is_array($callback)
                || ! is_string($callback['id'] ?? null)
                || $callback['id'] === ''
                || strlen($callback['id']) > 100
                || ! is_array($callback['from'] ?? null)
                || ! is_array($callback['message'] ?? null)
                || ! is_string($callback['data'] ?? null)) {
                return response()->json(['message' => 'Telegram callback không hợp lệ.'], 422);
            }

            $callbacks->handle($callback, $chatId);
        } elseif (is_array($update['message'] ?? null)
            && is_array($update['message']['reply_to_message'] ?? null)
            && is_string($update['message']['text'] ?? null)) {
            $priceReplies->handle($update['message'], $chatId);
        }

        return response()->json(['ok' => true]);
    }

    /** @param array<string, mixed> $update */
    private function chatId(array $update): ?string
    {
        $message = null;

        foreach (['message', 'edited_message', 'channel_post', 'edited_channel_post'] as $key) {
            if (is_array($update[$key] ?? null)) {
                $message = $update[$key];
                break;
            }
        }

        if ($message === null && is_array($update['callback_query'] ?? null)
            && is_array($update['callback_query']['message'] ?? null)) {
            $message = $update['callback_query']['message'];
        }

        $chatId = is_array($message) ? ($message['chat']['id'] ?? null) : null;

        return is_int($chatId) || is_string($chatId) ? (string) $chatId : null;
    }
}
