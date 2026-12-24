<?php

namespace App\Providers;

use App\Events\TradeInOrderCreated;
use App\Jobs\SendNewTradeInOrderTelegramNotification;
use App\Models\TradeInOrder;
use App\Policies\TradeInOrderPolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(TradeInOrder::class, TradeInOrderPolicy::class);
        Event::listen(TradeInOrderCreated::class, static function (TradeInOrderCreated $event): void {
            SendNewTradeInOrderTelegramNotification::dispatch($event->orderId);
        });
    }
}
