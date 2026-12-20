<?php

namespace Cottontail\StatamicKit\Testing;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\TestCase;

/**
 * @mixin TestCase
 */
trait SmokeTestsSitemap
{
    /**
     * Exercise the sitemap and its pages through Laravel's local test kernel.
     * Absolute URLs retain their host, scheme and query; no network client is used.
     */
    public function assertEveryRouteInSitemapReturns200(string $sitemap = '/sitemap.xml'): void
    {
        $sitemaps = [];
        $pages = [];

        $this->visitSitemapForSmokeTest($sitemap, $sitemaps, $pages, []);

        $this->assertNotEmpty($pages, "Sitemap [$sitemap] did not contain any page URLs.");
    }

    private function visitSitemapForSmokeTest(string $url, array &$sitemaps, array &$pages, array $ancestors): void
    {
        $this->assertNotContains($url, $ancestors, "Sitemap index cycle detected at [$url].");

        if (isset($sitemaps[$url])) {
            return;
        }

        $sitemaps[$url] = true;
        $ancestors[] = $url;
        $response = $this->get($url);

        $this->assertSame(200, $response->getStatusCode(), "Sitemap [$url] did not return HTTP 200.");

        $xml = $response->getContent();
        $this->assertNotSame('', trim($xml), "Sitemap [$url] is empty.");

        $document = new DOMDocument;
        $previousErrors = libxml_use_internal_errors(true);

        try {
            // No entity substitution or DTD loading. Network access stays disabled.
            $loaded = $document->loadXML($xml, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }

        $this->assertTrue($loaded, "Sitemap [$url] is not valid XML.");
        $this->assertNull($document->doctype, "Sitemap [$url] must not contain a DOCTYPE.");

        $root = $document->documentElement;
        $this->assertContains($root->localName, ['urlset', 'sitemapindex'], "Sitemap [$url] must contain a urlset or sitemapindex root.");

        $namespace = $root->namespaceURI ?? '';
        $this->assertContains($namespace, ['', 'http://www.sitemaps.org/schemas/sitemap/0.9'], "Sitemap [$url] uses an unsupported XML namespace.");

        $xpath = new DOMXPath($document);
        $prefix = '';

        if ($namespace !== '') {
            $xpath->registerNamespace('s', $namespace);
            $prefix = 's:';
        }

        $isIndex = $root->localName === 'sitemapindex';
        $records = $xpath->query('./'.$prefix.($isIndex ? 'sitemap' : 'url'), $root);
        $this->assertGreaterThan(0, $records->length, "Sitemap [$url] contains no ".($isIndex ? 'sitemaps' : 'URLs').'.');

        foreach ($records as $record) {
            $locations = $xpath->query('./'.$prefix.'loc', $record);
            $this->assertSame(1, $locations->length, "Each sitemap record in [$url] must contain exactly one loc.");

            $location = trim($locations->item(0)->textContent);
            $this->assertTrue(
                filter_var($location, FILTER_VALIDATE_URL) !== false
                    && in_array(strtolower(parse_url($location, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true)
                    && parse_url($location, PHP_URL_FRAGMENT) === null,
                "Sitemap [$url] contains an invalid HTTP(S) URL: [$location]."
            );

            if ($isIndex) {
                $this->visitSitemapForSmokeTest($location, $sitemaps, $pages, $ancestors);

                continue;
            }

            if (! isset($pages[$location])) {
                $pages[$location] = true;
                $page = $this->get($location);

                $this->assertSame(200, $page->getStatusCode(), "Sitemap page [$location] did not return HTTP 200.");
            }
        }
    }
}
