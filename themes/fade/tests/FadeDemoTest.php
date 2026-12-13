<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Database\Seeders\FadeDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;


class FadeDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp() : void
    {
        parent::setUp();

        ( new FadeDemo( 'fade', 'fade' ) )->seed();
        Tenancy::valueUsing( fn() => 'fade' );
    }


    public function testActionBarDisabled() : void
    {
        $home = PageView::where( 'tag', 'root' )->firstOrFail();
        $config = $home->config;
        $config->{'fade::shop'}->data->{'action-bar'} = false;
        $home->variant->update( ['config' => $config] );

        $this->get( '/' )->assertDontSee( 'class="action-bar"', false );
    }


    public function testDemo() : void
    {
        $journal = PageView::where( 'path', 'journal' )->firstOrFail();
        $items = PageView::where( 'type', 'blog' )->get();

        $this->assertCount( 3, $items );
        $this->assertTrue( $items->every( fn( $item ) => $item->parent_id === $journal->id ) );
        $this->assertSame( 'fade', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-fade', false );
        $response->assertSee( '"@type": "BarberShop"', false );
        $response->assertSee( '"@type": "ReserveAction"', false );
        $response->assertSee( '"@type": "OfferCatalog"', false );
        $response->assertSee( '"url": "http://localhost/services"', false );
        $response->assertSee( '"priceRange": "€€"', false );
        $response->assertSee( '"dayOfWeek": "https://schema.org/Saturday"', false );
        $response->assertDontSee( 'servesCuisine', false );
        $response->assertSee( 'Walk-ins welcome Tuesday to Friday until 17:00' );
        $response->assertSee( 'Please cancel at least 12 hours before your appointment.' );
        $response->assertSee( '<li class="book">', false );
        $response->assertSee( 'Book now' );
        $response->assertSee( 'class="action-bar"', false );
        $response->assertSee( 'class="call" href="tel:+4922198765430"', false );
        $response->assertSee( 'class="hours"', false );
        $response->assertSee( 'Dean Kingsley' );
    }


    public function testJournal() : void
    {
        $response = $this->get( '/journal' );

        $response->assertOk();
        $response->assertSee( 'class="list-item"', false );
        $response->assertSee( 'How to Ask Your Barber for the Right Fade' );
        $response->assertSee( '<a href="http://localhost/journal" class="active" aria-current="page">', false );
    }


    public function testPages() : void
    {
        foreach( ['/services', '/shaves', '/first-cut', '/barbers', '/careers', '/gift-cards', '/journal', '/visit', '/book', '/imprint', '/privacy'] as $path ) {
            $this->get( $path )->assertOk();
        }

        $this->get( '/barbers' )->assertSee( 'Omar Haddad' );
        $this->get( '/beard-care' )->assertSee( 'Questions from the chair' );
    }


    public function testServices() : void
    {
        $response = $this->get( '/services' );

        $response->assertOk();
        $response->assertSee( 'The full menu' );
        $response->assertSee( 'Skin fade <code>bestseller</code> <strong>42</strong>', false );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\FadeServiceProvider',
        ] );
    }
}
