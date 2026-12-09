<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Aimeos\Cms\Events\Observed;
use Aimeos\Cms\Models\Nav;
use Aimeos\Cms\PageCache;
use Aimeos\Cms\Utils;
use Aimeos\Cms\Watch;


/**
 * Serves a cached page directly to anonymous visitors, before any session or
 * cookie middleware runs.
 *
 * The cached HTML is final and static (CSP hashes resolved, no CSRF token), so
 * it is returned verbatim with a "public" cache policy and no Set-Cookie header.
 * That lets a CDN cache and serve it. Requests that carry a session cookie (i.e.
 * potential editors) or that have query parameters fall through to the full stack.
 */
class ServeCachedPage
{
    private static ?Closure $bypassCallback = null;


    /**
     * Adds authentication indicators used to bypass complete-page caching.
     */
    public static function bypassUsing( ?Closure $callback ) : void
    {
        self::$bypassCallback = $callback;
    }


    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     * @return mixed
     */
    public function handle( Request $request, Closure $next )
    {
        // Avoid all metric work unless an optional observer is installed. $start
        // doubles as the "record this request" flag and the timer.
        $start = Event::hasListeners( Observed::class )
            ? hrtime( true ) : null;

        $domain = Utils::multidomain() ? $request->getHost() : '';
        $path = null;

        // cache entries and found pages prove the domain, so the domain list isn't needed
        if( Origin::base( $request ) && self::cachable( $request ) )
        {
            $path = trim( $request->getPathInfo(), '/' );

            if( $response = PageCache::response( $path, $domain, fresh: true ) ) {
                Origin::mark( $request, true );

                if( $start !== null ) {
                    $this->observe( $path, $domain, 200, $start, (string) $response->headers->get( 'Content-Language' ) );
                }
                return $response;
            }

            // Resolve the lightweight route only on cache misses, before the "web"
            // middleware starts the session.
            $page = Nav::lookup( $path, $domain );
            $request->attributes->set( 'cms.page', $page );
            Origin::mark( $request, $page !== null );

            $response = match( true ) {
                !$page => new Response( '', 404 ),
                $page->access_exists => $next( $request ),
                $page->cache > 0 => PageCache::remember( fn() => $next( $request ), $page ),
                default => $next( $request ),
            };
        }
        else {
            $response = $next( $request );
        }

        // A publicly cacheable page is byte-identical for every visitor, so the
        // rendered cache-miss response must not carry per-visitor cookies (session,
        // XSRF). Stripping them keeps the response and the stored HTML cacheable by a
        // CDN. Uncached pages (private response) and editor previews keep their cookies.
        if( $response instanceof Response && PageCache::cacheable( $response ) ) {
            foreach( $response->headers->getCookies() as $cookie ) {
                $response->headers->removeCookie( $cookie->getName(), $cookie->getPath(), $cookie->getDomain() );
            }
        }

        // Skip status extraction and dispatch entirely when no observer is installed.
        if( $start !== null )
        {
            $status = $response instanceof \Symfony\Component\HttpFoundation\Response
                ? $response->getStatusCode() : 200;

            $this->observe(
                $path ?? trim( $request->getPathInfo(), '/' ),
                $domain,
                $status,
                $start,
                $response instanceof \Symfony\Component\HttpFoundation\Response
                    ? (string) $response->headers->get( 'Content-Language' ) : '',
            );
        }

        return $response;
    }


    /**
     * Builds and dispatches the page-request observation.
     *
     * @param string $path Requested path without surrounding slashes
     * @param string $domain Requested domain, empty unless multi-domain routing is on
     * @param int $status HTTP status code of the response
     * @param int|float $start High-resolution start time from hrtime()
     * @param string $lang Language of the page variant, empty if unknown
     */
    protected function observe( string $path, string $domain, int $status, int|float $start, string $lang = '' ) : void
    {
        Watch::observe(
            source: 'request',
            action: 'theme:view',
            durationMs: Watch::duration( $start ),
            dimensions: [
                'path' => $status === 200 ? '/' . $path : '*',
                'domain' => $status === 200 ? $domain : '',
                'lang' => $status === 200 ? $lang : '',
                'status' => $status,
            ],
            sample: true,
        );
    }


    /**
     * Tests whether the request may use the anonymous complete-page cache.
     */
    private static function cachable( Request $request ) : bool
    {
        if( !$request->isMethod( 'GET' )
            || $request->query()
            || Auth::guard()->hasUser()
            || $request->hasCookie( config( 'session.cookie' ) )
            || $request->headers->has( 'Authorization' )
        ) {
            return false;
        }

        return !self::$bypassCallback
            || !(bool) ( self::$bypassCallback )( $request );
    }
}
