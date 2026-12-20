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
use Aimeos\Cms\Links;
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
 *
 * Visitors with access links get the pages cached for the visitors with the same
 * links instead, which are private and only served by the application.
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

            // visitors with access links also see the granted pages, e.g. in the navigation
            $links = Links::granted();
            $response = $links
                ? PageCache::restrictedResponse( $path, $domain, Links::scope() )
                : PageCache::response( $path, $domain, fresh: true );

            if( $response ) {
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

            // the session of visitors with access links is only stored if it contains state
            $store = $links ? app( 'session' )->driver() : null;
            $handler = $store?->getHandler();
            $store?->setHandler( self::deferred( $handler, fn() => self::stateful( $request ) ) );

            try
            {
                $response = match( true ) {
                    !$page => new Response( '', 404 ),
                    $links, $page->access_exists => $next( $request ),
                    $page->cache > 0 => PageCache::remember( fn() => $next( $request ), $page ),
                    default => $next( $request ),
                };
            }
            finally
            {
                // the session store is shared by the requests of a long-running worker
                $store?->setHandler( $handler );
            }

            if( $links && $response instanceof \Symfony\Component\HttpFoundation\Response && !self::stateful( $request ) ) {
                self::sessionless( $response );
            }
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


    /**
     * Returns a session handler which only writes sessions that contain state.
     *
     * Requests with a session cookie bypass this middleware, so the session is always new
     * and doesn't need to be read from the store.
     *
     * @param \SessionHandlerInterface $handler Session handler of the store
     * @param \Closure $stateful Returns if the session must be stored
     */
    private static function deferred( \SessionHandlerInterface $handler, Closure $stateful ) : \SessionHandlerInterface
    {
        return new class( $handler, $stateful ) implements \SessionHandlerInterface
        {
            public function __construct( private \SessionHandlerInterface $handler, private Closure $stateful ) {}

            public function close() : bool { return true; }

            public function destroy( string $id ) : bool { return $this->handler->destroy( $id ); }

            public function gc( int $max ) : int|false { return $this->handler->gc( $max ); }

            public function open( string $path, string $name ) : bool { return true; }

            public function read( string $id ) : string { return ''; }

            public function write( string $id, string $data ) : bool
            {
                return !( $this->stateful )() || $this->handler->write( $id, $data );
            }
        };
    }


    /**
     * Removes the session and XSRF cookies of the "web" middleware from the response.
     *
     * The access links are stored in a cookie, so the session isn't needed and isn't sent,
     * otherwise the next requests of the visitor would bypass this middleware.
     */
    private static function sessionless( \Symfony\Component\HttpFoundation\Response $response ) : void
    {
        $response->headers->removeCookie( (string) config( 'session.cookie' ), config( 'session.path' ), config( 'session.domain' ) );
        $response->headers->removeCookie( 'XSRF-TOKEN', config( 'session.path' ), config( 'session.domain' ) );
    }


    /**
     * Tests whether the session contains state, e.g. after a remember-me login or
     * the intended URL before a login redirect.
     */
    private static function stateful( Request $request ) : bool
    {
        if( !$request->hasSession() ) {
            return false;
        }

        return Auth::guard()->hasUser()
            || array_diff_key( $request->session()->all(), ['_token' => 1, '_previous' => 1, '_flash' => 1] );
    }
}
