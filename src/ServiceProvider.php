<?php

namespace Cottontail\StatamicKit;

use Cottontail\StatamicKit\Http\Middleware\InjectNoindex;
use Cottontail\StatamicKit\Http\Middleware\RedirectTrailingSlash;
use Cottontail\StatamicKit\Listeners\MarkPreviewResponse;
use Cottontail\StatamicKit\StaticCaching\NoindexReplacer;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider as LaravelServiceProvider;
use Statamic\Statamic;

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

            $replacers = $config->get('statamic.static_caching.replacers', []);

            if (! in_array(NoindexReplacer::class, $replacers, true)) {
                $replacers[] = NoindexReplacer::class;
            }

            $config->set('statamic.static_caching.replacers', $replacers);
        });
    }

    public function boot(): void
    {
        // Mark the final PHP response, including cache hits, errors and routes
        // outside the web groups, without reading or buffering its body.
        $this->app['events']->listen(RequestHandled::class, MarkPreviewResponse::class);

        $this->publishes([
            __DIR__.'/../config/cottontail-kit.php' => config_path('cottontail-kit.php'),
        ], 'cottontail-kit-config');

        // Statamic's hook runs after its middleware group is ready and before
        // its catch-all frontend route can shadow the robots endpoint.
        Statamic::booted(function (): void {
            $router = $this->app->make(Router::class);

            if ($this->app['config']->get('cottontail-kit.redirect_trailing_slash', false)) {
                $router->prependMiddlewareToGroup('web', RedirectTrailingSlash::class);
                $router->prependMiddlewareToGroup('statamic.web', RedirectTrailingSlash::class);
            }

            $router->prependMiddlewareToGroup('web', InjectNoindex::class);
            $router->prependMiddlewareToGroup('statamic.web', InjectNoindex::class);

            if ($this->app['config']->get('cottontail-kit.robots.enabled', true)) {
                $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
            }
        });
    }
}
