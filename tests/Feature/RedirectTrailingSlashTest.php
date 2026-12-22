<?php

use Cottontail\StatamicKit\Http\Middleware\RedirectTrailingSlash;
use Cottontail\StatamicKit\Support\AddonRedirects;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Statamic\Facades\Blink;
use Statamic\StaticCaching\Cacher;
use Statamic\StaticCaching\Cachers\FileCacher;

function slashRequest(string $uri, string $method = 'GET'): TestResponse
{
    // Laravel's test URL builder trims slashes; send the actual wire URI.
    Blink::flush();
    $request = Request::create('http://localhost'.$uri, $method);
    $kernel = app(Kernel::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return TestResponse::fromBaseResponse($response);
}

beforeEach(function (): void {
    $this->cacheDirectory = dirname(__DIR__, 2).'/.phpunit.cache/redirects-'.uniqid();
    $this->configOverrides = [
        'cottontail-kit.redirect_trailing_slash' => true,
        'cottontail-kit.static_caching_strategy' => null,
        'statamic.static_caching.strategies.full.path' => $this->cacheDirectory,
    ];
    $this->fixtureRoutes = function (): void {
        Route::any('/contact', fn () => response('Contact'))->middleware(['web', 'statamic.web']);
        Route::get('/', fn () => response('Home'))->middleware('web');
        Route::get('/destination', fn () => response('Destination'))->middleware('web');
    };
    $this->refreshApplication();
    $this->withoutExceptionHandling();
});

afterEach(function (): void {
    File::deleteDirectory($this->cacheDirectory);
});

it('normalizes slashes in one 301 and preserves the wire query', function (string $method, string $query): void {
    slashRequest('/contact/'.$query, $method)->assertStatus(301)->assertRedirect('/contact'.$query);
    slashRequest('/contact'.$query, $method)->assertOk();
})->with(['GET', 'HEAD'])->with(['', '?page=2', '?z=1&a=hello+world&a=again&x=%2f', '?0']);

it('leaves the root and unsafe methods untouched without looking up redirects', function (string $uri, string $method): void {
    $this->mock(AddonRedirects::class)->shouldNotReceive('find');
    slashRequest($uri, $method)->assertOk()->assertHeaderMissing('Location');
})->with([
    ['/', 'GET'], ['/?page=2', 'HEAD'], ['/contact/', 'POST'],
    ['/contact/', 'PUT'], ['/contact/', 'PATCH'], ['/contact/', 'DELETE'], ['/contact/', 'OPTIONS'],
]);

it('keeps existing sites unchanged until they opt in', function (): void {
    unset($this->configOverrides['cottontail-kit.redirect_trailing_slash']);
    $this->refreshApplication();

    expect(config('cottontail-kit.redirect_trailing_slash'))->toBeFalse();
    slashRequest('/contact/')->assertOk();
    expect(app('router')->getMiddlewareGroups()['web'])->not->toContain(RedirectTrailingSlash::class);
});

it('resolves addon redirects before a source that still renders and collapses local chains', function (string $uri): void {
    $this->mock(AddonRedirects::class, function ($mock): void {
        $mock->shouldReceive('find')->andReturnUsing(fn ($path) => match (rtrim($path, '/')) {
            '/contact' => ['destination' => '/old-destination', 'status' => 302],
            '/old-destination' => ['destination' => '/destination', 'status' => 301],
            default => null,
        });
    });

    slashRequest($uri.'?page=2')->assertStatus(302)->assertRedirect('/destination?page=2');
    slashRequest('/destination?page=2')->assertOk()->assertSee('Destination');
})->with(['/contact', '/contact/']);

it('keeps destination queries and fragments when appending the incoming query', function (): void {
    $this->mock(AddonRedirects::class)->shouldReceive('find')->once()->andReturn([
        'destination' => 'https://example.com/new?from=legacy#section', 'status' => 301,
    ]);

    slashRequest('/contact/?page=2')->assertStatus(301)
        ->assertRedirect('https://example.com/new?from=legacy&page=2#section');
});

it('does not emit an addon redirect cycle', function (string $uri): void {
    $this->mock(AddonRedirects::class)->shouldReceive('find')->andReturnUsing(fn ($path) => [
        'destination' => rtrim($path, '/') === '/contact' ? '/loop' : '/contact', 'status' => 301,
    ]);

    if (str_ends_with($uri, '/')) {
        slashRequest($uri)->assertStatus(301)->assertRedirect('/contact');
    } else {
        slashRequest($uri)->assertOk();
    }
})->with(['/contact', '/contact/']);

it('runs before real full-measure cache hits in either provider order', function (bool $kitFirst, array $groups): void {
    $this->kitFirst = $kitFirst;
    $this->configOverrides['cottontail-kit.redirect_trailing_slash'] = false;
    $this->configOverrides['cottontail-kit.static_caching_strategy'] = 'full';
    $this->fixtureRoutes = function () use ($groups): void {
        Route::get('/contact', fn () => response('<html><head></head><body>Cached contact</body></html>'))->middleware($groups);
        Route::get('/destination', fn () => response('Destination'))->middleware($groups);
    };
    $this->refreshApplication();

    $cacher = app(Cacher::class);
    expect($cacher)->toBeInstanceOf(FileCacher::class);
    slashRequest('/contact')->assertOk();
    slashRequest('/contact/')->assertOk();
    $file = $cacher->getFilePath('http://localhost/contact');
    expect(is_file($file))->toBeTrue();
    expect(is_file($cacher->getFilePath('http://localhost/contact/')))->toBeTrue();

    // Enable against files left by the old policy, including a slashed URL.
    $this->configOverrides['cottontail-kit.redirect_trailing_slash'] = true;
    $this->refreshApplication();

    Route::get('/contact', fn () => throw new RuntimeException('Unexpected render'))->middleware($groups);
    slashRequest('/contact')->assertOk()->assertContent(file_get_contents($file));
    slashRequest('/contact/')->assertStatus(301)->assertRedirect('/contact');

    $this->mock(AddonRedirects::class)->shouldReceive('find')->andReturnUsing(fn ($path) => rtrim($path, '/') === '/contact' ? ['destination' => '/destination', 'status' => 301] : null);

    slashRequest('/contact/')->assertStatus(301)->assertRedirect('/destination');
    slashRequest('/contact', 'HEAD')->assertStatus(301)->assertRedirect('/destination');
    slashRequest('/destination')->assertOk();
})->with([true, false])->with([
    'both groups' => [['web', 'statamic.web']],
    'Statamic group alone' => [['statamic.web']],
]);
