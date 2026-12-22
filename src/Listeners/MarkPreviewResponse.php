<?php

namespace Cottontail\StatamicKit\Listeners;

use Illuminate\Foundation\Http\Events\RequestHandled;

class MarkPreviewResponse
{
    public function handle(RequestHandled $event): void
    {
        if (config('cottontail-kit.site_env') !== 'production') {
            $event->response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
    }
}
