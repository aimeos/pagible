<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use FOS\HttpCache\ProxyClient\Nginx as ProxyClient;


/**
 * Nginx client which adds the purge location behind the host.
 *
 * FOSHttpCache searches the path within the whole URL, so it adds the location to the scheme or host for paths
 * which are also part of them, e.g. "/" or "/e" for "https://example.com".
 */
class Nginx extends ProxyClient
{
    /**
     * Removes the URL from the cache.
     *
     * @param string $url Absolute URL or path
     * @param array<string, string> $headers HTTP headers
     */
    public function purge( string $url, array $headers = [] ) : static
    {
        $location = (string) $this->options['purge_location'];
        $length = preg_match( '#^[a-z]+://[^/?]+#i', $url, $match ) ? strlen( $match[0] ) : 0;

        $path = substr( $url, $length );

        // URLs of the homepage may have no path
        if( !str_starts_with( $path, '/' ) ) {
            $path = '/' . $path;
        }

        $this->queueRequest( self::HTTP_METHOD_PURGE, substr( $url, 0, $length ) . $location . $path, $headers );

        return $this;
    }
}
