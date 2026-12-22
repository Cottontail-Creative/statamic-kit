<?php

namespace Cottontail\StatamicKit\Support;

use Illuminate\Http\Request;
use Justkidding96\AardvarkSeo\Redirects\Repositories\RedirectsRepository;
use Statamic\Facades\Data;
use Statamic\Facades\Site;
use Statamic\SeoPro\Facades\Redirect;
use Statamic\SeoPro\Redirects\WildcardUrlMatcher;
use Statamic\Sites\Site as SiteInstance;

class AddonRedirects
{
    public function __construct(
        private string $seoProFacade = Redirect::class,
        private string $aardvarkRepository = RedirectsRepository::class,
    ) {}

    /** @return array{destination: string, status: int}|null */
    public function find(string $path, Request $request): ?array
    {
        $site = Site::findByUrl($request->getUri()) ?? Site::default();
        $prefix = rtrim(parse_url($site->url(), PHP_URL_PATH) ?? '', '/');
        $relative = $prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix.'/'))
            ? substr($path, strlen($prefix)) ?: '/'
            : $path;

        return $this->seoPro($relative, $site)
            ?? $this->aardvark($relative, $path, $prefix, $site);
    }

    private function variations(string $path): array
    {
        $slashless = rtrim($path, '/') ?: '/';

        return array_values(array_unique([$path, $slashless, rtrim($slashless, '/').'/']));
    }

    private function seoPro(string $path, SiteInstance $site): ?array
    {
        if (! class_exists($this->seoProFacade)) {
            return null;
        }

        foreach ($this->variations($path) as $source) {
            $redirect = $this->seoProFacade::query()
                ->where('source', $source)
                ->where('site', $site->handle())
                ->where('enabled', true)
                ->first();

            if ($redirect) {
                break;
            }
        }

        if (! $redirect && class_exists(WildcardUrlMatcher::class)) {
            $redirect = $this->seoProFacade::query()
                ->where('site', $site->handle())
                ->where('enabled', true)
                ->where('source', 'LIKE', '%*%')
                ->get()
                ->first(fn ($redirect) => WildcardUrlMatcher::match($redirect->source(), $path) !== null);
        }

        if (! $redirect) {
            return null;
        }

        $destination = $redirect->destination();

        if ($redirect->usesWildcard()) {
            $destination = WildcardUrlMatcher::resolveDestination($destination, WildcardUrlMatcher::match($redirect->source(), $path));
        }

        if (str_starts_with($destination, 'entry::')) {
            $destination = Data::find($destination)?->absoluteUrl();
        }

        return $this->result($destination, $redirect->responseCode());
    }

    private function aardvark(string $relative, string $path, string $prefix, SiteInstance $site): ?array
    {
        if (config('aardvark-seo.disable_redirects') || ! class_exists($this->aardvarkRepository)) {
            return null;
        }

        $repository = app()->makeWith($this->aardvarkRepository, ['storage_key' => 'redirects/manual', 'site' => $site]);

        foreach (array_unique([...$this->variations($relative), ...$this->variations($path)]) as $source) {
            $redirect = $repository->getBySource($source);

            if (! ($redirect['is_active'] ?? false)) {
                continue;
            }

            $destination = $redirect['target_url'];

            if ($prefix !== '' && str_starts_with($destination, '/') && ! str_starts_with($destination, '//')
                && $destination !== $prefix && ! str_starts_with($destination, $prefix.'/')) {
                $destination = $prefix.$destination;
            }

            return $this->result($destination, $redirect['status_code']);
        }

        return null;
    }

    private function result(?string $destination, mixed $status): ?array
    {
        if (! $destination || ! in_array((int) $status, [301, 302, 303, 307, 308], true)) {
            return null;
        }

        return ['destination' => $destination, 'status' => (int) $status];
    }
}
