<?php

namespace Cottontail\StatamicKit\Tests;

use Closure;
use Cottontail\StatamicKit\ServiceProvider;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Orchestra\Testbench\TestCase as Orchestra;
use Statamic\Providers\StatamicServiceProvider;

abstract class TestCase extends Orchestra
{
    protected bool $kitFirst = true;

    protected array $configOverrides = [];

    protected ?Closure $fixtureRoutes = null;

    protected function getPackageProviders($app): array
    {
        $providers = [
            ServiceProvider::class,
            StatamicServiceProvider::class,
        ];

        return $this->kitFirst ? $providers : array_reverse($providers);
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'cache.default' => 'array',
            'session.driver' => 'array',
            'statamic.stache.watcher' => false,
        ]);

        $app['config']->set($this->configOverrides);
    }

    protected function resolveApplicationConfiguration($app): void
    {
        if ($app->configurationIsCached()) {
            // Testbench normally ignores config caches. Exercise Laravel's
            // actual cache loader when a test supplies a cached config file.
            $app->bind(LoadConfiguration::class, fn () => new LoadConfiguration);
        }

        parent::resolveApplicationConfiguration($app);
    }

    protected function defineRoutes($router): void
    {
        if ($this->fixtureRoutes !== null) {
            ($this->fixtureRoutes)($router);
        }
    }
}
