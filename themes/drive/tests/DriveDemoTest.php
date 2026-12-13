<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Database\Seeders\DriveDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;


class DriveDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp() : void
    {
        parent::setUp();

        ( new DriveDemo( 'drive', 'drive' ) )->seed();
        Tenancy::valueUsing( fn() => 'drive' );
    }


    public function testDemo() : void
    {
        $this->assertSame( 'drive', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
        $this->assertCount( 5, PageView::all() );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-drive', false );
        $response->assertSee( '"@type":"AutoDealer"', false );
        $response->assertSee( '"potentialAction":{"@type":"ReserveAction","name":"Book a test drive","target":"http://localhost/visit#test-drive"}', false );
        $response->assertSee( '{"@type":"Brand","name":"Porsche"}', false );
        $response->assertSee( '<a class="booking" href="/visit#test-drive">Book a test drive</a>', false );
        $response->assertSeeInOrder( ['<li class="booking">', '<a href="/visit#test-drive">Book a test drive</a>'], false );
        $response->assertSee( 'class="action-bar"', false );
        $response->assertSee( 'class="background zoom"', false );
        $response->assertSee( 'class="vehicle-list layout-feature"', false );
        $response->assertSee( '<li>Mercedes-Benz</li>', false );
        $response->assertSee( 'Mercedes-AMG GT R' );
    }


    public function testVehicles() : void
    {
        $response = $this->get( '/inventory' );

        $response->assertOk();
        $response->assertSee( 'drive-vehicles', false );
        $response->assertSee( 'class="vehicle-list layout-grid"', false );
        $response->assertSee( 'class="vehicle-list layout-list"', false );
        $response->assertSee( '"@type":"Car"', false );
        $response->assertSee( '"mileageFromOdometer":{"@type":"QuantitativeValue","value":9800,"unitCode":"KMT"}', false );
        $response->assertSee( '"availability":"https://schema.org/SoldOut"', false );
        $response->assertSee( '"itemCondition":"https://schema.org/UsedCondition"', false );
        $response->assertSee( '<span class="status">Sold</span>', false );
        $response->assertSee( '<span class="status">Reserved</span>', false );
        $response->assertSee( '<s class="regular"><span class="label">Previous price</span> €94,500</s>', false );
        $response->assertSee( 'or €990 per month' );
        $response->assertSee( 'Plug-in hybrid' );
        $response->assertSee( '9,800 km' );
    }


    public function testVehiclesInvalid() : void
    {
        $page = PageView::where( 'path', 'inventory' )->firstOrFail();
        $content = $page->content;
        $content[1]->data->items[0]->price = 'none';
        $content[1]->data->items[1]->name = ' ';
        $content[1]->data->items[2]->regular = 10;
        $content[1]->data->items[2]->status = 'unknown';
        $content[1]->data->distance = 'mi';
        $page->variant->update( ['content' => $content] );

        $response = $this->get( '/inventory' );

        $response->assertOk();
        $response->assertDontSee( 'Mercedes-AMG GT R' );
        $response->assertDontSee( 'Porsche 911 GT3' );
        $response->assertSee( 'BMW M5 Competition' );
        $response->assertSee( 'class="vehicle-item status-available"', false );
        $response->assertDontSee( '€10<', false );
        $response->assertSee( '"unitCode":"SMI"', false );
    }


    public function testPages() : void
    {
        foreach( ['/inventory', '/financing', '/service', '/visit'] as $path ) {
            $this->get( $path )->assertOk();
        }

        $this->get( '/financing' )->assertSee( 'Mileage in km' );
        $this->get( '/visit' )->assertSee( 'Ingolstädter Straße 88' );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\DriveServiceProvider',
        ] );
    }
}
