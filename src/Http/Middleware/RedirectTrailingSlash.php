<?php

namespace Cottontail\StatamicKit\Http\Middleware;

use Closure;
use Cottontail\StatamicKit\Support\AddonRedirects;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectTrailingSlash
{
    public function __construct(private AddonRedirects $redirects) {}

    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->getPathInfo();

        if (! in_array($request->method(), ['GET', 'HEAD'], true) || $path === '/') {
            return $next($request);
        }

        $target = $path;
        $status = null;
        $seen = [];

        // Collapse local redirect chains without making HTTP requests. A cycle
        // or an excessive chain falls back to ordinary slash normalization.
        for ($hops = 0; $hops < 20; $hops++) {
            $key = rtrim($target, '/') ?: '/';

            if (isset($seen[$key])) {
                $status = null;
                break;
            }

            $seen[$key] = true;
            $redirect = $this->redirects->find($target, $request);

            if ($redirect === null) {
                break;
            }

            $status ??= $redirect['status'];
            $target = $redirect['destination'];

            // External destinations and targets with their own query/fragment
            // are terminal; their remaining URL semantics belong to the addon.
            if (! str_starts_with($target, '/') || str_starts_with($target, '//') || strpbrk($target, '?#') !== false) {
                break;
            }

            if ($hops === 19) {
                $status = null;
            }
        }

        if ($status === null) {
            if (! str_ends_with($path, '/')) {
                return $next($request);
            }

            // Keep generated targets local even for a path beginning with //.
            $target = '/'.trim($path, '/');
            $status = 301;
        }

        $query = $request->server->get('QUERY_STRING');

        if ($query !== null && $query !== '') {
            [$target, $fragment] = array_pad(explode('#', $target, 2), 2, null);
            $target .= (str_contains($target, '?') ? '&' : '?').$query;
            $target .= $fragment === null ? '' : '#'.$fragment;
        }

        return redirect($target, $status);
    }
}
