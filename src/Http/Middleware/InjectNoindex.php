<?php

namespace Cottontail\StatamicKit\Http\Middleware;

use Closure;
use Cottontail\StatamicKit\Support\PreviewProtection;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InjectNoindex
{
    public function __construct(private PreviewProtection $protection) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $this->protection->apply($response);

        return $response;
    }
}
