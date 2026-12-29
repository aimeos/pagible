<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Jobs\FlushCdn;
use Aimeos\Cms\Jobs\PurgeCdn;
use FOS\HttpCache\CacheInvalidator;
use FOS\HttpCache\ProxyClient\HttpDispatcher;
use FOS\HttpCache\ProxyClient\HttpProxyClient;
use FOS\HttpCache\ProxyClient\Invalidation\ClearCapable;
use FOS\HttpCache\ProxyClient\Invalidation\PurgeCapable;
use FOS\HttpCache\ProxyClient\Nginx as ProxyNginx;
use Http\Adapter\Guzzle7\Client;
use Http\Client\Common\Plugin\ErrorPlugin;
use Http\Client\Common\PluginClient;
use Http\Client\HttpAsyncClient;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;


/**
 * Creates the FOSHttpCache invalidators for the configured CDN clients and queues the purges.
 */
class Cdn
{
    /** Placeholder URL for removing all content from the cache */
    public const ALL = '*';

    /** URLs per queued job */
    public const CHUNK = 250;

    /** URLs per queued job for Cloudflare and clients refreshing the URLs */
    public const CHUNK_SMALL = 30;

    /** Marks URLs whose content below is removed too, page URLs can't start with it but may contain wildcards */
    public const PREFIX = 'prefix:';


    /**
     * Returns the absolute URL, URLs without a scheme are relative to the CDN or application URL.
     *
     * @param string $url Absolute URL or path, may start with Cdn::PREFIX
     */
    public static function absolute( string $url ) : string
    {
        if( str_starts_with( $url, self::PREFIX ) ) {
            return self::PREFIX . self::absolute( Str::chopStart( $url, self::PREFIX ) );
        }

        return preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ? $url : self::base() . '/' . ltrim( $url, '/' );
    }


    /**
     * Returns the scheme and host the pages and files are served from by the CDN.
     */
    public static function base() : string
    {
        return rtrim( (string) ( config( 'cms.cdn.url' ) ?: config( 'app.url' ) ), '/' );
    }


    /**
     * Returns the configured clients, skipping the ones without credentials or servers.
     *
     * @return array<string, array<string, mixed>> Client name => client configuration
     */
    public static function clients() : array
    {
        return array_filter( (array) config( 'cms.cdn.clients', [] ), is_array( ... ) );
    }


    /**
     * Queues the purge job.
     *
     * The sync queue can't delay jobs, so the URLs are purged after the response is sent instead. Each job is run on its
     * own, so a failed one doesn't prevent the others.
     */
    public static function dispatch( PurgeCdn $job ) : void
    {
        if( !self::sync() )
        {
            dispatch( $job );
            return;
        }

        // Only newer Laravel versions catch the errors of jobs dispatched after the response
        app()->terminating( fn() => rescue( fn() => dispatch_sync( $job ) ) );
    }


    /**
     * Returns the FOSHttpCache proxy client class of the configured driver.
     *
     * @param array<string, mixed> $config Client configuration
     * @return class-string<HttpProxyClient&PurgeCapable> Proxy client class
     * @throws \InvalidArgumentException If the driver isn't a FOSHttpCache proxy client which can purge URLs
     */
    public static function driver( array $config ) : string
    {
        // Drivers are the HTTP proxy clients of FOSHttpCache, so configurations can't create other classes
        $driver = (string) ( $config['driver'] ?? '' );
        $class = 'FOS\\HttpCache\\ProxyClient\\' . ucfirst( $driver );

        if( !ctype_alpha( $driver ) || !is_subclass_of( $class, HttpProxyClient::class ) || !is_subclass_of( $class, PurgeCapable::class ) ) {
            throw new \InvalidArgumentException( sprintf( 'Unknown CDN driver "%s"', $driver ) );
        }

        return $class === ProxyNginx::class ? Nginx::class : $class;
    }


    /**
     * Returns the absolute URL of a path on the public disk of the CMS files.
     *
     * @param string $path Relative file path
     */
    public static function file( string $path ) : string
    {
        // Local disks without an "url" setting return URLs relative to the application URL
        return self::absolute( FileStorage::disk( 'public' )->url( $path ) );
    }


    /**
     * Returns the cache invalidator for the given client configuration.
     *
     * The HTTP client can be replaced by binding a HttpAsyncClient as "cms.cdn.http" in the container.
     *
     * @param array<string, mixed> $config Client configuration
     */
    public static function invalidator( array $config ) : CacheInvalidator
    {
        $http = app()->bound( 'cms.cdn.http' ) ? app( 'cms.cdn.http' ) : self::http();
        $class = self::driver( $config );

        $dispatcher = new HttpDispatcher( self::servers( $config ), (string) ( $config['base_uri'] ?? '' ), $http );
        $client = new $class( $dispatcher, (array) ( $config['options'] ?? [] ) );

        return new CacheInvalidator( $client );
    }


    /**
     * Returns the configured client the client fetches its content from.
     *
     * @param array<string, mixed> $config Client configuration
     * @param array<string, array<string, mixed>> $clients Client name => client configuration
     * @return string|null Name of the inner client, NULL if none or unknown
     */
    public static function inner( array $config, array $clients ) : ?string
    {
        return is_string( $after = $config['after'] ?? null ) && isset( $clients[$after] ) ? $after : null;
    }


    /**
     * Returns the jobs purging the URLs from the innermost clients.
     *
     * The jobs for the outer caches configured with "after" are attached to the ones of the inner caches they fetch the
     * content from. They purge the same URLs after the inner job succeeded, so they can't fetch outdated content again.
     *
     * @param array<string, array<string, mixed>> $clients Client name => client configuration
     * @param list<string> $urls Absolute URLs or only Cdn::ALL to remove all content
     * @param array<string> $names Names of the clients to purge, empty for all
     * @param int $limit Number of URLs above which all content is removed, 0 to always purge the URLs
     * @param int $elapsed Seconds the URLs already waited, which are subtracted from the delays of the clients
     * @param string|null $tenant ID of the tenant the URLs belong to, NULL for the current tenant
     * @return list<PurgeCdn> Purge jobs
     */
    public static function jobs( array $clients, array $urls, array $names = [], int $limit = 0, int $elapsed = 0, ?string $tenant = null ) : array
    {
        $jobs = $outer = $stacks = [];

        foreach( self::stacks( $clients ) as $name => $root )
        {
            if( $name !== $root && ( $inner = self::inner( $clients[$name], $clients ) ) !== null ) {
                $outer[$inner][] = $name;
            }

            $stacks[$root][$name] = !$names || in_array( $name, $names, true ) ? self::urls( $clients[$name], $urls ) : [];
        }

        foreach( $stacks as $root => $lists )
        {
            $lists = array_filter( $lists );

            foreach( self::chunks( array_intersect_key( $clients, $lists ), $lists, $limit ) as $chunk ) {
                array_push( $jobs, ...self::tree( $root, array_intersect_key( $clients, $lists ), $outer, $chunk, $elapsed, $tenant ) );
            }
        }

        return $jobs;
    }


    /**
     * Returns the absolute URL of a page served by the CDN.
     *
     * @param string $path Page path
     * @param string $domain Domain of the page in multi-domain setups, empty for the domain of the CDN URL
     */
    public static function page( string $path, string $domain = '' ) : string
    {
        $base = self::base();
        $params = [];

        // Routes are relative to the configured URL, not to the host of the current request
        if( Utils::multidomain() )
        {
            $domain = $domain ?: (string) parse_url( $base, PHP_URL_HOST );
            $base = ( parse_url( $base, PHP_URL_SCHEME ) ?: 'https' ) . '://' . $domain;
            $params = ['domain' => $domain];
        }

        return $base . URL::route( 'cms.page', ['path' => $path] + $params, false );
    }


    /**
     * Purges the URLs from all clients.
     *
     * URLs starting with Cdn::PREFIX remove all content below, which only Cloudflare and Varnish support.
     *
     * With a global delay, the URLs changed during the delay are collected and purged together, which saves API
     * requests if editors publish several changes in a row. Using the sync queue, the URLs are purged after the
     * response is sent and aren't retried.
     *
     * @param list<string> $urls Absolute URLs
     */
    public static function purge( array $urls ) : void
    {
        if( !$urls = array_values( array_unique( array_filter( $urls ) ) ) ) {
            return;
        }

        $delay = max( 0, (int) config( 'cms.cdn.delay', 0 ) );
        $tenant = Tenancy::value();
        $batch = null;

        if( $delay > 0 && !self::sync() )
        {
            try {
                $batch = CdnBatch::add( $tenant, $urls, $delay );
            } catch( \Throwable $e ) {
                // Without a shared cache store supporting locks, each change is purged on its own
                report( $e );
            }
        }

        if( !$batch ) {
            self::queue( $urls );
            return;
        }

        if( $batch['new'] ) {
            dispatch( ( new FlushCdn( $tenant ) )->delay( $delay ) );
        }

        // Queueing many jobs can take longer than the lock lasts, so rejected URLs are queued afterwards
        if( $batch['overflow'] ) {
            self::queue( $batch['overflow'] );
        }
    }


    /**
     * Queues the purge jobs of the innermost clients, which queue the ones of the outer clients afterwards.
     *
     * @param list<string> $urls Absolute URLs
     * @param int $elapsed Seconds the URLs already waited, which are subtracted from the delays of the clients
     * @param string|null $tenant ID of the tenant the URLs belong to, NULL for the current tenant
     */
    public static function queue( array $urls, int $elapsed = 0, ?string $tenant = null ) : void
    {
        foreach( self::jobs( self::clients(), $urls, [], max( 0, (int) config( 'cms.cdn.limit', 0 ) ), $elapsed, $tenant ) as $job ) {
            self::dispatch( $job );
        }
    }


    /**
     * Returns the unique server addresses of the client, clients with several servers get one job per server.
     *
     * @param array<string, mixed> $config Client configuration
     * @return list<string> Server addresses
     */
    public static function servers( array $config ) : array
    {
        $servers = array_map( fn( $server ) => trim( (string) $server ), (array) ( $config['servers'] ?? [] ) );

        return array_values( array_unique( array_filter( $servers, fn( $server ) => $server !== '' ) ) );
    }


    /**
     * Returns the client names ordered by their position in the cache stack with the name of the innermost cache.
     *
     * @param array<string, array<string, mixed>> $clients Client name => client configuration
     * @return array<string, string> Client name => name of the innermost client it fetches the content from
     */
    public static function stacks( array $clients ) : array
    {
        $result = $depths = [];

        foreach( $clients as $name => $config )
        {
            $root = $name;
            $seen = [$name => true];

            while( ( $inner = self::inner( $clients[$root], $clients ) ) !== null )
            {
                $root = $inner;

                // Clients naming each other are independent and the ones outside of the cycle belong to the first one
                if( isset( $seen[$inner] ) ) {
                    break;
                }

                $seen[$inner] = true;
            }

            $result[$name] = $root;
            $depths[$name] = $root === $name ? 0 : count( $seen );
        }

        uksort( $result, fn( $a, $b ) => $depths[$a] <=> $depths[$b] );
        return $result;
    }


    /**
     * Returns whether the client uses the enabled "queries" and "refresh" options, which depends on the driver.
     *
     * @param array<string, mixed> $config Client configuration
     * @return array<string, bool> Name of the enabled option => TRUE if the driver supports it
     */
    public static function supports( array $config, CacheInvalidator $invalidator ) : array
    {
        $options = ['queries' => CacheInvalidator::INVALIDATE, 'refresh' => CacheInvalidator::REFRESH];
        $result = [];

        foreach( $options as $name => $operation )
        {
            if( !empty( $config[$name] ) ) {
                $result[$name] = $invalidator->supports( $operation );
            }
        }

        return $result;
    }


    /**
     * Returns the URLs which belong to the hosts the client is limited to.
     *
     * @param array<string, mixed> $config Client configuration
     * @param list<string> $urls Absolute URLs
     * @return list<string> URLs purged by the client
     */
    public static function urls( array $config, array $urls ) : array
    {
        if( !$hosts = (array) ( $config['hosts'] ?? [] ) ) {
            return $urls;
        }

        return array_values( array_filter( $urls, fn( string $url ) =>
            $url === self::ALL || in_array( parse_url( Str::chopStart( $url, self::PREFIX ), PHP_URL_HOST ), $hosts, true )
        ) );
    }


    /**
     * Splits the URLs into the lists purged by one job per client.
     *
     * All content is only removed if each client of the stack can do that, otherwise outer clients could fetch outdated
     * content again. URLs starting with Cdn::PREFIX need other requests and fail for some clients, so they aren't mixed
     * with the others.
     *
     * @param array<string, array<string, mixed>> $clients Client name => client configuration of the stack
     * @param array<string, list<string>> $lists Client name => absolute URLs
     * @param int $limit Number of URLs above which all content is removed, 0 to always purge the URLs
     * @return list<list<string>> Lists of URLs
     */
    private static function chunks( array $clients, array $lists, int $limit ) : array
    {
        $clear = $limit > 0 && $clients !== [];
        $size = self::CHUNK;

        foreach( $clients as $name => $config )
        {
            $clear = $clear && self::clears( $config, count( $lists[$name] ), $limit );

            // Cloudflare needs one request per 30 URLs, so only the failed ones are retried. Refreshed URLs are requested
            // in parallel, so too many of them would overload the application servers
            if( !empty( $config['refresh'] ) || strtolower( (string) ( $config['driver'] ?? '' ) ) === 'cloudflare' ) {
                $size = self::CHUNK_SMALL;
            }
        }

        if( $clear ) {
            return [[self::ALL]];
        }

        $urls = array_values( array_unique( array_merge( ...array_values( $lists ) ) ) );
        $prefixes = array_filter( $urls, fn( string $url ) => str_starts_with( $url, self::PREFIX ) );

        return [...array_chunk( array_diff_key( $urls, $prefixes ), $size ), ...array_chunk( $prefixes, $size )];
    }


    /**
     * Returns whether removing all content from the client is allowed and faster than purging the URLs.
     *
     * @param array<string, mixed> $config Client configuration
     * @param int $count Number of URLs
     * @param int $limit Number of URLs above which all content is removed
     */
    private static function clears( array $config, int $count, int $limit ) : bool
    {
        // Only some clients like Cloudflare and Fastly can remove all content with one request. In multi-tenant
        // setups, this would remove the content of all tenants sharing the zone or service too
        if( $count <= $limit || !( $config['clear'] ?? !Tenancy::configured() ) ) {
            return false;
        }

        try {
            return is_subclass_of( self::driver( $config ), ClearCapable::class );
        } catch( \InvalidArgumentException ) {
            return false; // only the jobs of the client with the unknown driver should fail
        }
    }


    /**
     * Returns the HTTP client with a response timeout that doesn't follow redirects.
     */
    private static function http() : HttpAsyncClient
    {
        $timeout = max( 1, (int) config( 'cms.cdn.timeout', 10 ) );

        return new PluginClient( Client::createWithConfig( [
            'allow_redirects' => false,
            'connect_timeout' => min( 5, $timeout ),
            'http_errors' => false,
            'timeout' => $timeout,
        ] ), [new ErrorPlugin()] );
    }


    /**
     * Returns whether the CMS jobs use the sync queue, which can't delay jobs.
     */
    private static function sync() : bool
    {
        return config( 'queue.connections.' . Utils::queue() . '.driver' ) === 'sync';
    }


    /**
     * Returns the jobs of the client with the ones of its outer clients attached.
     *
     * @param string $name Client name
     * @param array<string, array<string, mixed>> $clients Client name => configuration of the clients to purge
     * @param array<string, list<string>> $outer Client name => names of the clients fetching their content from it
     * @param list<string> $urls Absolute URLs
     * @param int $waited Seconds the URLs already waited when the jobs are queued
     * @param string|null $tenant ID of the tenant the URLs belong to, NULL for the current tenant
     * @return list<PurgeCdn> Purge jobs, the ones of the outer clients if the client itself has nothing to purge
     */
    private static function tree( string $name, array $clients, array $outer, array $urls, int $waited, ?string $tenant ) : array
    {
        $config = $clients[$name] ?? [];
        $list = isset( $clients[$name] ) ? self::urls( $config, $urls ) : [];
        $delay = $list ? max( $waited, (int) ( $config['delay'] ?? config( 'cms.cdn.delay', 0 ) ) ) : $waited;
        $jobs = $next = [];

        foreach( $outer[$name] ?? [] as $key ) {
            array_push( $next, ...self::tree( $key, $clients, $outer, $urls, $delay, $tenant ) );
        }

        if( !$list ) {
            return $next;
        }

        // Only failed servers are retried, but outer clients must wait for all of them
        $servers = self::servers( $config );

        foreach( !$next && count( $servers ) > 1 ? $servers : [null] as $server )
        {
            $job = new PurgeCdn( $name, $list, $server, $tenant );
            $job->next = $next;
            $jobs[] = $job->delay( $delay - $waited ?: null );
        }

        return $jobs;
    }
}
