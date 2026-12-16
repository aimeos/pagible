<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Database\Seeders\ShutterDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;


class ShutterDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp() : void
    {
        parent::setUp();

        ( new ShutterDemo( 'shutter', 'shutter' ) )->seed();
        Tenancy::valueUsing( fn() => 'shutter' );
    }


    public function testDemo() : void
    {
        $journal = PageView::where( 'path', 'journal' )->firstOrFail();
        $portfolio = PageView::where( 'path', 'portfolio' )->firstOrFail();
        $items = PageView::where( 'type', 'blog' )->get();

        $this->assertCount( 2, $items );
        $this->assertTrue( $items->every( fn( $item ) => $item->parent_id === $journal->id ) );
        $this->assertSame( 4, PageView::where( 'parent_id', $portfolio->id )->count() );
        $this->assertSame( 'shutter', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-shutter', false );
        $response->assertSee( 'class="shutter-showcase"', false );
        $response->assertSee( 'class="showcase-toggle"', false );
        $response->assertSee( 'class="series-list layout-editorial"', false );
        $response->assertDontSee( 'class="series-filter"', false );
        $response->assertSee( 'class="frame-split"', false );
        $response->assertSee( '30s · f/11 · ISO 100' );
        $response->assertSee( 'class="gallery-list layout-justified"', false );
        $response->assertSee( 'class="gallery-dialog"', false );
        $response->assertSee( '"@type":"ProfessionalService"', false );
        $response->assertSee( '"@type":"ReserveAction"', false );
        $response->assertSee( '<li class="booking">', false );
        $response->assertSee( 'class="profiles"', false );
        $response->assertSee( 'Booking weddings for 2027' );
        $response->assertSee( 'Light, <em>held still</em>', false );
    }


    public function testJournal() : void
    {
        $response = $this->get( '/journal' );

        $response->assertOk();
        $response->assertSee( 'class="list-item"', false );
        $response->assertSee( 'Ten Minutes of Blue Hour at Moraine Lake' );
        $response->assertSee( '<a href="http://localhost/journal" class="active" aria-current="page">', false );
    }


    public function testPages() : void
    {
        foreach( ['/about', '/services', '/contact', '/imprint', '/privacy'] as $path ) {
            $this->get( $path )->assertOk();
        }

        $this->get( '/about' )->assertSee( 'What is in my bag' );
        $this->get( '/services' )->assertSee( 'Second photographer' );
        $this->get( '/contact' )->assertSee( 'Tell me about your plans' );
        $this->get( '/imprint' )->assertSee( 'fictional photographer' );
    }


    public function testPortfolio() : void
    {
        $response = $this->get( '/portfolio' );

        $response->assertOk();
        $response->assertSee( 'class="series-filter"', false );
        $response->assertSee( 'data-category="Wedding"', false );
        $response->assertSee( 'class="series-list layout-grid"', false );

        $this->get( '/northern-quiet' )->assertOk()->assertSee( 'class="gallery-list layout-masonry"', false );
        $this->get( '/window-light' )->assertOk()->assertSee( 'class="gallery-list layout-justified"', false );
        $this->get( '/two-by-the-sea' )->assertOk()->assertSee( 'A wedding day with me' );
        $this->get( '/concrete-poems' )->assertOk()->assertSee( 'class="gallery-list layout-filmstrip"', false );
    }


    public function testPost() : void
    {
        $response = $this->get( '/blue-hour-at-moraine-lake' );

        $response->assertOk();
        $response->assertSee( 'class="frame-full"', false );
        $response->assertSee( 'Fujifilm GFX 100S' );
        $response->assertSee( 'class="gallery-list layout-filmstrip"', false );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\ShutterServiceProvider',
        ] );
    }
}
