<?php

namespace App\Providers;

use App\Models\Transfer;
use App\Policies\TransferPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Transfer::class, TransferPolicy::class);

        RateLimiter::for('login', function (Request $request): array {
            $email = strtolower(trim((string) $request->input('email', '')));
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(10)->by('login-ip:' . $ip),
                Limit::perMinute(5)->by('login-email-ip:' . $email . '|' . $ip),
            ];
        });

        RateLimiter::for('transfers', function (Request $request): Limit {
            $key = $request->user()?->id ? 'transfers-user:' . $request->user()->id : 'transfers-ip:' . $request->ip();

            return Limit::perMinute(10)->by($key);
        });
    }
}
