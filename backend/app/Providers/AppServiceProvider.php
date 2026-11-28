<?php

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Services\Gateways\SandboxGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // No real provider is wired up yet. The sandbox settles every attempt
        // without moving money, so it is only handed out in local and testing;
        // anywhere else the container fails loudly instead of marking orders
        // paid for free.
        $this->app->bind(PaymentGateway::class, function () {
            if ($this->app->environment(['local', 'testing'])) {
                return new SandboxGateway;
            }

            throw new RuntimeException(
                'No real payment gateway is configured; replace the PaymentGateway binding in AppServiceProvider.',
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api', fn(Request $request) => Limit::perMinute(60)
            ->by($request->user()?->id ?: $request->ip()));

        // `php artisan serve` launches its built-in server child with a sanitized
        // environment: only ServeCommand::$passthroughVariables survive and the rest
        // are removed. On Windows that strips TEMP/TMP (and PHP_INI_SCAN_DIR), so the
        // child loses its writable temp dir and uploads fail with "unable to create a
        // temporary file". Passing these through keeps a valid upload location.
        if ($this->app->environment('local')) {
            foreach (['TEMP', 'TMP', 'PHP_INI_SCAN_DIR'] as $variable) {
                if (! in_array($variable, ServeCommand::$passthroughVariables, true)) {
                    ServeCommand::$passthroughVariables[] = $variable;
                }
            }
        }
    }
}
