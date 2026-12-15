<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        Password::defaults(function () {
            $rule = Password::min(32)
                ->max(50)
                ->letters()
                ->mixedCase()
                ->numbers()
                ->symbols();

            return app()->isProduction()
                ? $rule->uncompromised()
                : $rule;
        });

        // Rotas autenticadas fora do painel: 120 por minuto por usuário.
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()->id ?? $request->ip())));

        // Painel: uma tela faz ~7 chamadas; 120 por minuto por usuário, separado do limite 'api'.
        // Trocar a própria senha: 5 tentativas por minuto por usuário (como o login).
        RateLimiter::for('senha', fn (Request $request): Limit => Limit::perMinute(5)
            ->by((string) ($request->user()->id ?? $request->ip())));

        RateLimiter::for('painel', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()->id ?? $request->ip())));
    }
}
