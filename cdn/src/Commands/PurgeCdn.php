<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Cdn;
use Aimeos\Cms\Jobs\PurgeCdn as PurgeJob;
use FOS\HttpCache\Exception\UnsupportedProxyOperationException;
use Illuminate\Console\Command;


class PurgeCdn extends Command
{
    protected $signature = 'cms:cdn:purge
        {urls?* : Absolute URLs or paths relative to the CDN or application URL}
        {--all : Remove all content from the CDN caches}
        {--client=* : Names of the CDN clients, all by default}';

    protected $description = 'Purge URLs or all content from the CDN caches';


    public function handle() : int
    {
        $all = (bool) $this->option( 'all' );
        $names = (array) $this->option( 'client' );
        $urls = array_values( array_map( fn( $url ) => Cdn::absolute( (string) $url ), (array) $this->argument( 'urls' ) ) );

        if( !$all && !$urls ) {
            $this->error( 'Pass the URLs to purge or use --all' );
            return self::FAILURE;
        }

        $errors = [];
        $clients = Cdn::clients();
        $urls = $all ? [Cdn::ALL] : $urls;

        foreach( Cdn::jobs( $clients, $urls, $names ) as $job ) {
            $this->purge( $job, $errors );
        }

        foreach( array_keys( Cdn::stacks( $clients ) ) as $name )
        {
            if( $names && !in_array( $name, $names, true ) || !$list = Cdn::urls( $clients[$name], $urls ) ) {
                continue;
            }

            foreach( array_keys( $errors[$name] ?? [] ) as $message ) {
                $this->error( sprintf( '%s: %s', $name, $message ) );
            }

            if( empty( $errors[$name] ) ) {
                $this->info( $all ? sprintf( '%s: purged all content', $name ) : sprintf( '%s: purged %d URL(s)', $name, count( $list ) ) );
            }
        }

        return $errors ? self::FAILURE : self::SUCCESS;
    }


    /**
     * Runs the job and the ones of the outer clients afterwards.
     *
     * @param array<string, array<string, bool>> $errors Client name => error messages as keys
     * @param string|null $failed Name of the inner client whose purge failed, NULL if it succeeded
     */
    private function purge( PurgeJob $job, array &$errors, ?string $failed = null ) : void
    {
        if( $failed !== null ) {
            $errors[$job->client][sprintf( 'skipped because purging "%s" failed', $failed )] = true;
        }
        else
        {
            try {
                $job->handle();
            } catch( \Throwable $e ) {
                $errors[$job->client][$e->getMessage()] = true;
                // Not all clients can remove all content, e.g. Varnish, which must not prevent it for the others
                $failed = $job->urls === [Cdn::ALL] && $e instanceof UnsupportedProxyOperationException ? null : $job->client;
            }
        }

        foreach( $job->next as $next ) {
            $this->purge( $next, $errors, $failed );
        }
    }
}
