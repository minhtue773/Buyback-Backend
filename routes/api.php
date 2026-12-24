<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\PkdMockController;
use App\Http\Controllers\Api\TelegramAccountLinkController;
use App\Http\Controllers\Api\TelegramWebhookController;
use App\Http\Controllers\Api\TradeInOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::get('/trade-in-orders/summary', [TradeInOrderController::class, 'summary'])
        ->middleware('permission:trade_in.view');
    Route::apiResource('trade-in-orders', TradeInOrderController::class)
        ->only(['index', 'store', 'show', 'update'])
        ->parameters(['trade-in-orders' => 'tradeInOrder']);
    Route::post('/trade-in-orders/{tradeInOrder}/support-price', [TradeInOrderController::class, 'support']);
    Route::post('/trade-in-orders/{tradeInOrder}/quote-customer', [TradeInOrderController::class, 'quoteCustomer']);
    Route::put('/trade-in-orders/{tradeInOrder}/customer-response', [TradeInOrderController::class, 'customerResponse']);
    Route::post('/trade-in-orders/{tradeInOrder}/cancel', [TradeInOrderController::class, 'cancel']);
    Route::post('/trade-in-orders/{tradeInOrder}/complete', [TradeInOrderController::class, 'complete']);
    Route::get('/trade-in-orders/{tradeInOrder}/price-support-history', [TradeInOrderController::class, 'priceSupportHistory']);
    Route::get('/trade-in-orders/{tradeInOrder}/status-history', [TradeInOrderController::class, 'statusHistory']);

    Route::post('/telegram/link-requests', [TelegramAccountLinkController::class, 'store']);
    Route::get('/telegram/link-requests', [TelegramAccountLinkController::class, 'index'])
        ->middleware('permission:employee.view');
    Route::post('/telegram/link-requests/{telegramAccount}/approve', [TelegramAccountLinkController::class, 'approve'])
        ->middleware('permission:employee.update');

    Route::get('/employees', [EmployeeController::class, 'index'])->middleware('permission:employee.view');
    Route::post('/employees', [EmployeeController::class, 'store'])->middleware('permission:employee.create');
    Route::match(['put', 'patch'], '/employees/{employee}', [EmployeeController::class, 'update'])
        ->middleware('permission:employee.update');
});

Route::get('/user', [AuthController::class, 'me'])->middleware(['auth:sanctum', 'active']);

Route::get('/pkd/catalog', [PkdMockController::class, 'catalog'])->name('api.pkd.catalog');
Route::get('/pkd/trade-in-rules', [PkdMockController::class, 'tradeInRules'])->name('api.pkd.trade-in-rules');

Route::post('/telegram/webhook', TelegramWebhookController::class)
    ->middleware('telegram.webhook.secret')
    ->name('api.telegram.webhook');
