<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Listeners;

use Aimeos\Cms\Cdn;
use Aimeos\Cms\Events\FilesRemoved;
use Aimeos\Cms\Events\PageInvalidated;
use Illuminate\Support\Facades\Route;


/**
 * Purges the URLs of changed pages and removed public files.
 */
class CdnListener
{
    public function files( FilesRemoved $event ) : void
    {
        $this->purge( $event->paths, fn( string $path ) => Cdn::file( $path ) );
    }


    public function pages( PageInvalidated $event ) : void
    {
        // Headless setups without the theme package have no page routes to purge
        if( Route::has( 'cms.page' ) ) {
            $this->purge( $event->paths, fn( string $path ) => Cdn::page( $path, $event->domain ) );
        }
    }


    /**
     * Purges the URLs of the paths, errors must not affect the changes of the editors.
     *
     * @param array<string> $paths Page or file paths
     * @param \Closure(string): string $url Returns the absolute URL of a path
     */
    private function purge( array $paths, \Closure $url ) : void
    {
        try
        {
            // Without clients, building the URLs is unnecessary work
            if( Cdn::clients() ) {
                Cdn::purge( array_values( array_map( $url, $paths ) ) );
            }
        }
        catch( \Throwable $e )
        {
            report( $e );
        }
    }
}
