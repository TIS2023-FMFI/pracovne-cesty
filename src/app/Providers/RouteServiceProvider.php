<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    private const LOGIN_ATTEMPTS_PER_MINUTE = 5;

    /** Registration and password reset forms, which anybody can submit without signing in. */
    private const PUBLIC_FORM_SUBMISSIONS_PER_MINUTE = 10;

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(self::LOGIN_ATTEMPTS_PER_MINUTE)
                ->by(self::usernameIn($request).'|'.$request->ip())
                ->response(fn () => back()->with('message', __('Príliš veľa pokusov o prihlásenie. Skúste to znova o minútu.')));
        });

        // The form asks for the current password: guessing it is limited like guessing at the login
        RateLimiter::for('change-login', function (Request $request) {
            return Limit::perMinute(self::LOGIN_ATTEMPTS_PER_MINUTE)
                ->by($request->user()->id)
                ->response(fn () => back()->with('warning', __('Príliš veľa pokusov. Skúste to znova o minútu.')));
        });

        RateLimiter::for('public-forms', function (Request $request) {
            return Limit::perMinute(self::PUBLIC_FORM_SUBMISSIONS_PER_MINUTE)->by($request->ip());
        });

        $this->routes(function () {
            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * The username a login attempt is made for, in one spelling; empty when the request carries none.
     */
    private static function usernameIn(Request $request): string
    {
        $username = $request->input('username');

        return is_string($username) ? Str::lower($username) : '';
    }
}
