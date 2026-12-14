<?php

namespace App\Providers;

use App\Models\User;
use App\Support\PublicAddress;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Pagination\Paginator;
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
        Paginator::useBootstrapFour();

        // The reset link goes by e-mail, so it is built on the public address (see PublicAddress)
        ResetPassword::createUrlUsing(fn (User $user, string $token) => PublicAddress::of(
            route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()])
        ));
    }
}
