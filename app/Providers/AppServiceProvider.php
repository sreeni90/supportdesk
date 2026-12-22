<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->isProduction() && filled(config('app.key'))) {
            $origin = config('app.url');
            URL::useOrigin($origin);
            URL::forceScheme(parse_url($origin, PHP_URL_SCHEME));
        }
    }
}
