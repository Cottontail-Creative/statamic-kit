<?php

use Illuminate\Support\Facades\Route;

it('serves disallow-all outside production in either provider order', function ($siteEnv, $kitFirst): void {
    $this->configOverrides['cottontail-kit.site_env'] = $siteEnv;
    $this->kitFirst = $kitFirst;
    $this->refreshApplication();

    $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertContent("User-agent: *\nDisallow: /\n");

    $this->head('/robots.txt')->assertOk();
})->with([null, '', 'preview', 'Production'])->with([true, false]);

it('serves production robots before the catch-all in either provider order', function ($kitFirst): void {
    $this->configOverrides['cottontail-kit.site_env'] = 'production';
    $this->kitFirst = $kitFirst;
    $this->refreshApplication();

    $this->get('/robots.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertContent("User-agent: *\nAllow: /\nSitemap: http://localhost/sitemap.xml\n");
    $this->head('/robots.txt')->assertOk();
})->with([true, false]);

it('supports a custom or omitted production sitemap', function ($sitemap, $line): void {
    $this->configOverrides['cottontail-kit.site_env'] = 'production';
    $this->configOverrides['cottontail-kit.robots.sitemap'] = $sitemap;
    $this->refreshApplication();

    $this->get('/robots.txt')->assertOk()->assertContent("User-agent: *\nAllow: /\n".$line);
})->with([
    ['https://example.test/custom.xml', "Sitemap: https://example.test/custom.xml\n"],
    [null, ''],
    ['', ''],
]);

it('leaves robots to the site when explicitly disabled', function ($siteEnv): void {
    $this->configOverrides['cottontail-kit.site_env'] = $siteEnv;
    $this->configOverrides['cottontail-kit.robots.enabled'] = false;
    $this->fixtureRoutes = function (): void {
        Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow:\nSitemap: https://example.test/sitemap.xml\n"));
    };
    $this->refreshApplication();

    expect(app('router')->getRoutes()->getByName('cottontail-kit.robots'))->toBeNull();

    $this->get('/robots.txt')->assertOk()->assertContent("User-agent: *\nDisallow:\nSitemap: https://example.test/sitemap.xml\n");
})->with(['preview', 'production']);

it('overrides the site robots route on previews before the Statamic catch-all', function (): void {
    $this->configOverrides['cottontail-kit.site_env'] = 'preview';
    $this->fixtureRoutes = function (): void {
        Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow:\n"));
    };
    $this->refreshApplication();

    $this->get('/robots.txt')->assertOk()->assertContent("User-agent: *\nDisallow: /\n");
});

it('uses the current environment with an unchanged compiled route collection', function ($siteEnv): void {
    $this->configOverrides['cottontail-kit.site_env'] = $siteEnv;
    $this->refreshApplication();

    $router = app('router');
    $router->setCompiledRoutes($router->getRoutes()->compile());

    config(['cottontail-kit.site_env' => 'production']);
    $this->get('/robots.txt')->assertOk()
        ->assertContent("User-agent: *\nAllow: /\nSitemap: http://localhost/sitemap.xml\n");

    config(['cottontail-kit.site_env' => 'preview']);
    $this->get('/robots.txt')->assertOk()->assertContent("User-agent: *\nDisallow: /\n");
})->with(['preview', 'production']);
