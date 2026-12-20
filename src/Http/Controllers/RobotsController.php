<?php

namespace Cottontail\StatamicKit\Http\Controllers;

use Illuminate\Http\Response;

class RobotsController
{
    public function __invoke(): Response
    {
        // A stale preview route cache must never emit an allow-all response.
        // Rebuild config, route and static caches when SITE_ENV changes.
        abort_if(config('cottontail-kit.site_env') === 'production', 404);

        return response("User-agent: *\nDisallow: /\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
