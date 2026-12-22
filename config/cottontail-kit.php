<?php

return [
    // Only this exact value opts a site into production indexing.
    'site_env' => env('SITE_ENV'),

    // Opt in to slashless URLs and early SEO-addon redirects.
    'redirect_trailing_slash' => env('COTTONTAIL_REDIRECT_TRAILING_SLASH', false),

    'robots' => [
        // Disable only when the site provides its own robots route.
        'enabled' => true,
        // Resolve the default path to an absolute URL at request time, after
        // Laravel has booted. Null or an empty string omits the sitemap line.
        'sitemap' => env('COTTONTAIL_SITEMAP_URL', '/sitemap.xml'),
    ],

    // These values are applied to Statamic before its providers boot.
    // The control panel and Pro edition both require an explicit opt-in.
    'cp_enabled' => env('CP_ENABLED', false),
    'pro_enabled' => env('STATAMIC_PRO_ENABLED', false),

    // Set the environment variable to "null" to disable static caching.
    // Statamic supplies the full strategy's file driver and public/static path.
    'static_caching_strategy' => env('STATAMIC_STATIC_CACHING_STRATEGY', 'full'),
];
