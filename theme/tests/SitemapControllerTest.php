<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Permission;
use Aimeos\Cms\Access;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\PageAccess;


class SitemapControllerTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected $seeder = TestSeeder::class;

    public function testIndex()
    {
        $controller = new \Aimeos\Cms\Controllers\SitemapController();

        ob_start(); // Capture output from stream callback
        $response = $controller->index();
        $response->getCallback()(); // execute the streaming closure
        $content = ob_get_clean();

        // Assertions
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('application/xml', $response->headers->get('Content-Type'));

        // Basic XML structure
        $this->assertStringStartsWith('<?xml', $content);
        $this->assertStringContainsString('<urlset', $content);
        $this->assertStringContainsString('</urlset>', $content);

        $this->assertStringContainsString('<loc><![CDATA[http://localhost/hidden]]></loc>', $content);
        $this->assertStringContainsString('<loc><![CDATA[http://localhost/disabled-child]]></loc>', $content);
        $this->assertStringNotContainsString('http://localhost/disabled]]>', $content);
    }


    public function testLastmod()
    {
        $controller = new class extends \Aimeos\Cms\Controllers\SitemapController {
            public function date( ?string $date, \DateTimeZone $tz ) : string {
                return $this->lastmod( $date, $tz, $this->offset( $tz ) );
            }
        };

        $utc = new \DateTimeZone( 'UTC' );
        $fixed = new \DateTimeZone( '+02:00' );
        $berlin = new \DateTimeZone( 'Europe/Berlin' );

        $this->assertEquals( '', $controller->date( null, $utc ) );
        $this->assertEquals( '2026-12-01T10:20:30+00:00', $controller->date( '2026-12-01 10:20:30', $utc ) );
        $this->assertEquals( '2026-12-01T10:20:30+00:00', $controller->date( '2026-12-01 10:20:30.000', $utc ) );
        $this->assertEquals( '2026-12-01T10:20:30+02:00', $controller->date( '2026-12-01 10:20:30', $fixed ) );
        $this->assertEquals( '2026-12-01T10:20:30+01:00', $controller->date( '2026-12-01 10:20:30', $berlin ) );
        $this->assertEquals( '2026-07-01T10:20:30+02:00', $controller->date( '2026-07-01 10:20:30', $berlin ) );
        $this->assertEquals( '2026-12-01T10:20:30-01:00', $controller->date( '2026-12-01T10:20:30-01:00', $utc ) );
    }


    public function testIndexExcludesNoindex()
    {
        \Aimeos\Cms\Models\PageView::where( 'path', 'hidden' )->firstOrFail()->variant->update( ['meta' => ['robots' => [
                'type' => 'robots',
                'data' => ['index' => 'noindex'],
                'files' => [],
            ]]] );

        $controller = new \Aimeos\Cms\Controllers\SitemapController();

        ob_start();
        $response = $controller->index();
        $response->getCallback()();
        $content = ob_get_clean();

        $this->assertStringNotContainsString( 'http://localhost/hidden]]>', $content );
        $this->assertStringContainsString( '<loc><![CDATA[http://localhost/disabled-child]]></loc>', $content );
    }


    public function testIndexMultidomain()
    {
        config( ['cms.multidomain' => true] );
        PageView::where( 'path', 'hidden' )->firstOrFail()->variant->update( ['domain' => 'other.test'] );

        $controller = new \Aimeos\Cms\Controllers\SitemapController();

        ob_start();
        $response = $controller->index();
        $response->getCallback()();
        $content = ob_get_clean();

        $this->assertStringNotContainsString( 'hidden', $content );
        $this->assertStringContainsString( 'disabled-child', $content );
    }


    public function testIndexUnknownDomainNotCached()
    {
        config( ['cms.multidomain' => true] );

        $route = new \Illuminate\Routing\Route( 'GET', 'sitemap.xml', [] );
        $route->bind( request() );
        $route->setParameter( 'domain', 'unknown.test' );
        request()->setRouteResolver( fn() => $route );

        $key = 'cms-sitemap:' . \Aimeos\Cms\Tenancy::value() . ':unknown.test:50000';
        $response = ( new \Aimeos\Cms\Controllers\SitemapController() )->index();

        config( ['cms.multidomain' => false] );

        $this->assertEquals( 200, $response->getStatusCode() );
        $this->assertFalse( \Illuminate\Support\Facades\Cache::has( $key ) );
    }


    public function testIndexCached()
    {
        \Illuminate\Support\Facades\Cache::flush();
        ( new \Aimeos\Cms\Controllers\SitemapController() )->index();

        $this->assertTrue( \Illuminate\Support\Facades\Cache::has( 'cms-sitemap:' . \Aimeos\Cms\Tenancy::value() . '::50000' ) );
    }


    public function testIndexLocked()
    {
        \Illuminate\Support\Facades\Cache::flush();
        $lock = \Illuminate\Support\Facades\Cache::lock( 'cms-sitemap:' . \Aimeos\Cms\Tenancy::value() . '::50000:lock', 120 );
        $lock->get();

        $controller = new class extends \Aimeos\Cms\Controllers\SitemapController {
            protected const LOCK_WAIT = 0;
        };

        // requests don't wait long while another request builds the statistics
        try {
            $controller->index();
            $this->fail( 'Expected 503 response' );
        } catch( \Symfony\Component\HttpKernel\Exception\HttpException $e ) {
            $this->assertSame( 503, $e->getStatusCode() );
            $this->assertSame( '60', (string) $e->getHeaders()['Retry-After'] );
        } finally {
            $lock->release();
        }
    }


    public function testNews()
    {
        config( ['app.name' => 'Application name', 'app.locale' => 'de_DE'] );

        PageView::where( 'tag', 'root' )->firstOrFail()->variant->update( ['config' => [
            'website' => [
                'type' => 'website',
                'data' => ['title' => 'CMS & News'],
                'files' => [],
            ],
        ]] );

        PageView::where( 'tag', 'article' )->firstOrFail()->variant->forceFill( [
            'created_at' => now()->subHour(),
            'lang' => '',
            'path' => 'current & news',
            'tag' => '',
            'title' => 'Current & News',
            'type' => 'news',
        ] )->save();
        PageView::where( 'path', 'hidden' )->firstOrFail()->variant->forceFill( [
            'created_at' => now()->subHours( 2 ),
            'lang' => 'en_US',
            'title' => 'Hidden News',
            'type' => 'news',
        ] )->save();
        PageView::where( 'path', 'dev' )->firstOrFail()->variant->forceFill( [
            'created_at' => now()->subDays( 3 ),
            'type' => 'news',
        ] )->save();
        PageView::where( 'path', 'disabled' )->firstOrFail()->variant->forceFill( [
            'created_at' => now()->subHour(),
            'type' => 'news',
        ] )->save();

        $response = $this->get( '/sitemap-news.xml' );
        $content = $response->streamedContent();

        $response->assertOk();
        $response->assertHeader( 'Content-Type', 'application/xml' );
        $this->assertStringContainsString( 'xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"', $content );
        $this->assertStringContainsString( '<loc><![CDATA[http://localhost/current%20%26%20news]]></loc>', $content );
        $this->assertStringContainsString( '<news:name>CMS &amp; News</news:name>', $content );
        $this->assertStringContainsString( '<news:language>de</news:language>', $content );
        $this->assertStringContainsString( '<news:language>en</news:language>', $content );
        $this->assertStringContainsString( '<news:title>Current &amp; News</news:title>', $content );
        $this->assertStringContainsString( '<loc><![CDATA[http://localhost/hidden]]></loc>', $content );
        $this->assertStringNotContainsString( 'http://localhost/dev]]>', $content );
        $this->assertStringNotContainsString( 'http://localhost/disabled]]>', $content );
        $this->assertLessThan( strpos( $content, 'http://localhost/hidden]]>' ), strpos( $content, 'http://localhost/current%20%26%20news]]>' ) );
    }


    public function testNoncanonicalOriginIsNotSharedCacheable(): void
    {
        config( ['app.url' => 'https://shop.example', 'cms.multidomain' => false] );

        $response = $this->withServerVariables( [
            'HTTPS' => 'on',
            'SERVER_PORT' => 443,
            'HTTP_HOST' => 'evil.example',
        ] )->get( '/sitemap.xml' );

        $response->assertOk();
        $this->assertTrue( $response->headers->hasCacheControlDirective( 'private' ) );
        $this->assertTrue( $response->headers->hasCacheControlDirective( 'no-store' ) );
        $this->assertFalse( $response->headers->hasCacheControlDirective( 'public' ) );
        $this->assertFalse( $response->headers->has( 'Expires' ) );
    }


    public function testSitemapRoutesDoNotStartWebSessions(): void
    {
        foreach( ['cms.sitemap', 'cms.sitemap.chunk', 'cms.sitemap.news'] as $name )
        {
            $route = app( 'router' )->getRoutes()->getByName( $name );
            $this->assertNotNull( $route );
            $middleware = $route->gatherMiddleware();

            $this->assertNotContains( 'web', $middleware );
            $this->assertContains( 'throttle:cms-sitemap', $middleware );
        }
    }


    public function testSitemapRateLimitAllowsIndexChunksAndNews(): void
    {
        \Illuminate\Support\Facades\RateLimiter::clear( md5( 'cms-sitemap' . '127.0.0.1' ) );

        foreach( ['/sitemap.xml', '/sitemap-news.xml', '/sitemap-1.xml'] as $url ) {
            $this->assertNotEquals( 429, $this->get( $url )->getStatusCode(), $url );
        }
    }


    public function testIndexExcludesRestrictedPages()
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();
        Access::using( fn() => [] );
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );

        $controller = new \Aimeos\Cms\Controllers\SitemapController();

        ob_start();
        $response = $controller->index();
        $response->getCallback()();
        $content = ob_get_clean();

        $this->assertStringNotContainsString( 'http://localhost/hidden]]>', $content );
        $this->assertStringContainsString( '<loc><![CDATA[http://localhost/disabled-child]]></loc>', $content );
    }


    public function testEditorCannotExposeUnpublishedPagesInPublicSitemap()
    {
        $user = new \App\Models\User( ['cmsperms' => ['page:view']] );
        $user->tenant_id = 'test';
        $this->actingAs( $user );

        $controller = new \Aimeos\Cms\Controllers\SitemapController();

        ob_start();
        $response = $controller->index();
        $response->getCallback()();
        $content = ob_get_clean();

        $this->assertStringNotContainsString( 'http://localhost/disabled]]>', $content );
        $this->assertStringContainsString( 'public', (string) $response->headers->get( 'Cache-Control' ) );
    }


    public function testIndexAsSitemapIndex()
    {
        $controller = new SitemapControllerLowThreshold();

        $response = $controller->index();
        $content = $response->getContent();

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString('<sitemapindex', $content);
        $this->assertStringContainsString('</sitemapindex>', $content);
        $this->assertStringContainsString('<loc>http://localhost/sitemap-1.xml</loc>', $content);
        $this->assertStringNotContainsString('<urlset', $content);
    }


    public function testChunk()
    {
        $controller = new SitemapControllerLowThreshold();

        ob_start();
        $response = $controller->chunk(1);
        $response->getCallback()();
        $content = ob_get_clean();

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString('<urlset', $content);
        $this->assertStringContainsString('</urlset>', $content);
        $this->assertStringContainsString('<loc><![CDATA[http://localhost/', $content);
    }


    public function testChunksListAllUrlsOnce()
    {
        $content = fn( $response ) => ( function() use ( $response ) {
            ob_start();
            $response->getCallback()();
            return ob_get_clean();
        } )();
        $locs = fn( string $xml ) => preg_match_all( '#<loc><!\[CDATA\[(.*?)\]\]></loc>#', $xml, $m ) ? $m[1] : [];

        $all = $locs( $content( ( new \Aimeos\Cms\Controllers\SitemapController() )->index() ) );
        $controller = new SitemapControllerLowThreshold();
        $chunks = [];

        for( $n = 1; $n <= (int) ceil( count( $all ) / 2 ) + 1; $n++ )
        {
            try {
                $chunks = array_merge( $chunks, $locs( $content( $controller->chunk( $n ) ) ) );
            } catch( \Symfony\Component\HttpKernel\Exception\NotFoundHttpException ) {
                break;
            }
        }

        sort( $all );
        sort( $chunks );
        $this->assertNotEmpty( $all );
        $this->assertSame( $all, $chunks );
    }


    public function testChunkOutOfRange()
    {
        $controller = new SitemapControllerLowThreshold();

        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $controller->chunk(999);
    }
}


class SitemapControllerLowThreshold extends \Aimeos\Cms\Controllers\SitemapController
{
    protected const URLS_PER_SITEMAP = 2;
}
