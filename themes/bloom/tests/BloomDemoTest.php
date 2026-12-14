<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Database\Seeders\BloomDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;


class BloomDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp() : void
    {
        parent::setUp();

        ( new BloomDemo( 'bloom', 'bloom' ) )->seed();
        Tenancy::valueUsing( fn() => 'bloom' );
    }


    public function testDemo() : void
    {
        $this->assertSame( 'bloom', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
        $this->assertCount( 4, PageView::all() );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-bloom', false );
        $response->assertSee( '"@type":"Florist"', false );
        $response->assertSee( '"potentialAction":{"@type":"OrderAction","target":"http://localhost/shop"}', false );
        $response->assertSee( '"areaServed":["Hamburg","Altona","Ottensen","Eimsbüttel","Blankenese"]', false );
        $response->assertSee( 'href="tel:+49405553820"', false );
        $response->assertSee( 'class="topbar"', false );
        $response->assertSee( 'class="action-bar"', false );
        $response->assertSee( 'class="background zoom"', false );
        $response->assertSee( '<li><a href="tel:+49405553820">+49 40 555 38 20</a></li>', false );
        $response->assertSee( 'class="offer-list layout-feature"', false );
        $response->assertSee( 'Order flowers' );
        $response->assertSee( 'Peony cloud' );
    }


    public function testOffers() : void
    {
        $response = $this->get( '/shop' );

        $response->assertOk();
        $response->assertSee( 'bloom-offers', false );
        $response->assertSee( 'class="offer-list layout-grid"', false );
        $response->assertSee( '{"@context":"https://schema.org","@type":"ItemList"', false );
        $response->assertSee( '"@type":"Product"', false );
        $response->assertSee( '"priceCurrency":"EUR"', false );
        $response->assertSee( '"priceValidUntil":"' . now()->addDays( 7 )->toDateString() . '"', false );
        $response->assertSee( '<s class="regular"><span class="label">Regular price</span> €28.00</s>', false );
        $response->assertSee( '<span class="badge">−20%</span>', false );
        $response->assertSee( 'Offer ends' );
        $response->assertSee( 'per stem' );
    }


    public function testOffersExpired() : void
    {
        $page = PageView::where( 'path', 'shop' )->firstOrFail();
        $content = $page->content;
        $content[1]->data->items[0]->until = now()->subDay()->toDateString();
        $content[1]->data->items[1]->price = 'none';
        $content[1]->data->items[2]->regular = 10;
        $page->variant->update( ['content' => $content] );

        $response = $this->get( '/shop' );

        $response->assertOk();
        $response->assertDontSee( 'Peony cloud' );
        $response->assertDontSee( 'Apricot morning' );
        $response->assertSee( 'Tulip mix' );
        $response->assertDontSee( '€10.00' );
    }


    public function testPages() : void
    {
        foreach( ['/shop', '/weddings', '/visit'] as $path ) {
            $this->get( $path )->assertOk();
        }

        $this->get( '/weddings' )->assertSee( 'Colours and ideas' );
        $this->get( '/visit' )->assertSee( 'Bahrenfelder Straße 142' );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\BloomServiceProvider',
        ] );
    }
}
