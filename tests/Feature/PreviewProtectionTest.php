<?php

use Cottontail\StatamicKit\Http\Middleware\InjectNoindex;
use Cottontail\StatamicKit\StaticCaching\NoindexReplacer;
use Cottontail\StatamicKit\Support\PreviewProtection;
use Dom\HTMLDocument;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Statamic\StaticCaching\Cacher;
use Statamic\StaticCaching\Cachers\FileCacher;
use Statamic\StaticCaching\Replacers\CsrfTokenReplacer;
use Statamic\StaticCaching\Replacers\NoCacheReplacer;
use Symfony\Component\HttpFoundation\StreamedResponse;

beforeEach(function (): void {
    $this->cacheDirectory = dirname(__DIR__, 2).'/.phpunit.cache/static-'.uniqid();
    $this->configOverrides = [
        'cottontail-kit.site_env' => null,
        'statamic.static_caching.strategies.full.path' => $this->cacheDirectory,
    ];
    $this->refreshApplication();
    $this->withoutExceptionHandling();
});

afterEach(function (): void {
    File::deleteDirectory($this->cacheDirectory);
});

it('appends the replacer once and preserves existing replacers', function (): void {
    expect(config('statamic.static_caching.replacers'))->toBe([
        CsrfTokenReplacer::class,
        NoCacheReplacer::class,
        NoindexReplacer::class,
    ]);

    // Simulate the persisted registration being loaded before providers boot.
    $this->configOverrides['statamic.static_caching.replacers'] = config('statamic.static_caching.replacers');
    $this->refreshApplication();

    expect(array_count_values(config('statamic.static_caching.replacers'))[NoindexReplacer::class])->toBe(1);
});

it('writes preview protection into the real full-measure file through the replacer alone', function ($siteEnv): void {
    $this->configOverrides['cottontail-kit.site_env'] = $siteEnv;

    $html = '<!DOCTYPE html><html><head><title>Fixture</title></head><body><h1>Fixture</h1></body></html>';
    $this->fixtureRoutes = function () use ($html): void {
        Route::get('/cached-fixture', fn () => response($html))
            ->middleware(['web', 'statamic.web'])
            ->withoutMiddleware(InjectNoindex::class);
    };
    $this->refreshApplication();

    $cacher = app(Cacher::class);
    expect($cacher)->toBeInstanceOf(FileCacher::class);

    $response = $this->get('/cached-fixture')->assertOk();
    if ($siteEnv === 'production') {
        $response->assertHeaderMissing('X-Robots-Tag');
    } else {
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
    $path = $cacher->getFilePath('http://localhost/cached-fixture');
    expect(is_file($path))->toBeTrue();

    $cachedHtml = file_get_contents($path);
    $tag = '<meta name="robots" content="noindex, nofollow">';

    if ($siteEnv === 'production') {
        expect($cachedHtml)->toBe($html)
            ->and($response->getContent())->toBe($html);
    } else {
        expect($cachedHtml)->toContain($tag)
            ->and($response->getContent())->toContain($tag);

        $document = HTMLDocument::createFromString($cachedHtml, LIBXML_NOERROR);
        $meta = $document->getElementsByTagName('head')->item(0)->getElementsByTagName('meta')->item(0);
        expect($meta->getAttribute('content'))->toBe('noindex, nofollow');
    }

    // A second request must be served from the cached file, with no re-render.
    Route::get('/cached-fixture', fn () => throw new RuntimeException('Cache miss'))
        ->middleware(['web', 'statamic.web'])
        ->withoutMiddleware(InjectNoindex::class);
    $cached = $this->get('/cached-fixture')->assertOk()->assertContent($cachedHtml);
    if ($siteEnv === 'production') {
        $cached->assertHeaderMissing('X-Robots-Tag');
    } else {
        $cached->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
})->with([null, '', 'preview', 'staging', 'Production', 'production']);

it('protects plain Laravel web routes only outside production', function ($siteEnv): void {
    $this->configOverrides['cottontail-kit.site_env'] = $siteEnv;
    $html = '<!DOCTYPE html><html><head><title>Laravel</title></head><body>Plain route</body></html>';
    $this->fixtureRoutes = function () use ($html): void {
        Route::get('/plain-laravel', fn () => response($html))->middleware('web');
    };
    $this->refreshApplication();

    $response = $this->get('/plain-laravel')->assertOk();

    if ($siteEnv === 'production') {
        $response->assertContent($html);
    } else {
        expect(substr_count($response->getContent(), '<meta name="robots" content="noindex, nofollow">'))->toBe(1);
    }
})->with(['preview', 'production']);

it('keeps full-measure HTML identical with both middleware groups enabled', function ($siteEnv): void {
    $this->configOverrides['cottontail-kit.site_env'] = $siteEnv;
    $html = '<!DOCTYPE html><html><head><title>Cached</title></head><body>Fixture</body></html>';
    $this->fixtureRoutes = function () use ($html): void {
        Route::get('/combined-cache', fn () => response($html))->middleware(['web', 'statamic.web']);
    };
    $this->refreshApplication();

    $expected = response($html, 200, ['Content-Type' => 'text/html']);
    app(PreviewProtection::class)->apply($expected);
    $this->get('/combined-cache')->assertOk()->assertContent($expected->getContent());

    $path = app(Cacher::class)->getFilePath('http://localhost/combined-cache');
    expect(file_get_contents($path))->toBe($expected->getContent());

    Route::get('/combined-cache', fn () => throw new RuntimeException('Cache miss'))
        ->middleware(['web', 'statamic.web']);
    $this->get('/combined-cache')->assertOk()->assertContent($expected->getContent());
})->with(['preview', 'production']);

it('protects uncached HTML through the statamic web middleware', function ($siteEnv, $strategy, $method): void {
    $this->configOverrides['cottontail-kit.site_env'] = $siteEnv;
    $this->configOverrides['cottontail-kit.static_caching_strategy'] = $strategy;

    $html = '<!DOCTYPE html><html><head><title>Dynamic</title></head><body>Dynamic</body></html>';
    $this->fixtureRoutes = function () use ($html): void {
        Route::match(['GET', 'POST'], '/dynamic-fixture', fn () => response($html, 200, [
            'X-Statamic-Uncacheable' => 'true',
        ]))->middleware(['web', 'statamic.web']);
    };
    $this->refreshApplication();

    $response = $this->call($method, '/dynamic-fixture')->assertOk();

    if ($siteEnv === 'production') {
        $response->assertContent($html);
    } else {
        expect(substr_count($response->getContent(), '<meta name="robots" content="noindex, nofollow">'))->toBe(1);
    }

    expect(File::isDirectory($this->cacheDirectory))->toBeFalse();
})->with([
    'preview uncacheable' => ['preview', 'full', 'GET'],
    'production uncacheable' => ['production', 'full', 'GET'],
    'preview disabled cache' => [null, null, 'GET'],
    'production disabled cache' => ['production', null, 'GET'],
    'preview POST' => ['preview', 'full', 'POST'],
]);

it('adds one real head tag despite fake tags in comments and script strings', function (): void {
    $html = <<<'HTML'
<!DOCTYPE html>
<!-- <head><meta name="robots" content="noindex, nofollow"></head> -->
<html lang="en"><HEAD data-fixture="true"><title>Snow ☃</title>
<script>const example = '<meta name="robots" content="noindex, nofollow">';</script>
<meta name="robots" content="index, follow"></HEAD><body>Fixture</body></html>
HTML;
    $response = response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    $protection = app(PreviewProtection::class);
    $protection->apply($response);
    $protected = $response->getContent();
    $protection->apply($response);

    expect($response->getContent())->toBe($protected);

    $document = HTMLDocument::createFromString($protected, LIBXML_NOERROR);
    $head = $document->getElementsByTagName('head')->item(0);
    expect($head->getElementsByTagName('meta')->length)->toBe(2)
        ->and($head->getElementsByTagName('meta')->item(0)->getAttribute('content'))->toBe('noindex, nofollow')
        ->and($head->getElementsByTagName('title')->item(0)->textContent)->toBe('Snow ☃')
        ->and($head->getElementsByTagName('script')->item(0)->textContent)
        ->toBe('const example = \'<meta name="robots" content="noindex, nofollow">\';');
});

it('creates an omitted head and invalidates stale response metadata', function (): void {
    $response = response('<!DOCTYPE html><html><body>Fixture</body></html>', 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Content-Length' => '10',
        'ETag' => '"before-injection"',
    ]);
    app(PreviewProtection::class)->apply($response);

    expect($response->getContent())->toContain('<head><meta name="robots" content="noindex, nofollow"></head>')
        ->and($response->headers->has('Content-Length'))->toBeFalse()
        ->and($response->headers->has('ETag'))->toBeFalse();
});

it('leaves non-HTML responses unchanged', function ($contentType, $content): void {
    $response = new Response($content, 200, ['Content-Type' => $contentType]);
    app(PreviewProtection::class)->apply($response);

    expect($response->getContent())->toBe($content);
})->with([
    ['application/json', '{"html":"<html><head></head></html>"}'],
    ['application/xml', '<urlset></urlset>'],
    ['text/plain', '<html><head></head></html>'],
    ['text/css', 'body { color: black; }'],
    ['text/html', ''],
]);

it('does not buffer streamed responses', function (): void {
    $response = new StreamedResponse(fn () => throw new RuntimeException('Stream consumed'), 200, [
        'Content-Type' => 'text/html',
    ]);
    app(PreviewProtection::class)->apply($response);

    expect($response->getContent())->toBeFalse();
});

it('does nothing in the cached-response replacement hook', function (): void {
    $html = '<html><head></head><body>Cached</body></html>';
    $response = response($html);
    app(NoindexReplacer::class)->replaceInCachedResponse($response);

    expect($response->getContent())->toBe($html);
});

it('leaves production HTML and response metadata byte-for-byte unchanged', function (): void {
    config(['cottontail-kit.site_env' => 'production']);
    $html = '<!DOCTYPE html><HTML><head></head><body>Production</body></HTML>';
    $response = response($html, 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Content-Length' => (string) strlen($html),
        'ETag' => '"production-tag"',
    ]);
    $headers = $response->headers->all();

    app(PreviewProtection::class)->apply($response);

    expect($response->getContent())->toBe($html)
        ->and($response->headers->all())->toBe($headers);
});
