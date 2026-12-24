<?php

namespace App\Services;

use App\Exceptions\TelegramApiException;
use App\Models\TradeInOrderPhoto;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

class TelegramBotApiClient
{
    /** @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function sendMessage(string $chatId, string $text, array $options = []): array
    {
        return $this->call('sendMessage', [...$options, 'chat_id' => $chatId, 'text' => $text]);
    }

    /** @param array<string, mixed> $options */
    public function editMessageText(string $chatId, int $messageId, string $text, array $options = []): void
    {
        $this->call('editMessageText', [...$options, 'chat_id' => $chatId, 'message_id' => $messageId, 'text' => $text]);
    }

    /** @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function sendPhoto(string $chatId, TradeInOrderPhoto $photo, string $caption, array $options = []): array
    {
        $file = Storage::disk($photo->disk)->get($photo->path);

        return $this->multipartCall('sendPhoto', [
            ...$options, 'chat_id' => $chatId, 'caption' => $caption,
        ], ['photo' => [$file, basename($photo->path)]]);
    }

    /** @param list<TradeInOrderPhoto> $photos
     * @return list<array<string, mixed>>
     */
    public function sendMediaGroup(string $chatId, array $photos, string $caption, string $parseMode = 'HTML'): array
    {
        $media = [];
        $files = [];
        foreach ($photos as $index => $photo) {
            $attachName = 'photo'.$index;
            $media[] = array_filter([
                'type' => 'photo', 'media' => 'attach://'.$attachName,
                'caption' => $index === 0 ? $caption : null,
                'parse_mode' => $index === 0 ? $parseMode : null,
            ], static fn ($value): bool => $value !== null);
            $files[$attachName] = [Storage::disk($photo->disk)->get($photo->path), basename($photo->path)];
        }
        $result = $this->multipartCall('sendMediaGroup', [
            'chat_id' => $chatId, 'media' => json_encode($media, JSON_THROW_ON_ERROR),
        ], $files);

        return array_is_list($result) ? $result : [];
    }

    /** @param array<string, mixed> $options */
    public function editMessageCaption(string $chatId, int $messageId, string $caption, array $options = []): void
    {
        $this->call('editMessageCaption', [...$options, 'chat_id' => $chatId, 'message_id' => $messageId, 'caption' => $caption]);
    }

    /** @return array<string, mixed> */
    public function answerCallbackQuery(string $callbackQueryId, ?string $text = null): array
    {
        return $this->call('answerCallbackQuery', array_filter([
            'callback_query_id' => $callbackQueryId,
            'text' => $text,
        ], static fn ($value): bool => $value !== null));
    }

    /** @return list<array<string, mixed>> */
    public function getUpdates(): array
    {
        $result = $this->call('getUpdates', ['allowed_updates' => ['message']]);

        return array_is_list($result) ? $result : [];
    }

    /** @param list<string> $allowedUpdates
     * @return array<string, mixed>
     */
    public function setWebhook(string $url, string $secretToken, array $allowedUpdates = ['message', 'callback_query']): array
    {
        if (! str_starts_with($url, 'https://')) {
            throw new InvalidArgumentException('Telegram webhook URL must use HTTPS.');
        }

        if (! preg_match('/^[A-Za-z0-9_-]{1,256}$/', $secretToken)) {
            throw new InvalidArgumentException('Telegram webhook secret format is invalid.');
        }

        return $this->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secretToken,
            'allowed_updates' => $allowedUpdates,
        ]);
    }

    /** @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    private function call(string $method, array $parameters): array
    {
        $token = (string) config('services.telegram.bot_token');

        if ($token === '') {
            throw new TelegramApiException('Telegram Bot API is not configured.');
        }

        $baseUrl = rtrim((string) config('services.telegram.api_base_url', 'https://api.telegram.org'), '/');
        try {
            $response = $this->request()->post("{$baseUrl}/bot{$token}/{$method}", $parameters);
        } catch (Throwable) {
            throw new TelegramApiException('Telegram Bot API request failed.');
        }

        if (! $response->successful() || ! $response->json('ok')) {
            throw new TelegramApiException('Telegram Bot API request failed.');
        }

        $result = $response->json('result');

        return is_array($result) ? $result : [];
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()->asJson()->timeout(10)->connectTimeout(5);
    }

    /** @param array<string, mixed> $parameters
     * @param  array<string, string|array{0: string, 1: string}>  $files
     * @return array<string, mixed>
     */
    private function multipartCall(string $method, array $parameters, array $files): array
    {
        $token = (string) config('services.telegram.bot_token');
        if ($token === '') {
            throw new TelegramApiException('Telegram Bot API is not configured.');
        }
        $baseUrl = rtrim((string) config('services.telegram.api_base_url', 'https://api.telegram.org'), '/');
        try {
            $request = Http::acceptJson()->timeout(30)->connectTimeout(5);
            foreach ($files as $key => $file) {
                [$contents, $filename] = is_array($file) ? $file : [$file, $key.'.jpg'];
                $request = $request->attach($key, $contents, $filename);
            }
            foreach ($parameters as $key => $value) {
                if (is_array($value)) {
                    $parameters[$key] = json_encode($value, JSON_THROW_ON_ERROR);
                }
            }
            $response = $request->post("{$baseUrl}/bot{$token}/{$method}", $parameters);
        } catch (Throwable) {
            throw new TelegramApiException('Telegram Bot API request failed.');
        }
        if (! $response->successful() || ! $response->json('ok')) {
            throw new TelegramApiException('Telegram Bot API request failed.');
        }
        $result = $response->json('result');

        return is_array($result) ? $result : [];
    }
}
