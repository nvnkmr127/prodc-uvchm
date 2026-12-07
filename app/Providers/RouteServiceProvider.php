<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/dashboard';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('settings-api', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });
        RateLimiter::for('reports', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('api-analytics', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
        RateLimiter::for('dashboard-api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('widget-data', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('dashboard-export', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('otp-request', function (Request $request) {
            $identifier = strtolower((string) ($request->input('mobile') ?? $request->input('enrollment_number') ?? $request->ip()));

            return [
                Limit::perMinutes(10, 3)->by($identifier),
                Limit::perHour(10)->by($request->ip()),
            ];
        });

        RateLimiter::for('api-v1-read', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->getKey() ?: $request->ip());
        });

        RateLimiter::for('content-key', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->getKey() ?: $request->ip());
        });

        RateLimiter::for('ai-interview', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->getKey() ?: $request->ip());
        });

        RateLimiter::for('otp-verify', function (Request $request) {
            $identifier = strtolower((string) ($request->input('mobile') ?? $request->input('enrollment_number') ?? $request->ip()));

            return [
                Limit::perMinutes(10, 5)->by('otp-verify|'.$identifier),
                Limit::perHour(15)->by('otp-verify|'.$request->ip()),
            ];
        });

        RateLimiter::for('api-v1-write', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->getKey() ?: $request->ip());
        });
        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
