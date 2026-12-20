<?php

namespace Cottontail\StatamicKit\StaticCaching;

use Cottontail\StatamicKit\Support\PreviewProtection;
use Illuminate\Http\Response;
use Statamic\StaticCaching\Replacer;

class NoindexReplacer implements Replacer
{
    public function __construct(private PreviewProtection $protection) {}

    public function prepareResponseToCache(Response $response, Response $initial): void
    {
        $this->protection->apply($response);
        $this->protection->apply($initial);
    }

    public function replaceInCachedResponse(Response $response): void
    {
        // Full-measure files bypass PHP. Protection must already be on disk.
    }
}
