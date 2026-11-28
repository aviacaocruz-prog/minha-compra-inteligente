<?php

namespace App\Providers;

use App\Http\Controllers\NotificationController;
use App\Services\Ai\Assistant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Assistant::class, fn () => Assistant::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Contador de avisos não lidos no topo do app.
        View::composer('components.layouts.app', function ($view) {
            $view->with('avisosNaoLidos', auth()->check()
                ? NotificationController::forCurrentFamily(request(), 30)->whereNull('read_at')->count()
                : 0);
        });

        // Chamadas à IA custam dinheiro: limite por usuário.
        $limite = fn () => back()->withErrors(['ia' => 'Muitos pedidos à inteligência artificial em pouco tempo. Tente de novo mais tarde.']);
        RateLimiter::for('ia', fn (Request $request) => [
            Limit::perMinute(6)->by('ia-min:'.$request->user()?->id)->response($limite),
            Limit::perHour(40)->by('ia-hora:'.$request->user()?->id)->response($limite),
        ]);
    }
}
