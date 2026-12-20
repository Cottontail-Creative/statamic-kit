<?php

use Cottontail\StatamicKit\Testing\SmokeTestsSitemap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\AssertionFailedError;

uses(SmokeTestsSitemap::class);

it('checks namespaced sitemap pages through the local kernel with hosts and queries intact', function (): void {
    $requests = [];
    $this->fixtureRoutes = function () use (&$requests): void {
        Route::get('/sitemap.xml', fn () => response(<<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
    <url><loc>https://example.test/first</loc><image:image><image:loc>https://images.test/ignored.jpg</image:loc></image:image></url>
    <url><loc>https://example.test/search?q=one&amp;page=2</loc></url>
</urlset>
XML, 200, ['Content-Type' => 'application/xml']));
        Route::get('/first', function (Request $request) use (&$requests) {
            $requests[] = $request->fullUrl();

            return 'First';
        });
        Route::get('/search', function (Request $request) use (&$requests) {
            $requests[] = $request->fullUrl();

            return 'Search';
        });
    };
    $this->refreshApplication();

    $this->assertEveryRouteInSitemapReturns200();

    expect($requests)->toBe(['https://example.test/first', 'https://example.test/search?page=2&q=one']);
});

it('walks nested sitemap indexes and checks repeated pages only once', function (): void {
    $pageHits = 0;
    $sitemapHits = 0;
    $this->fixtureRoutes = function () use (&$pageHits, &$sitemapHits): void {
        Route::get('/sitemap.xml', fn () => response(<<<'XML'
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <sitemap><loc>http://localhost/nested.xml</loc></sitemap>
    <sitemap><loc>http://localhost/pages.xml</loc></sitemap>
</sitemapindex>
XML));
        Route::get('/nested.xml', fn () => response('<sitemapindex><sitemap><loc>http://localhost/pages.xml</loc></sitemap></sitemapindex>'));
        Route::get('/pages.xml', function () use (&$sitemapHits) {
            $sitemapHits++;

            return response('<urlset><url><loc>http://localhost/page</loc></url><url><loc>http://localhost/page</loc></url></urlset>');
        });
        Route::get('/page', function () use (&$pageHits) {
            $pageHits++;

            return 'Page';
        });
    };
    $this->refreshApplication();

    $this->assertEveryRouteInSitemapReturns200();

    expect($pageHits)->toBe(1)->and($sitemapHits)->toBe(1);
});

it('supports a custom sitemap path and XML without a namespace', function (): void {
    $this->fixtureRoutes = function (): void {
        Route::get('/custom-map.xml', fn () => response('<urlset><url><loc>http://localhost/page</loc></url></urlset>'));
        Route::get('/page', fn () => 'Page');
    };
    $this->refreshApplication();

    $this->assertEveryRouteInSitemapReturns200('/custom-map.xml');
});

it('fails with the exact page URL for redirects and error responses', function ($status): void {
    $this->fixtureRoutes = function () use ($status): void {
        Route::get('/sitemap.xml', fn () => response('<urlset><url><loc>http://localhost/broken</loc></url></urlset>'));
        Route::get('/broken', fn () => response('Broken', $status));
    };
    $this->refreshApplication();

    expect(fn () => $this->assertEveryRouteInSitemapReturns200())
        ->toThrow(AssertionFailedError::class, 'Sitemap page [http://localhost/broken] did not return HTTP 200.');
})->with([301, 404, 500]);

it('fails when a child sitemap is unavailable', function (): void {
    $this->fixtureRoutes = function (): void {
        Route::get('/sitemap.xml', fn () => response('<sitemapindex><sitemap><loc>http://localhost/missing.xml</loc></sitemap></sitemapindex>'));
        Route::get('/missing.xml', fn () => response('Missing', 404));
    };
    $this->refreshApplication();

    expect(fn () => $this->assertEveryRouteInSitemapReturns200())
        ->toThrow(AssertionFailedError::class, 'Sitemap [http://localhost/missing.xml] did not return HTTP 200.');
});

it('rejects invalid or empty sitemaps instead of silently passing', function ($xml, $message): void {
    $this->fixtureRoutes = function () use ($xml): void {
        Route::get('/sitemap.xml', fn () => response($xml, 200, ['Content-Type' => 'application/xml']));
    };
    $this->refreshApplication();

    expect(fn () => $this->assertEveryRouteInSitemapReturns200())
        ->toThrow(AssertionFailedError::class, $message);
})->with([
    'empty response' => ['', 'is empty'],
    'malformed XML' => ['<urlset><url>', 'is not valid XML'],
    'HTML response' => ['<html><body>Oops</body></html>', 'must contain a urlset or sitemapindex root'],
    'empty sitemap' => ['<urlset/>', 'contains no URLs'],
    'empty index' => ['<sitemapindex/>', 'contains no sitemaps'],
    'missing location' => ['<urlset><url/></urlset>', 'must contain exactly one loc'],
    'non-HTTP location' => ['<urlset><url><loc>file:///tmp/unused</loc></url></urlset>', 'invalid HTTP(S) URL'],
    'DTD' => ['<!DOCTYPE urlset [<!ENTITY example "unused">]><urlset/>', 'must not contain a DOCTYPE'],
]);

it('detects recursive sitemap index cycles', function (): void {
    $this->fixtureRoutes = function (): void {
        Route::get('/sitemap.xml', fn () => response('<sitemapindex><sitemap><loc>http://localhost/loop.xml</loc></sitemap></sitemapindex>'));
        Route::get('/loop.xml', fn () => response('<sitemapindex><sitemap><loc>http://localhost/loop.xml</loc></sitemap></sitemapindex>'));
    };
    $this->refreshApplication();

    expect(fn () => $this->assertEveryRouteInSitemapReturns200())
        ->toThrow(AssertionFailedError::class, 'Sitemap index cycle detected at [http://localhost/loop.xml].');
});
