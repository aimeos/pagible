<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Jobs;

use Aimeos\Cms\Cdn;
use Aimeos\Cms\Tenancy;
use Aimeos\Cms\Watch;
use FOS\HttpCache\CacheInvalidator;
use FOS\HttpCache\Exception\ExceptionCollection;
use FOS\HttpCache\Exception\UnsupportedProxyOperationException;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;


/**
 * Purges URLs from one CDN client, use Cdn::jobs() to create the jobs.
 *
 * The credentials are read from the configuration when the job runs.
 *
 * Equal purges which are still queued are skipped, e.g. removing all content for each batch of a large change.
 */
class PurgeCdn implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use RoutesQueue;

    /** Bytes of the paths banned by one request, Varnish rejects header lines above 8KB by default */
    private const BAN_LENGTH = 4000;

    /** Seconds after which no more URLs are refreshed, so workers don't stop the job and purge the URLs again */
    private const REFRESH_TIME = 30;

    /** ID of the tenant the URLs belong to for the metrics */
    public string $tenant;

    /** @var list<self> Jobs of the outer clients which are queued after the URLs have been purged */
    public array $next = [];

    public int $tries = 5;

    /** Seconds until the lock expires if the queued job is lost */
    public int $uniqueFor = 3600;


    /**
     * @param string $client Name of the configured CDN client
     * @param list<string> $urls Absolute URLs, only ones starting with Cdn::PREFIX or only Cdn::ALL to remove all content
     * @param string|null $server Address of the one server to purge, NULL for all servers of the client
     * @param string|null $tenant ID of the tenant the URLs belong to for the metrics, NULL for the current tenant
     */
    public function __construct( public string $client, public array $urls, public ?string $server = null, ?string $tenant = null )
    {
        $this->tenant = $tenant ?? Tenancy::value();
        $this->routeQueue();
    }


    /**
     * @return list<int> Seconds to wait before retrying
     */
    public function backoff() : array
    {
        return [10, 60, 300, 900];
    }


    /**
     * Purges the URLs from the client, queues the jobs of the outer clients afterwards and refreshes the URLs.
     *
     * @throws ExceptionCollection If purging failed
     * @throws UnsupportedProxyOperationException If the client can't remove all content or the content below URLs
     */
    public function handle() : void
    {
        if( ( $config = $this->config() ) && !$this->send( $config ) ) {
            return;
        }

        // Without queue, the caller has to run them
        if( $this->job )
        {
            foreach( $this->next as $job ) {
                Cdn::dispatch( $job );
            }
        }

        // Slow pages must not prevent purging the outer clients
        if( $config ) {
            $this->refresh( $config );
        }
    }


    /**
     * Logs purges which failed after the last retry, throttled per client and error.
     *
     * The message isn't logged because it differs for each URL, the failed job contains all details.
     */
    public function failed( ?\Throwable $e ) : void
    {
        $fields = ['client' => $this->client, 'server' => $this->server, 'error' => $e ? $e::class : null];
        Watch::warnOnce( 'cms.cdn.purge_failed', array_filter( $fields, fn( $value ) => $value !== null ) );
    }


    /**
     * Returns the ID of equal purges, which also have the same jobs for the outer clients.
     */
    public function uniqueId() : string
    {
        return $this->client . ':' . $this->server . ':' . md5( implode( "\n", [...$this->urls, ...array_map( fn( $job ) => $job->uniqueId(), $this->next )] ) );
    }


    /**
     * Bans the URLs including all their query strings, URLs with query strings are only banned themselves.
     *
     * @param list<string> $urls Absolute URLs
     * @param string $end Regular expression for the end of the paths, empty to ban all content below too
     */
    private function ban( CacheInvalidator $invalidator, array $urls, string $end = '(\\?|$)' ) : void
    {
        $bans = [];

        foreach( $urls as $url )
        {
            // Encodes the URL and removes default ports like in the requests of the visitors
            $uri = new Uri( $url );

            // Paths are completed by the "base_uri" of the client
            if( !$uri->getHost() ) {
                $invalidator->invalidatePath( $url );
                continue;
            }

            $host = $uri->getHost() . ( $uri->getPort() ? ':' . $uri->getPort() : '' );
            $path = preg_quote( ( $uri->getPath() ?: '/' ) . ( $uri->getQuery() !== '' ? '?' . $uri->getQuery() : '' ) );
            $path = str_replace( '%7C', '(\\||%7C)', $path ); // browsers don't encode it
            $last = array_key_last( $bans[$host] ?? [] );

            // The paths of a host are banned by as few requests as possible
            if( $last !== null && strlen( $bans[$host][$last] ) + strlen( $path ) < self::BAN_LENGTH ) {
                $bans[$host][$last] .= '|' . $path;
            } else {
                $bans[$host][] = $path;
            }
        }

        foreach( $bans as $host => $list )
        {
            foreach( $list as $paths ) {
                $invalidator->invalidateRegex( '^(' . $paths . ')' . $end, null, [(string) $host] );
            }
        }
    }


    /**
     * Returns the configuration of the client.
     *
     * @return array<string, mixed>|null Client configuration, NULL if the client or server has been removed
     */
    private function config() : ?array
    {
        $config = Cdn::clients()[$this->client] ?? null;

        if( !$config || $this->server === null ) {
            return $config;
        }

        return in_array( $this->server, Cdn::servers( $config ), true ) ? ['servers' => [$this->server]] + $config : null;
    }


    /**
     * Records the duration and result of the purge for the CMS metrics, e.g. in Laravel Pulse.
     *
     * @param int|float $start High-resolution start time from hrtime()
     */
    private function observe( int|float $start, bool $success ) : void
    {
        Watch::observe(
            source: 'cdn',
            action: in_array( Cdn::ALL, $this->urls, true ) ? 'cdn:clear' : 'cdn:purge',
            durationMs: Watch::duration( $start ),
            tenant: $this->tenant,
            dimensions: ['client' => $this->client, 'success' => $success],
        );
    }


    /**
     * Removes all content below the URLs.
     *
     * @param list<string> $urls Absolute URLs starting with Cdn::PREFIX
     * @throws UnsupportedProxyOperationException If the client doesn't support it
     */
    private function prefixes( CacheInvalidator $invalidator, array $urls ) : void
    {
        $urls = array_map( fn( $url ) => Str::chopStart( $url, Cdn::PREFIX ), $urls );

        if( !$invalidator->supports( CacheInvalidator::INVALIDATE ) )
        {
            // Prefixes are the encoded host and path without scheme
            $invalidator->invalidatePrefixes( array_map( fn( $url ) => Str::after( (string) new Uri( $url ), '://' ), $urls ) );
            return;
        }

        // FOSHttpCache uses prefixes as unescaped regular expressions for bans, which also match within other URLs and hosts
        $this->ban( $invalidator, $urls, '' );
    }


    /**
     * Sends the purge requests of the URLs to the client.
     *
     * @param array<string, mixed> $config Client configuration
     */
    private function purge( CacheInvalidator $invalidator, array $config ) : void
    {
        if( in_array( Cdn::ALL, $this->urls, true ) )
        {
            $invalidator->clearCache()->flush();
            return;
        }

        $queries = Cdn::supports( $config, $invalidator )['queries'] ?? false;

        // FOSHttpCache drops all Cloudflare requests except the first one if they are sent together because they only
        // differ in their content
        $cloudflare = strtolower( (string) ( $config['driver'] ?? '' ) ) === 'cloudflare';

        foreach( array_chunk( $this->urls, $cloudflare ? Cdn::CHUNK_SMALL : Cdn::CHUNK ) as $urls )
        {
            if( str_starts_with( $urls[0], Cdn::PREFIX ) ) {
                $this->prefixes( $invalidator, $urls );
            } elseif( $queries ) {
                $this->ban( $invalidator, $urls );
            } else {
                array_map( fn( $url ) => $invalidator->invalidatePath( $url ), $urls );
            }

            $invalidator->flush();
        }
    }


    /**
     * Fetches the new content of the URLs at once, so the next visitors don't all miss the cache.
     *
     * @param array<string, mixed> $config Client configuration
     */
    private function refresh( array $config ) : void
    {
        $invalidator = Cdn::invalidator( $config );
        $urls = array_filter( $this->urls, fn( $url ) => $url !== Cdn::ALL && !str_starts_with( $url, Cdn::PREFIX ) );

        if( !( Cdn::supports( $config, $invalidator )['refresh'] ?? false ) ) {
            return;
        }

        // All servers request the URLs in parallel, so too many would overload the application servers
        $size = max( 1, intdiv( Cdn::CHUNK_SMALL, max( 1, count( Cdn::servers( $config ) ) ) ) );

        $end = now()->addSeconds( self::REFRESH_TIME );

        foreach( array_chunk( $urls, $size ) as $chunk )
        {
            if( now()->gte( $end ) ) {
                return;
            }

            try {
                array_map( fn( $url ) => $invalidator->refreshPath( $url ), $chunk );
                $invalidator->flush();
            } catch( ExceptionCollection ) {
                // The outdated content is already removed, e.g. deleted pages can't be fetched again
            }
        }
    }


    /**
     * Purges the URLs from the client and records the result.
     *
     * @param array<string, mixed> $config Client configuration
     * @return bool TRUE if the URLs have been purged, FALSE if the queued job failed and must not be retried
     */
    private function send( array $config ) : bool
    {
        $start = hrtime( true );
        $success = false;

        // Outer clients would fetch and store content again which is only marked as outdated
        if( $this->next && strtolower( (string) ( $config['driver'] ?? '' ) ) === 'fastly' ) {
            $config['options'] = ['soft_purge' => false] + (array) ( $config['options'] ?? [] );
        }

        try
        {
            $this->purge( Cdn::invalidator( $config ), $config );
            $success = true;
        }
        catch( \Throwable $e )
        {
            // Only failed requests can be fixed by retrying, so queued jobs fail at once for configuration errors
            // and operations the client doesn't support
            if( !$this->job || $e instanceof ExceptionCollection ) {
                throw $e;
            }

            $this->fail( $e );
        }
        finally
        {
            $this->observe( $start, $success );
        }

        return $success;
    }
}
