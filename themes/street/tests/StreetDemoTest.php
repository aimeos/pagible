<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Database\Seeders\StreetDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;


class StreetDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp() : void
    {
        parent::setUp();

        ( new StreetDemo( 'street', 'street' ) )->seed();
        Tenancy::valueUsing( fn() => 'street' );
    }


    public function testDemo() : void
    {
        $this->assertSame( 'street', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
        $this->assertCount( 4, PageView::all() );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-street', false );
        $response->assertSee( '"@type":"FoodEstablishment"', false );
        $response->assertSee( '"hasMenu":"http://localhost/menu"', false );
        $response->assertSee( '"areaServed":["Cologne","Bonn","Düsseldorf","Leverkusen"]', false );
        $response->assertSee( 'href="tel:+492215550247"', false );
        $response->assertSee( 'class="stop-list"', false );
        $response->assertSee( 'Ehrenfeld Street Market' );
        $response->assertDontSee( 'Rheinpark Food Festival' );
    }


    public function testPages() : void
    {
        foreach( ['/menu', '/stops', '/catering'] as $path ) {
            $this->get( $path )->assertOk();
        }

        $this->get( '/menu' )->assertSee( 'Loaded nachos' );
        $this->get( '/catering' )->assertSee( 'Number of guests' );
    }


    public function testStops() : void
    {
        $response = $this->get( '/stops' );

        $response->assertOk();
        $response->assertSee( 'stop is-today', false );
        $response->assertSee( 'is-cancelled', false );
        $response->assertSee( 'is-weekly', false );
        $response->assertSee( 'Today' );
        $response->assertSee( 'Cancelled' );
        $response->assertSee( 'Weekly' );
        $response->assertSee( '{"@context":"https://schema.org","@type":"FoodEvent"', false );
        $response->assertSee( 'https://schema.org/EventCancelled', false );
        $response->assertSee( 'https://www.openstreetmap.org/search?query=', false );
    }


    public function testStopsHidePastDates() : void
    {
        $page = PageView::where( 'path', 'stops' )->firstOrFail();
        $content = $page->content;
        $content[0]->data->items[0]->date = now()->subDays( 2 )->toDateString();
        $page->variant->update( ['content' => $content] );

        $this->get( '/stops' )->assertOk()->assertDontSee( 'Ehrenfeld Street Market' );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\StreetServiceProvider',
        ] );
    }
}
