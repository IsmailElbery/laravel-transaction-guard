<?php

namespace Elbery\TransactionGuard;

use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class GuardServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/transaction-guard.php', 'transaction-guard');

        $this->app->singleton(Guard::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/transaction-guard.php' => config_path('transaction-guard.php'),
            ], 'transaction-guard-config');
        }

        Event::listen(RequestSending::class, function (RequestSending $event): void {
            $this->app->make(Guard::class)->handle($event);
        });
    }
}
