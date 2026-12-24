<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\PkdMockDataUnavailableException;
use App\Http\Controllers\Controller;
use App\Services\PkdApiService;
use Illuminate\Http\JsonResponse;

class PkdMockController extends Controller
{
    public function __construct(private readonly PkdApiService $pkdApiService) {}

    public function catalog(): JsonResponse
    {
        return $this->respond(fn (): array => $this->pkdApiService->catalog());
    }

    public function tradeInRules(): JsonResponse
    {
        return $this->respond(fn (): array => $this->pkdApiService->tradeInRules());
    }

    /**
     * @param  callable(): array<string, mixed>  $readData
     */
    private function respond(callable $readData): JsonResponse
    {
        try {
            return response()->json($readData());
        } catch (PkdMockDataUnavailableException) {
            return response()->json([
                'message' => 'Dữ liệu mock PKD hiện không khả dụng hoặc không đúng định dạng.',
            ], 503);
        }
    }
}
