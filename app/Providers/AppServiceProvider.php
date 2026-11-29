<?php

namespace App\Providers;

use App\Services\Settings;
use App\Support\AppVersion;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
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
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        $this->app->make(Settings::class)->apply();

        // 版本号在所有页面可见（含登录页），由 AppVersion 统一解析。
        View::share('appVersion', $this->app->make(AppVersion::class)->current());
    }
}
