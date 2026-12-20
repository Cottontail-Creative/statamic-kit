<?php

namespace Cottontail\StatamicKit;

use Illuminate\Support\ServiceProvider as LaravelServiceProvider;

class ServiceProvider extends LaravelServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cottontail-kit.php', 'cottontail-kit');

        // Wait for Statamic's config to be registered, but apply our defaults
        // before any provider boots and decides whether to register CP routes.
        $this->app->booting(function (): void {
            $config = $this->app['config'];

            $config->set([
                'statamic.cp.enabled' => $config->get('cottontail-kit.cp_enabled'),
                'statamic.editions.pro' => $config->get('cottontail-kit.pro_enabled'),
                'statamic.static_caching.strategy' => $config->get('cottontail-kit.static_caching_strategy'),
            ]);
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/cottontail-kit.php' => config_path('cottontail-kit.php'),
        ], 'cottontail-kit-config');
    }
}
