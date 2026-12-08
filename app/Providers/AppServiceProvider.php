<?php

namespace App\Providers;

use App\Services\AiProvider;
use App\Services\OpenAiProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AiProvider::class, OpenAiProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(fn (): Password => Password::min(8)->letters()->numbers());

        RateLimiter::for('auth-login', function (Request $request): array {
            $login = $request->input('login');
            $key = is_string($login) ? Str::lower(trim($login)) : '';

            return [
                Limit::perMinute(5)->by($key.'|'.$request->ip()),
                Limit::perMinute(30)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('auth-register', function (Request $request): Limit {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('auth-recovery', function (Request $request): Limit {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('api-v1', fn (Request $request): Limit => Limit::perMinute(300)->by((string) $request->user()->id));
        RateLimiter::for('uploads', fn (Request $request): Limit => Limit::perMinute(15)->by((string) $request->user()->id));
        RateLimiter::for('search', fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->user()->id));
    }
}
