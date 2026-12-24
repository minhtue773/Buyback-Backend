<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveTelegramLinkRequest;
use App\Http\Requests\RequestTelegramLinkRequest;
use App\Http\Resources\TelegramAccountResource;
use App\Models\TelegramAccount;
use App\Services\TelegramAccountLinkService;
use Illuminate\Http\JsonResponse;

class TelegramAccountLinkController extends Controller
{
    public function __construct(private readonly TelegramAccountLinkService $links) {}

    public function index()
    {
        $accounts = TelegramAccount::query()
            ->with('user:id,name,email,is_active')
            ->where('is_verified', false)
            ->latest('id')
            ->paginate(50);

        return TelegramAccountResource::collection($accounts);
    }

    public function store(RequestTelegramLinkRequest $request): JsonResponse
    {
        $account = $this->links->requestLink(
            $request->user(),
            $request->validated('telegram_user_id'),
            $request->validated('username'),
        );

        return TelegramAccountResource::make($account)->response()->setStatusCode(202);
    }

    public function approve(ApproveTelegramLinkRequest $request, TelegramAccount $telegramAccount): TelegramAccountResource
    {
        return TelegramAccountResource::make($this->links->approve($request->user(), $telegramAccount));
    }
}
