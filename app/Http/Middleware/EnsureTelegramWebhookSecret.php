<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTelegramWebhookSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredSecret = (string) config('services.telegram.webhook_secret');

        if ($configuredSecret === '') {
            return response()->json(['message' => 'Telegram webhook chưa được cấu hình.'], 503);
        }

        $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($providedSecret === '' || ! hash_equals($configuredSecret, $providedSecret)) {
            return response()->json(['message' => 'Webhook secret không hợp lệ.'], 403);
        }

        return $next($request);
    }
}
