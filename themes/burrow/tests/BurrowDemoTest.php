<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Database\Seeders\BurrowDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;


class BurrowDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp() : void
    {
        parent::setUp();

        ( new BurrowDemo( 'burrow', 'burrow' ) )->seed();
        Tenancy::valueUsing( fn() => 'burrow' );
    }


    public function testDemo() : void
    {
        $this->assertSame( 'burrow', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
        $this->assertCount( 4, PageView::all() );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-burrow', false );
        $response->assertSee( '"@type":"LocalBusiness"', false );
        $response->assertSee( '"potentialAction":{"@type":"ReserveAction","target":"http://localhost/boarding#booking"}', false );
        $response->assertSee( 'href="tel:+49895557240"', false );
        $response->assertSee( 'class="topbar"', false );
        $response->assertSee( 'class="action-bar"', false );
        $response->assertSee( 'class="background zoom"', false );
        $response->assertSee( '<a href="/boarding#booking">Book a stay</a>', false );
        $response->assertSee( 'class="webcam" href="https://cam.hazel-hound.example"', false );
        $response->assertSee( 'Mon–Sat 7:00–10:00' );
        $response->assertSee( 'class="suite-list"', false );
        $response->assertSee( 'Garden suite' );
        $response->assertDontSee( 'Senior suite' );
    }


    public function testBoarding() : void
    {
        $response = $this->get( '/boarding' );

        $response->assertOk();
        $response->assertSee( '{"@context":"https://schema.org","@type":"ItemList"', false );
        $response->assertSee( '"@type":"Service"', false );
        $response->assertSee( '"priceCurrency":"EUR"', false );
        $response->assertSee( '<span class="badge">Most booked</span>', false );
        $response->assertSee( '<dt>Space</dt>', false );
        $response->assertSee( '€49.00' );
        $response->assertSee( 'Senior suite' );
        $response->assertSee( 'Window loft' );
    }


    public function testSuitesInvalid() : void
    {
        $page = PageView::where( 'path', 'boarding' )->firstOrFail();
        $content = $page->content;
        $content[1]->data->items[0]->name = ' ';
        $content[1]->data->items[1]->price = 'none';
        $page->variant->update( ['content' => $content] );

        $response = $this->get( '/boarding' );

        $response->assertOk();
        $response->assertDontSee( 'Cosy room' );
        $response->assertSee( 'Garden suite' );
        $response->assertDontSee( '€49.00' );
    }


    public function testPages() : void
    {
        foreach( ['/boarding', '/day-care', '/visit'] as $path ) {
            $this->get( $path )->assertOk();
        }

        $this->get( '/day-care' )->assertSee( 'Puppy club on Wednesdays' );
        $this->get( '/visit' )->assertSee( 'Wasserburger Landstraße 210' );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\BurrowServiceProvider',
        ] );
    }
}
