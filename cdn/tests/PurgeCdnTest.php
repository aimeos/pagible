<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Cdn;
use Aimeos\Cms\Events\Observed;
use Aimeos\Cms\Jobs\PurgeCdn;
use FOS\HttpCache\Exception\ExceptionCollection;
use FOS\HttpCache\Exception\UnsupportedProxyOperationException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Promise\Promise;
use GuzzleHttp\Psr7\Response;
use Http\Adapter\Guzzle7\Client;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;


class PurgeCdnTest extends CdnTestCase
{
    public function testJobClear() : void
    {
        $this->http( new Response( 200 ) );

        ( new PurgeCdn( 'cloudflare', [Cdn::ALL] ) )->handle();

        $this->assertCount( 1, $this->history );
        $this->assertSame( '{"purge_everything":true}', (string) $this->history[0]['request']->getBody() );
    }


    public function testJobConfigError() : void
    {
        config( ['cms.cdn.clients' => ['cloudflare' => ['driver' => 'cloudflare', 'servers' => ['https://api.cloudflare.com']]]] );

        $queued = \Mockery::mock( \Illuminate\Contracts\Queue\Job::class );
        $queued->shouldReceive( 'fail' )->once()->with( \Mockery::type( \Throwable::class ) );

        $job = new PurgeCdn( 'cloudflare', ['https://example.com/a'] );
        $job->setJob( $queued );
        $job->handle();
    }


    public function testJobConfigErrorWithoutQueue() : void
    {
        config( ['cms.cdn.clients' => ['cloudflare' => ['driver' => 'cloudfront']]] );

        $this->expectException( \InvalidArgumentException::class );
        ( new PurgeCdn( 'cloudflare', ['https://example.com/a'] ) )->handle();
    }


    public function testJobPrefixesUnsupported() : void
    {
        config( ['cms.cdn.clients' => ['nginx' => ['driver' => 'nginx', 'servers' => ['10.0.0.1']]]] );

        $queued = \Mockery::mock( \Illuminate\Contracts\Queue\Job::class );
        $queued->shouldReceive( 'fail' )->once()->with( \Mockery::type( UnsupportedProxyOperationException::class ) );

        // Retrying doesn't help, so the job fails at once
        $job = new PurgeCdn( 'nginx', [Cdn::PREFIX . 'https://example.com/a/'] );
        $job->setJob( $queued );
        $job->handle();
    }


    public function testJobPrefixesVarnish() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1']]]] );
        $this->http( new Response( 200 ), new Response( 200 ) );

        ( new PurgeCdn( 'varnish', [
            Cdn::PREFIX . 'https://example.com/a.b/', Cdn::PREFIX . 'https://other.com', Cdn::PREFIX . 'https://example.com/c/'
        ] ) )->handle();

        // One request per host
        $this->assertCount( 2, $this->history );
        $ban = $this->history[0]['request'];
        $this->assertSame( 'BAN', $ban->getMethod() );
        $this->assertSame( '^(/a\.b/|/c/)', $ban->getHeaderLine( 'X-Url' ) );
        $this->assertSame( '^(example\.com)$', $ban->getHeaderLine( 'X-Host' ) );
        $this->assertSame( '^(/)', $this->history[1]['request']->getHeaderLine( 'X-Url' ) );
        $this->assertSame( '^(other\.com)$', $this->history[1]['request']->getHeaderLine( 'X-Host' ) );
    }


    public function testJobPrefixesEncoding() : void
    {
        $this->http( new Response( 200 ) );

        ( new PurgeCdn( 'cloudflare', [Cdn::PREFIX . 'https://example.com:443/über/'] ) )->handle();

        $this->assertSame( ['prefixes' => ['example.com/%C3%BCber/']], json_decode( (string) $this->history[0]['request']->getBody(), true ) );
    }


    public function testJobNext() : void
    {
        Queue::fake();
        $this->http( new Response( 200 ), new Response( 500 ) );

        $job = new PurgeCdn( 'cloudflare', ['https://example.com/a'] );
        $job->next = [new PurgeCdn( 'outer', ['https://example.com/a'] )];
        $job->setJob( \Mockery::mock( \Illuminate\Contracts\Queue\Job::class ) );
        $job->handle();

        Queue::assertPushed( PurgeCdn::class, fn( PurgeCdn $job ) => $job->client === 'outer' );

        try {
            $job->handle();
        } catch( ExceptionCollection ) {
        }

        // Outer clients would fetch the outdated content again if purging failed
        Queue::assertPushed( PurgeCdn::class, 1 );
    }


    public function testJobNextFastly() : void
    {
        config( ['cms.cdn.clients.fastly' => ['driver' => 'fastly', 'servers' => ['https://api.fastly.com'],
            'options' => ['authentication_token' => 'a', 'service_identifier' => 's', 'soft_purge' => true]]] );
        $this->http( new Response( 200 ), new Response( 200 ) );

        $job = new PurgeCdn( 'fastly', ['https://example.com/a'] );
        $job->handle();

        // Outer clients would fetch the outdated content again
        $job->next = [new PurgeCdn( 'cloudflare', ['https://example.com/a'] )];
        $job->handle();

        $this->assertSame( ['1', ''], array_map( fn( $item ) => $item['request']->getHeaderLine( 'Fastly-Soft-Purge' ), $this->history ) );
    }


    public function testJobRequestError() : void
    {
        $this->http( new Response( 500 ) );

        $queued = \Mockery::mock( \Illuminate\Contracts\Queue\Job::class );
        $queued->shouldNotReceive( 'fail' );

        $job = new PurgeCdn( 'cloudflare', ['https://example.com/a'] );
        $job->setJob( $queued );

        // Thrown errors are retried by the queue
        $this->expectException( ExceptionCollection::class );
        $job->handle();
    }


    public function testJobWildcards() : void
    {
        $this->http( new Response( 200 ) );

        Route::get( '{path?}', fn() => '' )->where( 'path', '.*' )->name( 'cms.page' );

        // Editors can use wildcards in page paths, which must not remove the content below
        ( new PurgeCdn( 'cloudflare', [Cdn::page( 'blog/*' )] ) )->handle();

        $this->assertCount( 1, $this->history );
        $this->assertSame( ['files' => ['https://example.com/blog/*']], json_decode( (string) $this->history[0]['request']->getBody(), true ) );
    }


    public function testJobQueries() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1'], 'queries' => true]]] );
        $this->http( new Response( 200 ) );

        ( new PurgeCdn( 'varnish', ['https://example.com/a.b', 'https://example.com/c?page=2'] ) )->handle();

        $this->assertCount( 1, $this->history );
        $ban = $this->history[0]['request'];
        $this->assertSame( 'BAN', $ban->getMethod() );
        $this->assertSame( '^(/a\.b|/c\?page\=2)(\?|$)', $ban->getHeaderLine( 'X-Url' ) );
        $this->assertSame( '^(example\.com)$', $ban->getHeaderLine( 'X-Host' ) );

        // URLs with query strings are only banned themselves
        $matches = preg_grep( '#' . $ban->getHeaderLine( 'X-Url' ) . '#', ['/a.b', '/a.b?x=1', '/a.b/c', '/c', '/c?page=2', '/c?page=20'] );
        $this->assertSame( ['/a.b', '/a.b?x=1', '/c?page=2'], array_values( $matches ) );
    }


    public function testJobQueriesEncoding() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1'], 'queries' => true]]] );
        $this->http( new Response( 200 ), new Response( 200 ) );

        ( new PurgeCdn( 'varnish', ['https://example.com:443/über', 'https://example.com/my file', 'https://example.com/a|b', 'http://example.com:8080/%C3%A4'] ) )->handle();

        // Same URLs and hosts like in the requests of the visitors
        $headers = array_map( fn( $entry ) => [$entry['request']->getHeaderLine( 'X-Host' ), $entry['request']->getHeaderLine( 'X-Url' )], $this->history );
        $this->assertSame( [
            ['^(example\.com)$', '^(/%C3%BCber|/my%20file|/a(\||%7C)b)(\?|$)'],
            ['^(example\.com\:8080)$', '^(/%C3%A4)(\?|$)'],
        ], $headers );
    }


    public function testJobQueriesBaseUri() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1'], 'base_uri' => 'https://example.com', 'queries' => true]]] );
        $this->http( new Response( 200 ), new Response( 200 ) );

        ( new PurgeCdn( 'varnish', ['/a', 'https://example.com/b'] ) )->handle();

        $this->assertSame( ['PURGE', 'BAN'], array_map( fn( $entry ) => $entry['request']->getMethod(), $this->history ) );
        $this->assertSame( 'example.com', $this->history[0]['request']->getHeaderLine( 'Host' ) );
    }


    public function testJobQueriesLength() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1'], 'queries' => true]]] );
        $this->http( ...array_fill( 0, 10, new Response( 200 ) ) );

        $paths = array_map( fn( $num ) => '/' . str_repeat( 'a', 1000 ) . $num, range( 1, 10 ) );
        ( new PurgeCdn( 'varnish', array_map( fn( $path ) => 'https://example.com' . $path, $paths ) ) )->handle();

        $bans = array_map( fn( $entry ) => $entry['request']->getHeaderLine( 'X-Url' ), $this->history );
        $this->assertCount( 4, $bans );
        $this->assertLessThan( 8000, max( array_map( strlen( ... ), $bans ) ) );

        foreach( $paths as $path ) {
            $this->assertCount( 1, array_filter( $bans, fn( $ban ) => preg_match( '#' . $ban . '#', $path . '?page=2' ) ) );
        }
    }


    public function testJobQueriesUnsupported() : void
    {
        config( ['cms.cdn.clients' => ['nginx' => ['driver' => 'nginx', 'servers' => ['10.0.0.1'], 'queries' => true]]] );
        $this->http( new Response( 200 ) );

        ( new PurgeCdn( 'nginx', ['https://example.com/a'] ) )->handle();

        $this->assertSame( 'PURGE', $this->history[0]['request']->getMethod() );
    }


    public function testJobServer() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1', '10.0.0.2']]]] );
        $this->http( new Response( 200 ) );

        ( new PurgeCdn( 'varnish', ['https://example.com/a'], '10.0.0.2' ) )->handle();
        ( new PurgeCdn( 'varnish', ['https://example.com/a'], '10.0.0.3' ) )->handle();

        $this->assertCount( 1, $this->history );
        $this->assertSame( 'http://10.0.0.2/a', (string) $this->history[0]['request']->getUri() );
    }


    public function testJobRefresh() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1'], 'refresh' => true]]] );
        $this->http( new Response( 200 ), new Response( 200 ) );

        ( new PurgeCdn( 'varnish', ['https://example.com/a'] ) )->handle();

        $this->assertSame( ['PURGE', 'GET'], array_map( fn( $entry ) => $entry['request']->getMethod(), $this->history ) );
        $this->assertSame( 'no-cache', $this->history[1]['request']->getHeaderLine( 'Cache-Control' ) );
    }


    public function testJobRefreshError() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1'], 'refresh' => true]]] );
        $this->http( new Response( 200 ), new Response( 200 ), new Response( 404 ), new Response( 302 ) );

        // Deleted or protected pages can't be refreshed, so all are purged before
        ( new PurgeCdn( 'varnish', ['https://example.com/deleted', 'https://example.com/protected'] ) )->handle();

        $this->assertSame( ['PURGE', 'PURGE', 'GET', 'GET'], array_map( fn( $entry ) => $entry['request']->getMethod(), $this->history ) );
    }


    public function testJobRefreshPurgeError() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1'], 'refresh' => true]]] );
        $this->http( new Response( 405 ), new Response( 200 ) );

        // Refreshing could return the outdated content from the cache
        try {
            ( new PurgeCdn( 'varnish', ['https://example.com/a'] ) )->handle();
            $this->fail( 'Rejected purges must fail' );
        } catch( ExceptionCollection ) {
            $this->assertCount( 1, $this->history );
        }
    }


    public function testJobRefreshNext() : void
    {
        config( ['queue.default' => 'database', 'cms.cdn.clients.varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1'], 'refresh' => true]] );
        Bus::fake();

        $queued = [];
        $this->app->instance( 'cms.cdn.http', new Client( new GuzzleClient( ['handler' => function( $request ) use ( &$queued ) {
            $queued[$request->getMethod()] = Bus::dispatched( PurgeCdn::class )->count();
            return new FulfilledPromise( new Response( 200 ) );
        }] ) ) );

        $job = ( new PurgeCdn( 'varnish', ['https://example.com/a'] ) )->withFakeQueueInteractions();
        $job->next = [new PurgeCdn( 'cloudflare', ['https://example.com/a'] )];
        $job->handle();

        // Slow pages must not prevent purging the outer client
        $this->assertSame( ['PURGE' => 0, 'GET' => 1], $queued );
    }


    public function testJobRefreshTime() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1', '10.0.0.2', '10.0.0.3'], 'refresh' => true]]] );

        $count = 0;
        $this->app->instance( 'cms.cdn.http', new Client( new GuzzleClient( ['handler' => function( $request ) use ( &$count ) {
            if( $request->getMethod() === 'GET' && ++$count === Cdn::CHUNK_SMALL ) {
                $this->travel( 30 )->seconds();
            }

            return new FulfilledPromise( new Response( 200 ) );
        }] ) ) );

        ( new PurgeCdn( 'varnish', array_map( fn( $num ) => "https://example.com/{$num}", range( 1, Cdn::CHUNK_SMALL ) ) ) )->handle();

        // The remaining batches would exceed the time limit of the worker
        $this->assertSame( Cdn::CHUNK_SMALL, $count );
    }


    public function testJobRefreshServers() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1', '10.0.0.2', '10.0.0.3'], 'refresh' => true]]] );

        $open = $max = $count = 0;
        $this->app->instance( 'cms.cdn.http', new Client( new GuzzleClient( ['handler' => function( $request ) use ( &$count, &$max, &$open ) {
            if( $request->getMethod() === 'GET' ) {
                $count++;
                $max = max( $max, ++$open );
            }

            $promise = new Promise( function() use ( &$promise, &$open, $request ) {
                $open -= $request->getMethod() === 'GET' ? 1 : 0;
                $promise->resolve( new Response( 200 ) );
            } );

            return $promise;
        }] ) ) );

        ( new PurgeCdn( 'varnish', array_map( fn( $num ) => "https://example.com/{$num}", range( 1, Cdn::CHUNK_SMALL ) ) ) )->handle();

        // All servers fetch all pages, but not at the same time
        $this->assertSame( [Cdn::CHUNK_SMALL * 3, Cdn::CHUNK_SMALL], [$count, $max] );
    }


    public function testJobRefreshQueries() : void
    {
        config( ['cms.cdn.clients' => ['varnish' => ['driver' => 'varnish', 'servers' => ['10.0.0.1'], 'queries' => true, 'refresh' => true]]] );
        $this->http( new Response( 200 ), new Response( 200 ) );

        ( new PurgeCdn( 'varnish', ['https://example.com/a'] ) )->handle();

        $this->assertSame( ['BAN', 'GET'], array_map( fn( $entry ) => $entry['request']->getMethod(), $this->history ) );
    }


    public function testJobFailed() : void
    {
        Log::spy();
        $job = new PurgeCdn( 'cloudflare', ['https://example.com/a'] );

        // Equal errors are logged only once
        $job->failed( new \RuntimeException( 'secret ' . uniqid() ) );
        $job->failed( new \RuntimeException( 'secret ' . uniqid() ) );

        Log::shouldHaveReceived( 'warning' )->once()->with( 'cms.cdn.purge_failed', \Mockery::on( fn( array $data ) =>
            $data['client'] === 'cloudflare' && $data['error'] === \RuntimeException::class && !str_contains( serialize( $data ), 'secret' )
        ) );
    }


    public function testJobMetrics() : void
    {
        $observed = [];
        Event::listen( Observed::class, function( Observed $event ) use ( &$observed ) { $observed[] = $event; } );
        $this->http( new Response( 200 ), new Response( 500 ) );

        ( new PurgeCdn( 'cloudflare', ['https://example.com/a'], null, 't1' ) )->handle();

        try {
            ( new PurgeCdn( 'cloudflare', [Cdn::ALL] ) )->handle();
        } catch( ExceptionCollection ) {
        }

        $this->assertCount( 2, $observed );
        $this->assertSame( ['cdn', 'cdn:purge', 't1', ['client' => 'cloudflare', 'success' => true]],
            [$observed[0]->source, $observed[0]->action, $observed[0]->tenant, $observed[0]->dimensions]
        );
        $this->assertSame( ['cdn:clear', ['client' => 'cloudflare', 'success' => false]], [$observed[1]->action, $observed[1]->dimensions] );
    }


    public function testJobRemovedClient() : void
    {
        config( ['cms.cdn.clients' => []] );

        ( new PurgeCdn( 'cloudflare', ['https://example.com/a'] ) )->handle();

        $this->assertSame( [10, 60, 300, 900], ( new PurgeCdn( 'cloudflare', [] ) )->backoff() );
    }


    public function testNginxPurgeLocation() : void
    {
        $config = ['driver' => 'nginx', 'servers' => ['10.0.0.1'], 'options' => ['purge_location' => '/purge']];
        $paths = ['', '?page=2', '/', '/e', '/exam', '/about', '/blog/a?page=2'];
        $this->http( ...array_map( fn() => new Response( 200 ), $paths ) );

        foreach( $paths as $path ) {
            Cdn::invalidator( $config )->invalidatePath( 'https://example.com' . $path )->flush();
        }

        foreach( $paths as $idx => $path )
        {
            $request = $this->history[$idx]['request'];
            $this->assertSame( 'http://10.0.0.1/purge/' . ltrim( $path, '/' ), (string) $request->getUri() );
            $this->assertSame( 'example.com', $request->getHeaderLine( 'Host' ) );
        }
    }
}
