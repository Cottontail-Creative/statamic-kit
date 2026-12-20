<?php

namespace Cottontail\StatamicKit\Http\Controllers;

use Illuminate\Http\Response;

class RobotsController
{
    public function __invoke(): Response
    {
        $content = "User-agent: *\nDisallow: /\n";

        if (config('cottontail-kit.site_env') === 'production') {
            $content = "User-agent: *\nAllow: /\n";
            $sitemap = config('cottontail-kit.robots.sitemap', '/sitemap.xml');

            if ($sitemap !== null && $sitemap !== '') {
                $content .= 'Sitemap: '.url($sitemap)."\n";
            }
        }

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
