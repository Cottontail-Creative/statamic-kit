<?php

use Cottontail\StatamicKit\ServiceProvider;
use Illuminate\Support\Env;
use Statamic\StaticCaching\Cacher;
use Statamic\StaticCaching\Cachers\FileCacher;
use Statamic\StaticCaching\Replacers\CsrfTokenReplacer;
use Statamic\StaticCaching\Replacers\NoCacheReplacer;

beforeEach(function (): void {
    $this->originalEnvironment = [];

    foreach (['SITE_ENV', 'CP_ENABLED', 'STATAMIC_PRO_ENABLED', 'STATAMIC_STATIC_CACHING_STRATEGY', 'COTTONTAIL_REDIRECT_TRAILING_SLASH', 'APP_CONFIG_CACHE'] as $key) {
        $this->originalEnvironment[$key] = Env::getRepository()->get($key);
        Env::getRepository()->clear($key);
    }

    $this->refreshApplication();
});

afterEach(function (): void {
    foreach ($this->originalEnvironment as $key => $value) {
        if ($value === null) {
            Env::getRepository()->clear($key);
        } else {
            Env::getRepository()->set($key, $value);
        }
    }
});

it('disables the control panel and Pro by default and selects the full file cache', function (): void {
    expect(config('cottontail-kit.site_env'))->toBeNull()
        ->and(config('statamic.cp.enabled'))->toBeFalse()
        ->and(config('statamic.editions.pro'))->toBeFalse()
        ->and(config('statamic.static_caching.strategy'))->toBe('full')
        ->and(app(Cacher::class))->toBeInstanceOf(FileCacher::class)
        ->and(app('router')->getRoutes()->getByName('statamic.cp.login'))->toBeNull();
});

it('honors the real Statamic environment variables before routes are registered', function (): void {
    foreach ([
        'SITE_ENV' => 'production',
        'CP_ENABLED' => 'true',
        'STATAMIC_PRO_ENABLED' => 'true',
        'STATAMIC_STATIC_CACHING_STRATEGY' => 'half',
        'COTTONTAIL_REDIRECT_TRAILING_SLASH' => 'true',
    ] as $key => $value) {
        Env::getRepository()->set($key, $value);
    }

    $this->refreshApplication();

    expect(config('cottontail-kit.site_env'))->toBe('production')
        ->and(config('cottontail-kit.redirect_trailing_slash'))->toBeTrue()
        ->and(config('statamic.cp.enabled'))->toBeTrue()
        ->and(config('statamic.editions.pro'))->toBeTrue()
        ->and(config('statamic.static_caching.strategy'))->toBe('half')
        ->and(app('router')->getRoutes()->getByName('statamic.cp.login'))->not->toBeNull();
});

it('honors explicit false values and an explicitly disabled cache', function (): void {
    Env::getRepository()->set('CP_ENABLED', 'false');
    Env::getRepository()->set('STATAMIC_PRO_ENABLED', 'false');
    Env::getRepository()->set('STATAMIC_STATIC_CACHING_STRATEGY', 'null');

    $this->refreshApplication();

    expect(config('statamic.cp.enabled'))->toBeFalse()
        ->and(config('statamic.editions.pro'))->toBeFalse()
        ->and(config('statamic.static_caching.strategy'))->toBeNull();
});

it('preserves Statamic cache configuration outside the kit defaults', function (): void {
    expect(config('statamic.static_caching.strategies.full.driver'))->toBe('file')
        ->and(config('statamic.static_caching.strategies.full.path'))->toBe(public_path('static'))
        ->and(config('statamic.static_caching.replacers'))->toContain(CsrfTokenReplacer::class, NoCacheReplacer::class)
        ->and(config('statamic.cp.route'))->toBe('cp');
});

it('publishes its config under the documented tag', function (): void {
    $paths = ServiceProvider::pathsToPublish(ServiceProvider::class, 'cottontail-kit-config');

    expect($paths)->toBe([
        dirname(__DIR__, 2).'/src/../config/cottontail-kit.php' => config_path('cottontail-kit.php'),
    ]);
});

it('applies defaults when Statamic registers before the kit', function (): void {
    $this->kitFirst = false;
    $this->refreshApplication();

    expect(config('statamic.cp.enabled'))->toBeFalse()
        ->and(config('statamic.editions.pro'))->toBeFalse()
        ->and(config('statamic.static_caching.strategy'))->toBe('full')
        ->and(app('router')->getRoutes()->getByName('statamic.cp.login'))->toBeNull();
});

it('honors site overrides in the published kit config', function (): void {
    $this->configOverrides = [
        'cottontail-kit.cp_enabled' => true,
        'cottontail-kit.pro_enabled' => true,
        'cottontail-kit.static_caching_strategy' => 'half',
    ];
    $this->refreshApplication();

    expect(config('statamic.cp.enabled'))->toBeTrue()
        ->and(config('statamic.editions.pro'))->toBeTrue()
        ->and(config('statamic.static_caching.strategy'))->toBe('half')
        ->and(app('router')->getRoutes()->getByName('statamic.cp.login'))->not->toBeNull();
});

it('uses cached config without rereading the environment', function (): void {
    $cachePath = tempnam(sys_get_temp_dir(), 'cottontail-config-');
    file_put_contents($cachePath, '<?php return '.var_export(config()->all(), true).';');

    try {
        Env::getRepository()->set('APP_CONFIG_CACHE', $cachePath);
        Env::getRepository()->set('SITE_ENV', 'production');
        Env::getRepository()->set('CP_ENABLED', 'true');
        Env::getRepository()->set('STATAMIC_PRO_ENABLED', 'true');
        Env::getRepository()->set('STATAMIC_STATIC_CACHING_STRATEGY', 'half');

        $this->refreshApplication();

        expect($this->app->configurationIsCached())->toBeTrue()
            ->and(config('cottontail-kit.site_env'))->toBeNull()
            ->and(config('statamic.cp.enabled'))->toBeFalse()
            ->and(config('statamic.editions.pro'))->toBeFalse()
            ->and(config('statamic.static_caching.strategy'))->toBe('full')
            ->and(app('router')->getRoutes()->getByName('statamic.cp.login'))->toBeNull();
    } finally {
        unlink($cachePath);
    }
});
