<?php

namespace Cottontail\StatamicKit\Tests\Feature;

use Cottontail\StatamicKit\Support\AddonRedirects;
use Cottontail\StatamicKit\Tests\TestCase;
use Illuminate\Http\Request;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Statamic\Facades\Site;
use Statamic\Query\ItemQueryBuilder;

// Inject API doubles without defining classes in either addon's namespace.
// The rest of the suite still exercises class_exists with both addons absent.
class AddonRedirectsTest extends TestCase
{
    public static function sources(): array
    {
        return [
            ['/contact', '/contact'], ['/contact', '/contact/'],
            ['/contact/', '/contact'], ['/contact/', '/contact/'],
        ];
    }

    #[DataProvider('sources')]
    public function test_seo_pro_matches_active_redirects_for_the_requested_site(string $source, string $path): void
    {
        $records = collect([
            $this->seoRecord($source, 'other', true, '/wrong-site'),
            $this->seoRecord($source, 'default', false, '/disabled'),
            $this->seoRecord($source, 'default', true, '/destination'),
        ]);
        FakeSeoProFacade::$records = $records;
        $lookup = new AddonRedirects(seoProFacade: FakeSeoProFacade::class);

        $this->assertSame(['destination' => '/destination', 'status' => 302],
            $lookup->find($path, Request::create('http://localhost'.$path)));
        $this->assertNull($lookup->find('/missing', Request::create('http://localhost/missing')));
    }

    #[DataProvider('sources')]
    public function test_aardvark_matches_both_spellings_and_respects_disabled_redirects(string $source, string $path): void
    {
        $repository = Mockery::mock();
        $class = $repository::class;
        $lookup = new AddonRedirects(aardvarkRepository: $class);
        $repository->shouldReceive('getBySource')->andReturnUsing(fn ($candidate) => $candidate === $source
            ? ['target_url' => '/destination', 'status_code' => '301', 'is_active' => true]
            : ['target_url' => '/disabled', 'status_code' => '301', 'is_active' => false]);
        $this->app->bind($class, function ($app, $parameters) use ($repository) {
            $this->assertSame('redirects/manual', $parameters['storage_key']);
            $this->assertSame('default', $parameters['site']->handle());

            return $repository;
        });

        $request = Request::create('http://localhost'.$path);
        $this->assertSame(['destination' => '/destination', 'status' => 301], $lookup->find($path, $request));
        $this->assertNull($lookup->find('/missing', $request));

        config(['aardvark-seo.disable_redirects' => true]);
        $this->assertNull($lookup->find($path, $request));
    }

    public function test_aardvark_uses_the_request_site_and_preserves_its_path_prefix(): void
    {
        Site::setSites([
            'default' => ['url' => '/', 'locale' => 'en'],
            'french' => ['url' => '/fr/', 'locale' => 'fr'],
        ]);
        $repository = Mockery::mock();
        $class = $repository::class;
        $lookup = new AddonRedirects(aardvarkRepository: $class);
        $repository->shouldReceive('getBySource')->with('/contact/')->once()->andReturn([
            'target_url' => '/destination', 'status_code' => 301, 'is_active' => true,
        ]);
        $this->app->bind($class, function ($app, $parameters) use ($repository) {
            $this->assertSame('french', $parameters['site']->handle());

            return $repository;
        });

        $this->assertSame(['destination' => '/fr/destination', 'status' => 301],
            $lookup->find('/fr/contact/', Request::create('http://localhost/fr/contact/')));
    }

    private function seoRecord(string $source, string $site, bool $enabled, string $destination): object
    {
        return new class($source, $site, $enabled, $destination)
        {
            public function __construct(public string $source, public string $site, public bool $enabled, private string $target) {}

            public function destination(): string
            {
                return $this->target;
            }

            public function get(string $key): mixed
            {
                return $this->{$key};
            }

            public function responseCode(): int
            {
                return 302;
            }

            public function usesWildcard(): bool
            {
                return false;
            }
        };
    }
}

class FakeSeoProFacade
{
    public static $records;

    public static function query(): ItemQueryBuilder
    {
        return (new ItemQueryBuilder)->withItems(self::$records);
    }
}
