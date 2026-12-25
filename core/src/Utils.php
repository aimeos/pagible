<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Models\PageVariant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;


class Utils
{
    /**
     * Request attribute containing the editor name used instead of the user's, e.g. for AI agents.
     *
     * Name of the attribute, not an editor name like AIDRAFT.
     */
    public const EDITOR = 'cms-editor';

    /**
     * Editor name of the drafts saved by AI, e.g. translations and agents.
     */
    public const AIDRAFT = 'AI draft';

    /**
     * Regular expression without delimiters for language codes like "de" or "zh-Hant".
     *
     * Valid codes are also limited to LANGLEN characters, see isValidLang().
     */
    public const LANGCHECK = '[a-z]{2,3}(-[A-Za-z0-9]{2,8})*';

    /**
     * Maximum length of valid language codes.
     */
    public const LANGLEN = 10;

    private static ?\HTMLPurifier $purifier = null;


    /**
     * Returns the editor identifier for the current user.
     *
     * @param object|null $user The authenticated user object
     * @return string The editor set in the Utils::EDITOR request attribute, the user's email, "system" for calls without user inside Permission::system() or the request IP address
     */
    public static function editor( ?object $user = null ) : string
    {
        if( is_string( $name = request()->attributes->get( self::EDITOR ) ) ) {
            return $name;
        }

        if( $user && isset( $user->email ) ) {
            return (string) $user->email;
        }

        return !$user && Hooks::get()->system ? 'system' : (string) request()->ip();
    }


    /**
     * Sanitizes the given HTML text to ensure it is safe for output.
     *
     * @param string|null $text The HTML text to sanitize
     * @return string The sanitized HTML text
     */
    public static function html( ?string $text ) : string
    {
        if( !self::$purifier )
        {
            $config = \HTMLPurifier_Config::createDefault();
            $config->set( 'Attr.AllowedFrameTargets', ['_blank', '_self'] );
            $config->set( 'Attr.AllowedRel', ['nofollow', 'noopener', 'noreferrer', 'sponsored', 'ugc'] );
            $config->set( 'Cache.SerializerPath', sys_get_temp_dir() );

            self::$purifier = new \HTMLPurifier( $config );
        }

        return self::$purifier->purify( (string) $text );
    }


    /**
     * Registers a per-minute rate limiter keyed by the user ID or the client IP.
     *
     * @param string $name Rate limiter name used by the "throttle" middleware
     * @param int $perMinute Maximum number of requests per minute
     * @param bool $user TRUE to key by the authenticated user ID if available, FALSE to key by IP only
     */
    public static function limit( string $name, int $perMinute, bool $user = true ) : void
    {
        RateLimiter::for( $name, fn( $request ) => Limit::perMinute( $perMinute )->by(
            $user ? ( $request->user()?->getAuthIdentifier() ?: $request->ip() ) : $request->ip()
        ) );
    }


    /**
     * Validates an URL, allowing relative paths and absolute http(s) URLs.
     *
     * Rejects protocol-relative URLs (//evil.com), non-http schemes (javascript:, data:),
     * and paths containing control characters.
     *
     * @param string|null $url The URL to validate
     * @param bool $strict Whether to apply strict validation rules
     * @return bool True if the URL is valid, false otherwise
     */
    public static function isValidUrl( ?string $url, bool $strict = true ) : bool
    {
        if( empty( $url ) ) {
            return true;
        }

        if( strlen( $url ) > 2048 ) {
            return false;
        }

        if( ( $parsed = parse_url( $url ) ) === false ) {
            return false;
        }

        // Reject whitespace and control characters in the raw URL
        if( preg_match( '/[\x00-\x20\x7F]/', $url ) ) {
            return false;
        }

        // Reject protocol-relative URLs (//evil.com)
        if( str_starts_with( $url, '//' ) ) {
            return false;
        }

        // Reject traversal segments at every encoding layer so intermediaries can't expose one
        $path = (string) ( $parsed['path'] ?? '' );

        do
        {
            if( preg_match( '~(?:^|[/\\\\])\.\.(?:[/\\\\]|$)~', $path ) ) {
                return false;
            }

            $previous = $path;
            $path = rawurldecode( $path );
        }
        while( $path !== $previous );

        // Relative and absolute paths (no scheme/host) are valid
        if( !$strict && empty( $parsed['scheme'] ) && empty( $parsed['host'] ) ) {
            return true;
        }

        if( empty( $parsed['scheme'] ) || !in_array( $parsed['scheme'], ['http', 'https'] ) ) {
            return false;
        }

        // For http/https URLs, always validate the host
        if( empty( $parsed['host'] ) || !filter_var( $parsed['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ) {
            return false;
        }

        // In strict mode, require the host to resolve to an allowed IP address
        return !$strict || SafeHttp::resolve( $parsed['host'] ) !== null;
    }


    /**
     * Returns the request host if multiple domains are enabled.
     *
     * @return string Request host or empty string if "cms.multidomain" is disabled
     */
    public static function domain() : string
    {
        return self::multidomain() ? request()->getHost() : '';
    }


    /**
     * Returns the page domains of the current tenant.
     *
     * The list is fresh for 60 seconds and refreshed in the background for another
     * 5 minutes if the cache store supports locks, so concurrent requests don't
     * rebuild it at the same time.
     *
     * @return array<int, string> Distinct page domains including the empty domain if used
     */
    public static function domains() : array
    {
        $tenant = Tenancy::value();
        $key = self::domainsKey( $tenant );

        // background refreshes run after the response, so the tenant must not change in between
        $fn = fn() => PageVariant::withoutGlobalScope( \Aimeos\Cms\Scopes\Tenancy::class )
            ->where( 'tenant_id', $tenant )
            ->distinct()
            ->pluck( 'domain' )
            ->map( strval( ... ) )
            ->all();

        // background refreshes need locks, which some stores like APC don't support
        return Cache::getStore() instanceof LockProvider
            ? Cache::flexible( $key, [60, 360], $fn )
            : Cache::remember( $key, 60, $fn );
    }


    /**
     * Drops the cached page domains if the domain isn't part of them yet.
     *
     * @param string $domain Page domain
     * @param string $tenant Tenant ID the domain belongs to
     */
    public static function knowDomain( string $domain, string $tenant ) : void
    {
        if( !self::multidomain() ) {
            return;
        }

        $key = self::domainsKey( $tenant );

        if( !in_array( $domain, (array) Cache::get( $key, [] ), true ) ) {
            Cache::forget( $key );
        }
    }


    /**
     * Tests if pages are served for multiple domains.
     *
     * @return bool TRUE if "cms.multidomain" is enabled
     */
    public static function multidomain() : bool
    {
        return (bool) config( 'cms.multidomain' );
    }


    /**
     * Returns the options of a route group whose routes are available for the page domains.
     *
     * @param array<string, mixed> $options Additional route group options
     * @return array<string, mixed> Route group options including the domain if multiple domains are enabled
     */
    public static function routeGroup( array $options = [] ) : array
    {
        return ( self::multidomain() ? ['domain' => '{domain}', 'where' => ['domain' => '[a-z0-9._:\[\]-]+']] : [] ) + $options;
    }


    /**
     * Returns the frontend URL of a page if the page route of the theme package is available.
     *
     * @param string $path Page URL path
     * @param string|null $domain Page domain, the current host is used if empty
     * @return string|null Absolute page URL or NULL if pages aren't rendered by the CMS
     */
    public static function pageUrl( string $path, ?string $domain = null ) : ?string
    {
        if( !Route::has( 'cms.page' ) ) {
            return null;
        }

        $params = self::multidomain() ? ['domain' => $domain ?: request()->getHost()] : [];
        return route( 'cms.page', $params + ['path' => $path] );
    }


    /**
     * Tests if the value is a valid language code like "de" or "zh-Hant".
     *
     * @param string $code Language code
     * @return bool TRUE if the code is valid
     */
    public static function isValidLang( string $code ) : bool
    {
        return strlen( $code ) <= self::LANGLEN && preg_match( '/^' . self::LANGCHECK . '$/D', $code ) === 1;
    }


    /**
     * Tests if the value is a language code from "cms.locales".
     *
     * @param string $code Language code
     * @return bool TRUE if the code is configured
     */
    public static function isLocale( string $code ) : bool
    {
        return in_array( $code, self::locales(), true );
    }


    /**
     * Returns the languages whose variants are shown for the given language, most preferred first.
     *
     * Regional languages fall back to their parent languages (e.g. "de-CH" to "de") unless their
     * entry in "cms.locales" lists the fallback languages, which replace the derived ones then.
     * Fallback languages not in "cms.locales" are skipped because they can't have variants. The
     * source language of each page is used last by the page queries and isn't part of the list.
     *
     * @param string $lang Language code
     * @return list<string> Language code followed by its fallback languages
     */
    public static function chain( string $lang ) : array
    {
        $languages = self::languages();
        $list = $languages[$lang] ?? [];

        if( !$list )
        {
            // e.g. "zh-Hant-TW" falls back to "zh-Hant" and "zh"
            for( $code = $lang; ( $pos = strrpos( $code, '-' ) ) !== false; )
            {
                $code = substr( $code, 0, $pos );
                $list[] = $code;
            }
        }

        // unlisted languages can't have variants
        $list = array_intersect( $list, array_keys( $languages ) );

        // the codes are added to the page queries as escaped literals, the configured ones are valid
        return array_values( array_unique( [...( self::isValidLang( $lang ) ? [$lang] : [] ), ...$list] ) );
    }


    /**
     * Returns the default language for new pages.
     *
     * @return string The first language from "cms.locales"
     */
    public static function defaultLocale() : string
    {
        return self::locales()[0];
    }


    /**
     * Returns the languages of the current tenant and their fallback languages.
     *
     * "cms.locales" contains comma separated language codes, each optionally followed by its
     * fallback languages after a colon, e.g. "en,de,lb:de|fr". Invalid and duplicate language
     * codes are skipped, the fallback languages are filtered by chain(). The application locale
     * is used if no valid language is configured, e.g. "pt-BR" for "pt_BR".
     *
     * @return non-empty-array<string, list<string>> Listed fallback languages by language code
     */
    private static function languages() : array
    {
        /** @var array<string, array<string, list<string>>> $cache */
        static $cache = [];

        // parsed once per value because chain() is called for each text and page
        $value = strval( Settings::get( 'cms.locales', '' ) );

        if( !isset( $cache[$value] ) )
        {
            $cache[$value] = [];

            foreach( explode( ',', $value ) as $entry )
            {
                [$code, $list] = explode( ':', $entry, 2 ) + [1 => ''];
                $code = trim( $code );

                if( self::isValidLang( $code ) && !isset( $cache[$value][$code] ) ) {
                    $cache[$value][$code] = array_values( array_filter( array_map( trim( ... ), explode( '|', $list ) ) ) );
                }
            }
        }

        if( $cache[$value] ) {
            return $cache[$value];
        }

        // Laravel locales can use underscores like "pt_BR"
        $locale = str_replace( '_', '-', (string) config( 'app.locale', 'en' ) );

        return [self::isValidLang( $locale ) ? $locale : 'en' => []];
    }


    /**
     * Returns the configured language codes.
     *
     * @return non-empty-list<string> Language codes from "cms.locales"
     */
    public static function locales() : array
    {
        return array_keys( self::languages() );
    }


    /**
     * Returns the name of the queue connection used by the CMS jobs.
     */
    public static function queue() : string
    {
        return (string) ( config( 'cms.queue.connection' ) ?: config( 'queue.default' ) );
    }


    /**
     * Returns the CMS job queue name or NULL for the default one.
     */
    public static function queueName() : ?string
    {
        return config( 'cms.queue.name' ) ?: null;
    }


    /**
     * Generates a slug from the given title.
     *
     * @param string $title The title to generate a slug from
     * @return string The generated slug
     */
    public static function slugify( string $title ): string
    {
        $title = (string) preg_replace( '/[?&=%#@!$^*()+=\[\]{}|\\"\'<>;:.,_\s]/u', '-', $title );
        $title = (string) preg_replace( '/-+/', '-', $title );

        return mb_strtolower( trim( $title, '-' ) );
    }


    /**
     * Returns the first text available in the language or its fallback languages.
     *
     * @param object|array<string, mixed>|null $texts Texts by language code
     * @param string $lang Language code
     * @return mixed Text or NULL if none is available
     */
    public static function text( object|array|null $texts, string $lang ) : mixed
    {
        // empty texts are stored as JSON array "[]" by older versions
        $texts = is_array( $texts ) ? (object) $texts : $texts;

        foreach( self::chain( $lang ) as $code )
        {
            if( isset( $texts->{$code} ) ) {
                return $texts->{$code};
            }
        }

        return null;
    }


    /**
     * Returns the text direction of the given language.
     *
     * @param string|null $lang Language tag like "ar" or "ar-EG"
     * @return string "rtl" for right-to-left languages, otherwise "ltr"
     */
    public static function textDir( ?string $lang ) : string
    {
        return in_array( strtok( (string) $lang, '-_' ), ['ar', 'dv', 'fa', 'he', 'ku', 'ur'], true ) ? 'rtl' : 'ltr';
    }


    /**
     * Generates a random ID for the page content element.
     *
     * This ID is a 6-character string that starts with a letter (A-Z, a-z) and is followed by 5 base64url characters.
     * The IDs are only unique within a page, so 6 random characters are enough to make collisions very unlikely
     * even if many IDs are generated at once, e.g. when saving or importing a page.
     *
     * @return string A random 6-character ID for the page content element
     */
    public static function uid(): string
    {
        $base64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
        $bytes = random_bytes( 6 );

        // First character: only A-Z/a-z, others: full 64-character set
        $id = $base64[ord( $bytes[0] ) % 52];

        for( $i = 1; $i < 6; $i++ ) {
            $id .= $base64[ord( $bytes[$i] ) & 63];
        }

        return $id;
    }


    /**
     * Returns the URL of a public file with its modification time as version.
     *
     * Browsers cache published files like theme assets, plugin modules and translation
     * catalogs because their names don't change between releases. The "v" parameter changes
     * when the files are published again, so the new files are loaded. A "{locale}"
     * placeholder matches all locale files and the newest modification time is used.
     *
     * @param string $path File path relative to the public directory, e.g. "vendor/cms/theme/cms.css"
     * @param string|null $url URL to add the version to, the asset URL of the path by default
     * @return string URL with "v" parameter or without if no file exists
     */
    public static function version( string $path, ?string $url = null ) : string
    {
        $url ??= asset( $path );
        $file = public_path( ltrim( $path, '/' ) );
        $files = str_contains( $file, '{locale}' ) ? glob( str_replace( '{locale}', '*', $file ) ) ?: [] : [$file];
        $mtime = max( array_map( fn( $file ) => (int) @filemtime( $file ), $files ) ?: [0] );

        return $mtime ? $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . 'v=' . $mtime : $url;
    }


    /**
     * Returns the cache key of the page domains of a tenant.
     */
    private static function domainsKey( string $tenant ) : string
    {
        return 'cms-domains:' . $tenant;
    }
}
