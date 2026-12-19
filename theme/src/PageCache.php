<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms;

use Closure;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Symfony\Component\HttpFoundation\AcceptHeader;


class PageCache
{
    /**
     * Tests whether a response is publicly cacheable (public, not private, not no-store).
     */
    public static function cacheable( Response $response ) : bool
    {
        $headers = $response->headers;

        return $headers->hasCacheControlDirective( 'public' )
            && !$headers->hasCacheControlDirective( 'private' )
            && !$headers->hasCacheControlDirective( 'no-store' );
    }


    /**
     * Invalidates the cached responses for tenant- and domain-bound page paths.
     *
     * The pages of visitors with access links depend on the granted pages, the navigation and the access
     * rules of all pages, so all of them are invalidated by a new epoch of the tenant.
     *
     * @param list<string> $paths
     */
    public static function invalidate( string $domain, array $paths, string $tenant ) : void
    {
        $keys = array_map(
            fn( string $path ) => self::routeKey( $tenant, $domain, $path ),
            $paths,
        );

        if( $keys ) {
            self::store()->deleteMultiple( array_values( array_unique( $keys ) ) );
        }

        self::epoch( $tenant, true );
    }


    /**
     * Returns the Cache-Control header value of public pages shared caches may store.
     *
     * @param int $maxage Seconds shared caches may serve the page
     */
    public static function policy( int $maxage ) : string
    {
        return "public, s-maxage={$maxage}, max-age=0, must-revalidate";
    }


    /**
     * Returns the Cache-Control header value of pages for visitors with access links.
     *
     * Only the browser of the visitor may store them, and it must revalidate them on each request
     * because the URL is the same for editors and logged in users. Unchanged pages are answered
     * with "304 Not Modified" and renew the cookie for the private files of the page.
     */
    public static function privatePolicy() : string
    {
        return 'private, no-cache';
    }


    /**
     * Returns a cached response or renders and stores it on a cache miss.
     *
     * A contending request receives a stale entry when available. On a cold miss,
     * it waits for the renderer and rechecks the cache before rendering itself.
     *
     * @param Closure(): mixed $renderFn
     */
    public static function remember( Closure $renderFn, Models\PageView|string $page, string $domain = '' ) : mixed
    {
        $key = self::key( $page, $domain );
        $lock = self::renderLock( $key );

        if( !$lock->get() )
        {
            if( $response = self::cachedResponse( $key ) ) {
                return $response;
            }

            try {
                return $lock->block( self::lockLifetime() + 1, fn() => self::refresh( $key, $renderFn ) );
            } catch( LockTimeoutException ) {
                return self::cachedResponse( $key ) ?? $renderFn();
            }
        }

        try {
            return self::refresh( $key, $renderFn );
        } finally {
            $lock->release();
        }
    }


    /**
     * Returns a cached response of a restricted page or renders and stores it on a cache miss.
     *
     * The entries are only served by the application, the responses stay private so shared caches
     * never store them. Visitors seeing different content (e.g. other pages in the navigation) must
     * use different scopes. The entries are never served when stale.
     *
     * @param Closure(): mixed $renderFn
     * @param string $page Route path
     * @param string $domain Requested domain
     * @param string $scope Identifies the visitors who see the same content
     * @param int $minutes Minutes the page may be cached
     * @param bool $lookup False if the cache has been checked by restrictedResponse() before
     */
    public static function restricted( Closure $renderFn, string $page, string $domain, string $scope, int $minutes, bool $lookup = true ) : mixed
    {
        if( ( $seconds = $minutes * 60 ) < 1 ) {
            return $renderFn();
        }

        if( $lookup && ( $response = self::restrictedResponse( $page, $domain, $scope ) ) ) {
            return $response;
        }

        $key = self::restrictedKey( $page, $domain, $scope );
        $lock = self::renderLock( $key );

        $render = function( bool $check ) use ( $renderFn, $page, $domain, $scope, $key, $seconds ) : mixed {
            if( $check && ( $response = self::restrictedResponse( $page, $domain, $scope ) ) ) {
                return $response;
            }

            $response = $renderFn();

            // redirects aren't cached and errors are thrown
            if( $response instanceof Response )
            {
                // the files of restricted pages are only delivered to visitors with the cookie of the page
                $freshUntil = time() + $seconds;

                self::put( $key, $response, $freshUntil, $seconds, FileResponse::rendering() );
                $response->setEtag( self::etag( $key, $freshUntil ), true );
            }

            return $response;
        };

        if( $lock->get() )
        {
            try {
                return $render( false );
            } finally {
                $lock->release();
            }
        }

        // concurrent requests wait for the first rendering and get the cached page instead of rendering it too
        try {
            return $lock->block( self::lockLifetime() + 1, fn() => $render( true ) );
        } catch( LockTimeoutException ) {
            return $render( true );
        }
    }


    /**
     * Returns the fresh cached response of a restricted page with the cookie for its private files.
     *
     * Browsers with the same version of the page get an empty "304 Not Modified" response.
     *
     * @param string $page Route path
     * @param string $domain Requested domain
     * @param string $scope Identifies the visitors who see the same content
     */
    public static function restrictedResponse( string $page, string $domain, string $scope ) : ?Response
    {
        $key = self::restrictedKey( $page, $domain, $scope );
        $entry = self::store()->get( $key );

        if( !is_array( $entry ) || !is_int( $freshUntil = $entry['freshUntil'] ?? null ) || $freshUntil <= time() ) {
            return null;
        }

        $etag = self::etag( $key, $freshUntil );
        $response = ( new Response() )->setEtag( $etag, true );

        // the browser still has the page, so it's neither decoded nor sent again
        if( $response->isNotModified( request() ) ) {
            $response->header( 'Vary', 'Accept-Encoding' );
        } elseif( $response = self::cachedResponse( $key, entry: $entry ) ) {
            $response->setEtag( $etag, true )->headers->remove( 'Expires' );
        } else {
            return null;
        }

        // only served by the application, shared caches must never store them
        $response->headers->set( 'Cache-Control', self::privatePolicy() );

        if( $grant = FileResponse::parse( $entry['grant'] ?? null ) ) {
            $response->headers->setCookie( FileResponse::cookie( ...$grant ) );
        }

        return $response;
    }


    /**
     * Returns a cached complete-page response.
     *
     * @param Models\PageView|string $page Page model or route path
     */
    public static function response( Models\PageView|string $page, string $domain = '', bool $fresh = false ) : ?Response
    {
        return self::cachedResponse( self::key( $page, $domain ), $fresh );
    }


    /**
     * Returns a cached response for an internal cache key.
     *
     * @param array<string, mixed>|null $entry Already fetched cache entry
     */
    private static function cachedResponse( string $key, bool $fresh = false, ?array $entry = null ) : ?Response
    {
        $entry ??= self::store()->get( $key );

        // Values using other envelope formats are ignored and replaced on the next render.
        if( !is_array( $entry )
            || !is_string( $entry['gzip'] ?? null )
            || !is_int( $entry['freshUntil'] ?? null )
            || $fresh && $entry['freshUntil'] <= time()
        ) {
            return null;
        }

        $maxage = max( 0, $entry['freshUntil'] - time() );
        $expires = gmdate( 'D, d M Y H:i:s', $entry['freshUntil'] ) . ' GMT';

        $gzip = AcceptHeader::fromString( request()->headers->get( 'Accept-Encoding' ) )->get( 'gzip' )?->getQuality() > 0;

        if( ( $content = base64_decode( $entry['gzip'], true ) ) === false ) {
            return null;
        }

        if( !$gzip && !is_string( $content = gzdecode( $content ) ) ) {
            return null;
        }

        $response = ( new Response( $content, 200 ) )
            ->header( 'Content-Type', 'text/html' )
            ->header( 'Cache-Control', self::policy( $maxage ) )
            ->header( 'Expires', $expires )
            ->header( 'Vary', 'Accept-Encoding' );

        if( is_string( $entry['lang'] ?? null ) && $entry['lang'] !== '' ) {
            $response->header( 'Content-Language', $entry['lang'] );
        }

        return $gzip ? $response->header( 'Content-Encoding', 'gzip' ) : $response;
    }


    /**
     * Returns the current epoch of the restricted pages of the tenant or starts a new one.
     *
     * A missing epoch, e.g. evicted from the cache, also starts a new one, so entries of a previous
     * epoch are never used again. It's memoized for the request, so it's only read once.
     */
    private static function epoch( string $tenant, bool $renew = false ) : string
    {
        $key = hash( 'sha256', json_encode( [$tenant, 'restricted'], JSON_THROW_ON_ERROR ) );
        $store = self::store( true );

        if( !$renew && is_string( $epoch = $store->get( $key ) ) ) {
            return $epoch;
        }

        $store->forever( $key, $epoch = bin2hex( random_bytes( 8 ) ) );
        return $epoch;
    }


    /**
     * Returns the entity tag of a cached restricted page, which changes with each rendering.
     *
     * @param string $key Cache key of the page
     * @param int $freshUntil Unix timestamp until the entry is fresh
     */
    private static function etag( string $key, int $freshUntil ) : string
    {
        return substr( $key, 0, 16 ) . '-' . $freshUntil;
    }


    /**
     * Returns the complete-page cache key for a page or route.
     */
    private static function key( Models\PageView|string $page, string $domain = '' ) : string
    {
        if( $page instanceof Models\PageView ) {
            $domain = $page->domain;
            $page = $page->path;
        }

        return self::routeKey( Tenancy::value(), $domain, $page );
    }


    /**
     * Returns the configured render-lock lifetime in seconds.
     */
    private static function lockLifetime() : int
    {
        return max( 1, (int) config( 'cms.theme.lock', 5 ) );
    }


    /**
     * Stores the compressed content of a response until it's stale.
     *
     * @param int $freshUntil Unix timestamp until the entry is fresh
     * @param int $ttl Seconds the entry is kept
     * @param array{0: string, 1: string}|null $grant ID and file revision of the restricted page whose files are delivered
     */
    private static function put( string $key, Response $response, int $freshUntil, int $ttl, ?array $grant = null ) : void
    {
        $lang = (string) $response->headers->get( 'Content-Language' );

        // Base64 because binary data is rejected by text columns of e.g. the MySQL/MariaDB database cache store
        $gzip = base64_encode( (string) gzencode( (string) $response->getContent(), 6 ) );
        $entry = ['gzip' => $gzip, 'freshUntil' => $freshUntil, 'lang' => $lang, 'grant' => $grant];

        self::store()->put( $key, $entry, max( 1, $ttl ) );
    }


    /**
     * Returns the cache key of a restricted page for the visitors seeing the same content.
     */
    private static function restrictedKey( string $page, string $domain, string $scope ) : string
    {
        $tenant = Tenancy::value();
        $route = self::routeKey( $tenant, $domain, $page );

        return hash( 'sha256', json_encode( [$route, $scope, self::epoch( $tenant )], JSON_THROW_ON_ERROR ) );
    }


    /**
     * Returns a tenant- and route-bound cache key.
     */
    private static function routeKey( string $tenant, string $domain, string $path ) : string
    {
        return hash( 'sha256', json_encode( [$tenant, $domain, $path], JSON_THROW_ON_ERROR ) );
    }


    /**
     * Rechecks a fresh entry before rendering and conditionally caching a response.
     *
     * @param Closure(): mixed $renderFn
     */
    private static function refresh( string $key, Closure $renderFn ) : mixed
    {
        if( $response = self::cachedResponse( $key, true ) ) {
            return $response;
        }

        $response = $renderFn();
        self::storeResponse( $key, $response );

        return $response;
    }


    /**
     * Creates the lock shared by renderers and invalidators.
     */
    private static function renderLock( string $key ) : Lock
    {
        $store = self::store()->getStore();

        if( !$store instanceof LockProvider ) {
            throw new \LogicException( 'The configured CMS theme cache store does not support atomic locks.' );
        }

        return $store->lock(
            $key . ':render',
            self::lockLifetime(),
        );
    }


    /**
     * Returns the configured complete-page cache repository.
     *
     * @param bool $memo Whether the read values are memoized for the request
     */
    private static function store( bool $memo = false ) : \Illuminate\Contracts\Cache\Repository
    {
        $name = config( 'cms.theme.cache', 'file' );
        return $memo ? Cache::memo( $name ) : Cache::store( $name );
    }


    /**
     * Stores a freshly rendered public response.
     */
    private static function storeResponse( string $key, mixed $response ) : void
    {
        if( !$response instanceof Response ) {
            return;
        }

        if( !self::cacheable( $response )
            || $response->headers->hasCacheControlDirective( 'no-cache' )
            || !( $expires = $response->getExpires() )
            || ( $freshUntil = $expires->getTimestamp() ) <= time()
        ) {
            return;
        }

        $grace = max( 0, (int) config( 'cms.theme.stale', 10 ) );

        self::put( $key, $response, $freshUntil, $freshUntil + $grace - time() );
    }
}
