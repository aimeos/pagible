<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Cdn;
use Aimeos\Cms\Jobs\PurgeCdn;
use Aimeos\Cms\Tenancy;
use FOS\HttpCache\Exception\ExceptionCollection;
use FOS\HttpCache\Exception\UnsupportedProxyOperationException;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Queue;


class CdnTest extends CdnTestCase
{
    public function testAbsolute() : void
    {
        $this->assertSame( 'http://other.test/a', Cdn::absolute( 'http://other.test/a' ) );
        $this->assertSame( 'https://example.com/a', Cdn::absolute( '/a' ) );
        $this->assertSame( 'https://example.com/go?to=https://x.test', Cdn::absolute( 'go?to=https://x.test' ) );
    }


    public function testClients() : void
    {
        config( ['cms.cdn.clients' => [
            'fastly' => ['driver' => 'fastly', 'servers' => ['https://api.fastly.com'], 'options' => ['authentication_token' => 'a', 'service_identifier' => 's']],
            'other' => null,
            'varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1']],
        ]] );

        $this->assertSame( ['fastly', 'varnish'], array_keys( Cdn::clients() ) );
    }


    public function testPurgeLimitHosts() : void
    {
        config( ['cms.cdn.limit' => 1, 'cms.cdn.clients' => [
            'cloudflare' => ['driver' => 'cloudflare', 'servers' => ['https://api.cloudflare.com'], 'options' => ['authentication_token' => 'secret', 'zone_identifier' => 'zone1'], 'hosts' => ['example.com']],
        ]] );
        Queue::fake();

        // URLs of other hosts aren't purged by the client and don't count
        Cdn::purge( ['https://example.com/a', 'https://other.com/b'] );

        Queue::assertPushed( PurgeCdn::class, fn( PurgeCdn $job ) => $job->urls === ['https://example.com/a'] );
    }


    public function testPurgeClearTenancy() : void
    {
        config( ['cms.cdn.limit' => 1] );
        Queue::fake();
        Tenancy::valueUsing( fn() => 't1' );

        try
        {
            // Removing all content would remove the content of the other tenants too
            Cdn::purge( ['https://example.com/a', 'https://example.com/b'] );
            Queue::assertPushed( PurgeCdn::class, fn( PurgeCdn $job ) => count( $job->urls ) === 2 && $job->tenant === 't1' );

            config( ['cms.cdn.clients.cloudflare.clear' => true] );
            Cdn::purge( ['https://example.com/c', 'https://example.com/d'] );
            Queue::assertPushed( PurgeCdn::class, fn( PurgeCdn $job ) => $job->urls === [Cdn::ALL] );
        }
        finally
        {
            Tenancy::valueUsing( null );
        }
    }


    public function testPurgeChunks() : void
    {
        Queue::fake();

        $urls = array_map( fn( $num ) => "https://example.com/{$num}", range( 1, Cdn::CHUNK_SMALL + 1 ) );
        Cdn::purge( ['prefix:https://example.com/a/', ...$urls] );

        // URLs and prefixes need different requests, so they are never mixed
        $this->assertSame(
            [array_slice( $urls, 0, Cdn::CHUNK_SMALL ), array_slice( $urls, Cdn::CHUNK_SMALL ), ['prefix:https://example.com/a/']],
            Queue::pushed( PurgeCdn::class )->map( fn( PurgeCdn $job ) => $job->urls )->all()
        );
    }


    public function testPurgeChunksOthers() : void
    {
        config( ['cms.cdn.limit' => 0, 'cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1']]]] );
        Queue::fake();

        Cdn::purge( array_map( fn( $num ) => "https://example.com/{$num}", range( 1, Cdn::CHUNK + 1 ) ) );

        Queue::assertPushed( PurgeCdn::class, 2 );
    }


    public function testPurgeChunksRefresh() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1'], 'refresh' => true]]] );
        Queue::fake();

        Cdn::purge( array_map( fn( $num ) => "https://example.com/{$num}", range( 1, Cdn::CHUNK_SMALL + 1 ) ) );

        // The pages are rendered again, so only a few are requested in parallel
        Queue::assertPushed( PurgeCdn::class, 2 );
    }


    public function testPurgeStack() : void
    {
        config( ['cms.cdn.clients' => $this->stack( ['delay' => 10], ['delay' => 30] ) + [
            'fastly' => ['driver' => 'fastly', 'servers' => ['https://api.fastly.com'], 'options' => ['authentication_token' => 'a', 'service_identifier' => 's']],
        ]] );
        Queue::fake();

        Cdn::purge( ['https://example.com/a'] );

        // The outer cache is purged after the inner cache it fetches the content from, independent clients at once
        [$varnish, $fastly] = Queue::pushed( PurgeCdn::class )->sortByDesc( 'client' )->values()->all();
        $this->assertSame( ['varnish', 'fastly'], [$varnish->client, $fastly->client] );
        $this->assertSame( ['cloudflare'], array_column( $varnish->next, 'client' ) );
        $this->assertSame( [], $fastly->next );

        // The outer client only waits for the rest of its delay
        $this->assertSame( [10, 20], [$varnish->delay, $varnish->next[0]->delay] );
    }


    public function testPurgeStackBatches() : void
    {
        config( ['cms.cdn.clients' => $this->stack()] );
        Queue::fake();

        $urls = array_map( fn( $num ) => "https://example.com/{$num}", range( 1, Cdn::CHUNK_SMALL + 1 ) );
        Cdn::purge( ['prefix:https://example.com/a/', ...$urls] );

        // Batches and prefixes don't depend on each other
        $jobs = Queue::pushed( PurgeCdn::class );
        $this->assertSame( [Cdn::CHUNK_SMALL, 1, 1], $jobs->map( fn( $job ) => count( $job->urls ) )->all() );
        $jobs->each( fn( $job ) => $this->assertSame( [$job->urls], array_column( $job->next, 'urls' ) ) );
    }


    public function testPurgeStackCycle() : void
    {
        $url = ['https://example.com/a'];
        $clients = ['a' => ['after' => 'b'], 'b' => ['after' => 'a'], 'behind' => ['after' => 'a'], 'other' => []];

        // Independent of the number of clients
        foreach( [$clients, $clients + ['another' => []]] as $list )
        {
            $jobs = Cdn::jobs( $list, $url );
            $this->assertSame( array_values( array_diff( array_keys( $list ), ['behind'] ) ), array_column( $jobs, 'client' ) );
            $this->assertSame( ['behind'], array_column( array_column( $jobs, 'next', 'client' )['a'], 'client' ) );
        }
    }


    public function testPurgeStackUnique() : void
    {
        $clients = $this->stack( ['hosts' => ['one.test']] );

        $first = Cdn::jobs( $clients, ['https://one.test/a', 'https://two.test/b'] )[0];
        $second = Cdn::jobs( $clients, ['https://one.test/a', 'https://two.test/c'] )[0];
        $equal = Cdn::jobs( $clients, ['https://one.test/a', 'https://two.test/c'] )[0];

        // Skipping the second one would drop the purge of the outer client
        $this->assertSame( $first->urls, $second->urls );
        $this->assertNotSame( $first->uniqueId(), $second->uniqueId() );
        $this->assertSame( $second->uniqueId(), $equal->uniqueId() );
    }


    public function testPurgeLimitDriver() : void
    {
        config( ['cms.cdn.limit' => 1, 'cms.cdn.clients.proxy' => ['driver' => 'varnsh', 'servers' => ['10.0.0.1']]] );
        Queue::fake();

        Cdn::purge( ['https://example.com/a', 'https://example.com/b'] );

        // Only the jobs of the client with the unknown driver fail
        $this->assertSame( ['cloudflare' => [Cdn::ALL], 'proxy' => ['https://example.com/a', 'https://example.com/b']],
            Queue::pushed( PurgeCdn::class )->pluck( 'urls', 'client' )->all()
        );
    }


    public function testPurgeStackHosts() : void
    {
        $clients = $this->stack( [], ['hosts' => ['one.test']] );
        $clients['two'] = ['hosts' => ['two.test']] + $clients['cloudflare'];

        $jobs = Cdn::jobs( $clients, ['https://one.test/a', 'https://two.test/b'] );

        // Clients using the same inner cache don't depend on each other
        $this->assertCount( 1, $jobs );
        $this->assertSame( ['https://one.test/a', 'https://two.test/b'], $jobs[0]->urls );
        $this->assertSame( ['cloudflare' => ['https://one.test/a'], 'two' => ['https://two.test/b']], array_column( $jobs[0]->next, 'urls', 'client' ) );
    }


    public function testPurgeStackLimit() : void
    {
        config( ['cms.cdn.limit' => 1] );
        $urls = ['https://example.com/a', 'https://example.com/b'];
        Queue::fake();

        // Varnish can't remove all content and the outer client would fetch the outdated content again
        config( ['cms.cdn.clients' => $this->stack()] );
        Cdn::purge( $urls );

        config( ['cms.cdn.clients' => $this->stack( ['driver' => 'symfony'] )] );
        Cdn::purge( $urls );

        $this->assertSame( [$urls, [Cdn::ALL]], Queue::pushed( PurgeCdn::class )->pluck( 'urls' )->all() );
        $this->assertSame( [$urls, [Cdn::ALL]], Queue::pushed( PurgeCdn::class )->map( fn( $job ) => $job->next[0]->urls )->all() );
    }


    public function testPurgeStackNames() : void
    {
        $clients = ['varnish' => ['driver' => 'varnish'], 'fastly' => ['driver' => 'fastly', 'after' => 'varnish'], 'cloudflare' => ['driver' => 'cloudflare', 'after' => 'fastly']];

        $jobs = Cdn::jobs( $clients, ['https://example.com/a'], ['varnish', 'cloudflare'] );

        // The order is kept if a client between is left out
        $this->assertSame( ['varnish'], array_column( $jobs, 'client' ) );
        $this->assertSame( ['cloudflare'], array_column( $jobs[0]->next, 'client' ) );
        $this->assertSame( ['cloudflare'], array_column( Cdn::jobs( $clients, ['https://example.com/a'], ['cloudflare'] ), 'client' ) );
    }


    public function testPurgeStackServers() : void
    {
        $clients = $this->stack( ['servers' => ['10.0.0.1', '10.0.0.2']] );

        // The outer client must wait for all servers
        $jobs = Cdn::jobs( $clients, ['https://example.com/a'] );
        $this->assertCount( 1, $jobs );
        $this->assertNull( $jobs[0]->server );

        // The number of servers doesn't change the batches of the outer client
        $clients['varnish']['refresh'] = true;
        $urls = array_map( fn( $num ) => "https://example.com/{$num}", range( 1, Cdn::CHUNK_SMALL ) );
        $this->assertCount( 1, Cdn::jobs( $clients, $urls ) );
    }


    public function testPurgeServers() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1', '10.0.0.2', '10.0.0.1']]]] );
        Queue::fake();

        Cdn::purge( ['https://example.com/a'] );

        Queue::assertPushed( PurgeCdn::class, 2 );
        Queue::assertPushed( PurgeCdn::class, fn( PurgeCdn $job ) => $job->server === '10.0.0.1' );
        Queue::assertPushed( PurgeCdn::class, fn( PurgeCdn $job ) => $job->server === '10.0.0.2' );
    }


    public function testServers() : void
    {
        $this->assertSame( ['10.0.0.1', '10.0.0.2'], Cdn::servers( ['servers' => [' 10.0.0.1', '10.0.0.1 ', '', '10.0.0.2']] ) );
    }


    public function testStacks() : void
    {
        $clients = [
            'cdn' => ['after' => 'proxy'],
            'proxy' => ['after' => 'varnish'],
            'varnish' => [],
            'other' => ['after' => 'missing'],
            'loop1' => ['after' => 'loop2'],
            'loop2' => ['after' => 'loop1'],
        ];

        $stacks = Cdn::stacks( $clients );

        // Inner clients are first
        $this->assertSame( ['varnish', 'other', 'loop1', 'loop2', 'proxy', 'cdn'], array_keys( $stacks ) );
        $this->assertSame( ['varnish', 'varnish', 'varnish', 'other'], [$stacks['cdn'], $stacks['proxy'], $stacks['varnish'], $stacks['other']] );
        $this->assertNotSame( $stacks['loop1'], $stacks['loop2'] );
    }


    public function testCloudflare() : void
    {
        $config = ['driver' => 'cloudflare', 'servers' => ['https://api.cloudflare.com'], 'options' => ['authentication_token' => 'secret', 'zone_identifier' => 'zone1']];
        $this->http( new Response( 200 ) );
        $invalidator = Cdn::invalidator( $config );

        $invalidator->invalidatePath( 'https://example.com/a' )->invalidatePath( 'https://example.com/b' )->flush();

        $this->assertCount( 1, $this->history );
        $request = $this->history[0]['request'];
        $this->assertSame( 'POST', $request->getMethod() );
        $this->assertSame( 'https://api.cloudflare.com/client/v4/zones/zone1/purge_cache', (string) $request->getUri() );
        $this->assertSame( 'Bearer secret', $request->getHeaderLine( 'Authorization' ) );
        $this->assertSame( '{"files":["https://example.com/a","https://example.com/b"]}', (string) $request->getBody() );
    }


    public function testFastly() : void
    {
        $config = ['driver' => 'fastly', 'servers' => ['https://api.fastly.com'], 'options' => ['authentication_token' => 'secret', 'service_identifier' => 'svc']];
        $this->http( new Response( 200 ) );
        $invalidator = Cdn::invalidator( $config );

        $invalidator->invalidatePath( 'https://example.com/a' )->flush();

        $request = $this->history[0]['request'];
        $this->assertSame( 'PURGE', $request->getMethod() );
        $this->assertSame( 'https://api.fastly.com/a', (string) $request->getUri() );
        $this->assertSame( 'example.com', $request->getHeaderLine( 'Host' ) );
        $this->assertSame( 'secret', $request->getHeaderLine( 'Fastly-Key' ) );
        $this->assertSame( '1', $request->getHeaderLine( 'Fastly-Soft-Purge' ) );
    }


    public function testVarnish() : void
    {
        $config = ['driver' => 'varnish', 'servers' => ['10.0.0.1:6081', '10.0.0.2:6081']];
        $this->http( new Response( 200 ), new Response( 200 ) );
        $invalidator = Cdn::invalidator( $config );

        $invalidator->invalidatePath( 'https://example.com/a' )->flush();

        $this->assertCount( 2, $this->history );
        $request = $this->history[1]['request'];
        $this->assertSame( 'PURGE', $request->getMethod() );
        $this->assertSame( 'http://10.0.0.2:6081/a', (string) $request->getUri() );
        $this->assertSame( 'example.com', $request->getHeaderLine( 'Host' ) );
    }


    public function testNginx() : void
    {
        $config = ['driver' => 'nginx', 'servers' => ['10.0.0.1:8080'], 'options' => ['purge_location' => '/purge']];
        $this->http( new Response( 200 ) );
        $invalidator = Cdn::invalidator( $config );

        $invalidator->invalidatePath( 'https://example.com/a' )->flush();

        $request = $this->history[0]['request'];
        $this->assertSame( 'PURGE', $request->getMethod() );
        $this->assertSame( 'http://10.0.0.1:8080/purge/a', (string) $request->getUri() );
        $this->assertSame( 'example.com', $request->getHeaderLine( 'Host' ) );
    }


    /**
     * @return array<string, array{string}>
     */
    public static function unknownDrivers() : array
    {
        return [
            'empty' => [''],
            'missing' => ['cloudfront'],
            'no HTTP proxy' => ['noop'],
            'multiplexer' => ['multiplexerClient'],
            'namespace' => ['Invalidation\\PurgeCapable'],
            'other class' => ['\\Aimeos\\Cms\\Cdn'],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider( 'unknownDrivers' )]
    public function testUnknownDriver( string $driver ) : void
    {
        $this->expectException( \InvalidArgumentException::class );
        $this->http();
        Cdn::invalidator( ['driver' => $driver, 'servers' => ['10.0.0.1']] );
    }


    public function testError() : void
    {
        $config = ['driver' => 'cloudflare', 'servers' => ['https://api.cloudflare.com'], 'options' => ['authentication_token' => 'secret', 'zone_identifier' => 'zone1']];
        $this->http( new Response( 403 ) );
        $invalidator = Cdn::invalidator( $config );

        $this->expectException( ExceptionCollection::class );
        $invalidator->invalidatePath( 'https://example.com/a' )->flush();
    }


    public function testClearCloudflare() : void
    {
        $config = ['driver' => 'cloudflare', 'servers' => ['https://api.cloudflare.com'], 'options' => ['authentication_token' => 'secret', 'zone_identifier' => 'zone1']];

        $this->http( new Response( 200 ) );
        Cdn::invalidator( $config )->clearCache()->flush();

        $this->assertSame( '{"purge_everything":true}', (string) $this->history[0]['request']->getBody() );
    }


    public function testClearVarnish() : void
    {
        $config = ['driver' => 'varnish', 'servers' => ['10.0.0.1']];

        $this->expectException( UnsupportedProxyOperationException::class );
        $this->http();
        Cdn::invalidator( $config )->clearCache();
    }


    /**
     * @param array<string, mixed> $inner Additional settings of the inner client
     * @param array<string, mixed> $outer Additional settings of the outer client
     * @return array<string, array<string, mixed>> Client configurations
     */
    private function stack( array $inner = [], array $outer = [] ) : array
    {
        return [
            'varnish' => $inner + ['driver' => 'varnish', 'servers' => ['10.0.0.1']],
            'cloudflare' => ['driver' => 'cloudflare', 'servers' => ['https://api.cloudflare.com'], 'options' => ['authentication_token' => 'secret', 'zone_identifier' => 'zone1'], 'after' => 'varnish'] + $outer,
        ];
    }
}
