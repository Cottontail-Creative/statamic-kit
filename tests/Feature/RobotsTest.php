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

it('leaves the production robots route to the site', function (): void {
    $this->configOverrides['cottontail-kit.site_env'] = 'production';
    $this->fixtureRoutes = function (): void {
        Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow:\nSitemap: https://example.test/sitemap.xml\n"));
    };
    $this->refreshApplication();

    expect(app('router')->getRoutes()->getByName('cottontail-kit.robots'))->toBeNull();

    $this->get('/robots.txt')->assertOk()->assertContent("User-agent: *\nDisallow:\nSitemap: https://example.test/sitemap.xml\n");
});

it('overrides the site robots route on previews before the Statamic catch-all', function (): void {
    $this->configOverrides['cottontail-kit.site_env'] = 'preview';
    $this->fixtureRoutes = function (): void {
        Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow:\n"));
    };
    $this->refreshApplication();

    $this->get('/robots.txt')->assertOk()->assertContent("User-agent: *\nDisallow: /\n");
});

it('serves the robots controller from Laravels compiled route collection', function (): void {
    $this->configOverrides['cottontail-kit.site_env'] = 'preview';
    $this->refreshApplication();

    $router = app('router');
    $router->setCompiledRoutes($router->getRoutes()->compile());

    $this->get('/robots.txt')->assertOk()->assertContent("User-agent: *\nDisallow: /\n");
});
