<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cache store
    |--------------------------------------------------------------------------
    |
    | Use the cache store defined in ./config/cache.php to store rendered pages
    | for fast response times.
    |
    */
    'cache' => env( 'CMS_THEME_CACHE', env( 'APP_DEBUG' ) ? 'array' : 'file' ),

    /*
    |--------------------------------------------------------------------------
    | Complete-page render lock
    |--------------------------------------------------------------------------
    |
    | Cache misses for public pages use an atomic lock to prevent duplicate
    | cache writes. The lock TTL is expressed in seconds.
    |
    */
    'lock' => (int) env( 'CMS_THEME_LOCK', 5 ),
    'stale' => (int) env( 'CMS_THEME_STALE', 10 ),

    /*
    |--------------------------------------------------------------------------
    | Theme TTL
    |--------------------------------------------------------------------------
    |
    | Time-to-live (TTL) for cached theme data in seconds. Set to 0 to disable
    | caching.
    |
    */
    'ttl' => env( 'CMS_THEME_TTL', env( 'APP_DEBUG' ) ? 0 : 86400 ),

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy (CSP)
    |--------------------------------------------------------------------------
    |
    | Define additional Content Security Policy (CSP) directives.
    | The default settings already allow loading from the same origin, except
    | for scripts: only the files of the theme are allowed, so uploaded files
    | can't be executed. Add the URLs of your own scripts to "script-src".
    |
    | "media-src" also feeds "img-src" and defaults to the external hosts used
    | by the demo content (Unsplash images, W3C and Mixkit videos) and the Iconify icon
    | API, so it renders out of the box. Override CMS_CSP_MEDIA_SRC
    | to tighten this for production.
    */
    'csp' => [
        'media-src' => env( 'CMS_CSP_MEDIA_SRC', 'https://images.unsplash.com https://media.w3.org https://assets.mixkit.co https://api.iconify.design' ),
        'style-src' => env( 'CMS_CSP_STYLE_SRC', 'https://hcaptcha.com https://*.hcaptcha.com' ),
        'frame-src' => env( 'CMS_CSP_FRAME_SRC', 'https://hcaptcha.com https://*.hcaptcha.com https://www.openstreetmap.org' ),
        'script-src' => env( 'CMS_CSP_SCRIPT_SRC', 'https://hcaptcha.com https://*.hcaptcha.com' ),
        'connect-src' => env( 'CMS_CSP_CONNECT_SRC', 'https://hcaptcha.com https://*.hcaptcha.com' ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Theme storage disk
    |--------------------------------------------------------------------------
    |
    | Filesystem disk for tenant-uploaded themes. Disabled unless configured.
    | Themes on this disk are discovered per-tenant and their views synced
    | to local storage for Blade compilation.
    |
    */
    'disk' => env( 'CMS_THEME_DISK' ),

    /*
    |--------------------------------------------------------------------------
    | Page catch-all route configuration
    |--------------------------------------------------------------------------
    |
    | Configuration array for the catch-all page route. Supports all Laravel
    | route group options such as 'prefix', 'middleware', 'domain', 'where',
    | 'as', etc. Set to null to disable the page route entirely.
    |
    */
    'pageroute' => json_decode( env( 'CMS_PAGEROUTE', '{}' ), true ),

    /*
    |--------------------------------------------------------------------------
    | Minimum search term length
    |--------------------------------------------------------------------------
    |
    | Minimum number of characters accepted by the public search form and
    | endpoint. Limited to 1-10.
    |
    */
    'min-search' => max( 1, min( (int) env( 'CMS_SEARCH_MIN', 2 ), 10 ) ),

    /*
    |--------------------------------------------------------------------------
    | Sitemap URL path
    |--------------------------------------------------------------------------
    |
    | The URL path prefix for the XML sitemap. The sitemap index will be
    | available at /{sitemap}.xml, news at /{sitemap}-news.xml and chunks at
    | /{sitemap}-{page}.xml.
    |
    */
    'sitemap' => env( 'CMS_SITEMAP', 'sitemap' ),

    /*
    |--------------------------------------------------------------------------
    | Frontend watch events
    |--------------------------------------------------------------------------
    |
    | Enables structured audit events for frontend search queries and contact
    | submissions when "cms.watch.channel" is configured. Pulse observations are
    | listener-driven and don't require this flag.
    |
    */
    'watch' => env( 'CMS_THEME_WATCH', false ),
];
