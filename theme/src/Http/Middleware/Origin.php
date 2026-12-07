<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Http\Middleware;

use Closure;
use Aimeos\Cms\Utils;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;


/**
 * Prevents noncanonical request origins from producing shared-cacheable responses.
 */
final class Origin
{
    private const ATTRIBUTE = 'cms.origin';


    public function handle( Request $request, Closure $next ) : mixed
    {
        $response = $next( $request );

        // evaluated afterwards, so routes which already know the domain can mark it
        if( !self::matches( $request ) && $response instanceof Response ) {
            $response->headers->set( 'Cache-Control', 'private, no-store' );
            $response->headers->remove( 'Expires' );
        }

        return $response;
    }


    /**
     * Tests whether the request scheme and port match APP_URL.
     *
     * Single-domain requests must also use the APP_URL hostname. Multi-domain requests
     * may use other hostnames, which still have to be page domains (see matches()).
     */
    public static function base( Request $request ) : bool
    {
        $url = parse_url( (string) config( 'app.url' ) );
        $scheme = is_array( $url ) ? strtolower( (string) ( $url['scheme'] ?? '' ) ) : '';
        $host = is_array( $url ) ? strtolower( rtrim( (string) ( $url['host'] ?? '' ), '.' ) ) : '';
        $port = is_array( $url ) ? (int) ( $url['port'] ?? ( $scheme === 'https' ? 443 : 80 ) ) : 0;

        return in_array( $scheme, ['http', 'https'], true )
            && $host !== ''
            && $scheme === strtolower( $request->getScheme() )
            && $port === $request->getPort()
            && ( Utils::multidomain() || strcasecmp( $host, rtrim( $request->getHost(), '.' ) ) === 0 );
    }


    /**
     * Sets whether the request matches the canonical cache origin.
     *
     * Used when the route already proved the domain, e.g. by a cached or found page.
     */
    public static function mark( Request $request, bool $canonical ) : void
    {
        $request->attributes->set( self::ATTRIBUTE, $canonical );
    }


    /**
     * Tests whether the request matches the canonical cache origin.
     *
     * Multi-domain hostnames must be page domains, but their scheme and port must still
     * match APP_URL so HTTP or alternate-port requests cannot share HTTPS data.
     */
    public static function matches( Request $request ) : bool
    {
        if( $request->attributes->has( self::ATTRIBUTE ) ) {
            return $request->attributes->get( self::ATTRIBUTE ) === true;
        }

        $canonical = self::base( $request ) && ( !Utils::multidomain()
            || in_array( strtolower( rtrim( $request->getHost(), '.' ) ), Utils::domains(), true ) );

        self::mark( $request, $canonical );

        return $canonical;
    }
}
