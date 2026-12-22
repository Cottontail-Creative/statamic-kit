<?php

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Statamic\Facades\Blink;
use Statamic\StaticCaching\Cacher;
use Statamic\StaticCaching\Cachers\ApplicationCacher;

beforeEach(function (): void {
    $this->configOverrides = [
        'cottontail-kit.site_env' => null,
        'cottontail-kit.static_caching_strategy' => null,
    ];
    $this->refreshApplication();
});

it('changes only the robots header outside exact production', function ($siteEnv, string $contentType, string $content): void {
    config(['cottontail-kit.site_env' => $siteEnv]);
    $response = new Response($content, 200, [
        'Content-Type' => $contentType,
        'Content-Length' => (string) strlen($content),
        'ETag' => '"original"',
        'X-Robots-Tag' => ['index, follow', 'max-image-preview:large'],
    ]);
    $expectedHeaders = $response->headers->all();
    if ($siteEnv !== 'production') {
        $expectedHeaders['x-robots-tag'] = ['noindex, nofollow'];
    }

    // Exercise the registered listener and prove repeated handling is harmless.
    Event::dispatch(new RequestHandled(Request::create('/fixture'), $response));
    Event::dispatch(new RequestHandled(Request::create('/fixture'), $response));

    expect($response->getContent())->toBe($content)
        ->and($response->headers->all())->toBe($expectedHeaders)
        ->and($response->getStatusCode())->toBe(200);
})->with([null, '', 'preview', 'staging', 'Production', 'production'])->with([
    ['application/json', '{"message":"unchanged"}'],
    ['application/xml', '<?xml version="1.0"?><feed><title>Feed</title></feed>'],
    ['text/html', '<!DOCTYPE html><HTML><head></head><body>Unchanged</body></HTML>'],
]);

it('marks every kernel response including routes outside the web groups', function (string $siteEnv, string $uri, int $status): void {
    $this->configOverrides['cottontail-kit.site_env'] = $siteEnv;
    $this->fixtureRoutes = function (): void {
        // Deliberately no web/statamic.web middleware on these routes.
        Route::get('/fixture-json', fn () => response()->json(['message' => 'unchanged']));
        Route::get('/fixture-xml', fn () => response('<feed/>', 200, ['Content-Type' => 'application/atom+xml']));
        Route::get('/fixture-redirect', fn () => redirect('/fixture-json'));
        Route::get('/fixture-error', fn () => abort(404));
        Route::get('/fixture-empty', fn () => response('', 204));
        Route::get('/fixture-file', fn () => response()->file(__FILE__));
    };
    $this->refreshApplication();

    $response = $this->get($uri)->assertStatus($status);
    if ($siteEnv === 'production') {
        $response->assertHeaderMissing('X-Robots-Tag');
    } else {
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    if ($uri === '/fixture-json') {
        $response->assertContent('{"message":"unchanged"}');
    } elseif ($uri === '/fixture-xml') {
        $response->assertContent('<feed/>');
    }
})->with(['preview', 'production'])->with([
    ['/fixture-json', 200], ['/fixture-xml', 200], ['/fixture-redirect', 302],
    ['/fixture-error', 404], ['/fixture-empty', 204], ['/fixture-file', 200], ['/robots.txt', 200],
]);

it('marks streamed responses without consuming or changing the stream', function (string $siteEnv, string $contentType): void {
    $this->configOverrides['cottontail-kit.site_env'] = $siteEnv;
    $calls = 0;
    $this->fixtureRoutes = function () use (&$calls, $contentType): void {
        Route::get('/fixture-stream', function () use (&$calls, $contentType) {
            return response()->stream(function () use (&$calls): void {
                $calls++;
                echo 'first chunk';
                echo ' second chunk';
            }, 200, ['Content-Type' => $contentType, 'X-Robots-Tag' => 'index, follow']);
        })->middleware(['web', 'statamic.web']);
    };
    $this->refreshApplication();

    $response = $this->get('/fixture-stream')->assertOk()
        ->assertHeader('X-Robots-Tag', $siteEnv === 'production' ? 'index, follow' : 'noindex, nofollow');
    expect($calls)->toBe(0)
        ->and($response->getContent())->toBeFalse();

    // Only the test consumes the stream, after the kernel has returned it.
    expect($response->streamedContent())->toBe('first chunk second chunk')
        ->and($calls)->toBe(1);
})->with(['preview', 'production'])->with(['text/html', 'application/xml', 'application/json']);

it('marks uncached and cached non-HTML responses without changing their content', function (string $siteEnv, string $contentType, string $content): void {
    $this->configOverrides['cottontail-kit.site_env'] = $siteEnv;
    $this->configOverrides['cottontail-kit.static_caching_strategy'] = 'half';
    $this->fixtureRoutes = function () use ($contentType, $content): void {
        Route::get('/fixture-cached', fn () => response($content, 200, [
            'Content-Type' => $contentType,
            'ETag' => '"cached"',
            'X-Robots-Tag' => 'index, follow',
        ]))->middleware(['web', 'statamic.web']);
    };
    $this->refreshApplication();
    expect(app(Cacher::class))->toBeInstanceOf(ApplicationCacher::class);

    $expectedHeader = $siteEnv === 'production' ? 'index, follow' : 'noindex, nofollow';
    $this->get('/fixture-cached')->assertOk()->assertContent($content)
        ->assertHeader('X-Robots-Tag', $expectedHeader)->assertHeader('ETag', '"cached"');

    Route::get('/fixture-cached', fn () => throw new RuntimeException('Unexpected cache miss'))
        ->middleware(['web', 'statamic.web']);
    Blink::flush();
    $this->get('/fixture-cached')->assertOk()->assertContent($content)
        ->assertHeader('X-Robots-Tag', $expectedHeader)->assertHeader('ETag', '"cached"');

    // The header follows the current environment and never contaminates the
    // cached response. Switching back to production retains the site's header.
    config(['cottontail-kit.site_env' => 'preview']);
    Blink::flush();
    $this->get('/fixture-cached')->assertOk()->assertContent($content)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    config(['cottontail-kit.site_env' => 'production']);
    Blink::flush();
    $this->get('/fixture-cached')->assertOk()->assertContent($content)
        ->assertHeader('X-Robots-Tag', 'index, follow');
})->with(['preview', 'production'])->with([
    ['application/json', '{"message":"cached"}'],
    ['application/rss+xml', '<?xml version="1.0"?><rss><channel><title>Cached</title></channel></rss>'],
]);
