<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Events\PageInvalidated;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Utils;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;


class MultiDomainPageControllerTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected $seeder = TestSeeder::class;


    protected function defineEnvironment( $app )
    {
        parent::defineEnvironment( $app );

        $app['config']->set( 'app.url', 'https://mydomain.tld' );
        $app['config']->set( 'cms.multidomain', true );
        $app['config']->set( 'cms.theme.cache', 'array' );
    }


    public function testDottedDomainServesRobotsTxt() : void
    {
        PageView::where( 'tag', 'root' )->firstOrFail()->variant->update( ['config' => [
            'robots-txt' => [
                'type' => 'robots-txt',
                'data' => ['text' => "User-agent: *\nDisallow: /private"],
                'files' => [],
            ],
        ]] );

        $this->get( 'https://mydomain.tld/robots.txt' )
            ->assertOk()
            ->assertContent(
                "User-agent: *\nDisallow: /private\n\n"
                    . "Sitemap: https://mydomain.tld/sitemap.xml\n"
                    . "Sitemap: https://mydomain.tld/sitemap-news.xml\n"
            );

        $response = $this->get( 'https://mydomain.tld/robots.txt' );
        $this->assertTrue( $response->headers->hasCacheControlDirective( 'public' ) );

        $response = $this->get( 'https://otherdomain.tld/robots.txt' )
            ->assertOk()
            ->assertContent(
                "Sitemap: https://otherdomain.tld/sitemap.xml\n"
                    . "Sitemap: https://otherdomain.tld/sitemap-news.xml\n"
            );

        $this->assertTrue( $response->headers->hasCacheControlDirective( 'private' ) );
        $this->assertTrue( $response->headers->hasCacheControlDirective( 'no-store' ) );
    }


    public function testDomainRouteConstraint() : void
    {
        $this->assertSame( ['domain' => '[a-z0-9._:\[\]-]+'], Utils::routeGroup()['where'] );

        $this->get( 'https://cms_web/robots.txt' )->assertOk();
        $this->get( 'https://[::1]/robots.txt' )->assertOk();
    }


    public function testDomains() : void
    {
        $this->assertContains( 'mydomain.tld', Utils::domains() );
        $this->assertNotContains( 'otherdomain.tld', Utils::domains() );
    }


    public function testDomainsOfOtherTenant() : void
    {
        $this->assertContains( 'mydomain.tld', Utils::domains() );
        $this->assertSame( [], \Aimeos\Cms\Tenancy::run( 'other', fn() => Utils::domains() ) );
    }


    public function testDomainsWithoutLocks() : void
    {
        $apc = $this->createMock( \Illuminate\Cache\ApcWrapper::class );
        $apc->method( 'get' )->willReturn( null );
        $apc->expects( $this->once() )->method( 'put' )->willReturn( true );

        \Illuminate\Support\Facades\Cache::extend( 'nolock', fn() => \Illuminate\Support\Facades\Cache::repository( new \Illuminate\Cache\ApcStore( $apc ) ) );
        config( ['cache.stores.nolock' => ['driver' => 'nolock'], 'cache.default' => 'nolock'] );

        $this->assertContains( 'mydomain.tld', Utils::domains() );
    }


    public function testDomainsKnowsInvalidatedDomain() : void
    {
        $this->assertNotContains( 'new.tld', Utils::domains() );

        PageVariant::where( 'domain', 'mydomain.tld' )->update( ['domain' => 'new.tld'] );
        $this->assertNotContains( 'new.tld', Utils::domains() );

        PageInvalidated::dispatch( 'new.tld', [''] );
        $this->assertContains( 'new.tld', Utils::domains() );
    }


    public function testUnknownDomainIsNotCached() : void
    {
        $response = $this->get( 'https://otherdomain.tld/' )->assertNotFound();

        $this->assertTrue( $response->headers->hasCacheControlDirective( 'no-store' ) );
    }


    public function testDottedDomainServesRootPage() : void
    {
        $this->get( 'https://mydomain.tld/' )
            ->assertOk()
            ->assertSee( 'Welcome to Laravel CMS' )
            ->assertSee( '<link rel="canonical" href="https://mydomain.tld"', false )
            ->assertSee( 'action="https://mydomain.tld/cmsapi/search?q=_term_&amp;locale=en"', false );

        $this->get( 'https://mydomain.tld/?source=test' )
            ->assertOk()
            ->assertSee( 'Welcome to Laravel CMS' );

        $this->get( 'https://mydomain.tld/sitemap-1.xml' )
            ->assertOk();
    }
}
