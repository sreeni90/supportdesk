<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::loginView(fn () => view('auth.form', ['screen' => 'login']));
        Fortify::registerView(fn () => view('auth.form', ['screen' => 'register']));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.form', ['screen' => 'forgot']));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.form', ['screen' => 'reset', 'request' => $request]));
        Fortify::verifyEmailView(fn () => view('auth.verify'));
        Fortify::confirmPasswordView(fn () => view('auth.form', ['screen' => 'confirm']));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(app(LoginRateLimiter::class)->throttleKeyFor($request)));
    }
}
