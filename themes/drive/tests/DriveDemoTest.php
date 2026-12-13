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
        $this->assertCount( 23, PageView::all() );
        $this->assertCount( 18, PageView::where( 'type', 'vehicle' )->where( 'status', 2 )->get() );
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
        $response->assertDontSee( 'class="vehicle-filters"', false );
    }


    public function testVehicle() : void
    {
        $response = $this->get( '/cars/bmw-m5-competition' );

        $response->assertOk();
        $response->assertSee( 'type-vehicle', false );
        $response->assertSee( '<p class="make">BMW</p>', false );
        $response->assertSee( 'M5 Competition</h1>', false );
        $response->assertSee( '<s class="regular"><span class="label">Previous price</span> €94,500</s>', false );
        $response->assertSee( 'or €990 per month' );
        $response->assertSee( '36,400 km' );
        $response->assertSee( 'Bowers &amp; Wilkins Diamond surround sound', false );
        $response->assertSeeInOrder( ['Technical data', '4.4 V8 biturbo', 'Consumption', '10.8 l/100 km'] );
        $response->assertSee( 'href="tel:+49895557240"', false );
        $response->assertSee( 'Ask about this vehicle' );
        $response->assertSee( '>Enquire<', false );
        $response->assertSee( '"@type":"Car"', false );
        $response->assertSee( '"brand":{"@type":"Brand","name":"BMW"}', false );
        $response->assertSee( '"mileageFromOdometer":{"@type":"QuantitativeValue","value":36400,"unitCode":"KMT"}', false );
        $response->assertSee( '"availability":"https://schema.org/InStock"', false );

        $this->get( '/cars/ford-mustang-gt' )
            ->assertSee( 'Ask about similar vehicles' )
            ->assertSee( '"availability":"https://schema.org/SoldOut"', false );
    }


    public function testVehicles() : void
    {
        $response = $this->get( '/cars' );

        $response->assertOk();
        $response->assertSee( 'class="vehicle-filters"', false );
        $response->assertSee( '<option value="Porsche" >Porsche</option>', false );
        $response->assertSee( '<option value="suv" >SUV</option>', false );
        $response->assertSee( 'Vehicles found: <strong>18</strong>', false );
        $response->assertSee( 'class="vehicle-list layout-grid"', false );
        $response->assertSee( 'href="http://localhost/cars/porsche-911-gt3"', false );
        $response->assertSee( '"@type":"ItemList"', false );
        $response->assertSee( '<span class="status">Sold</span>', false );
        $response->assertSee( '<span class="status">Reserved</span>', false );
        $response->assertSee( '<s class="regular"><span class="label">Previous price</span> €94,500</s>', false );
        $response->assertSee( 'or €990 per month' );
        $response->assertSee( '9,800 km' );
        $response->assertSee( 'p=2', false );
        $response->assertDontSee( 'Tesla Model 3' );

        $this->get( '/cars?p=2' )->assertSee( 'Tesla Model 3' )->assertDontSee( 'Porsche 911 GT3' );
    }


    public function testVehiclesFilter() : void
    {
        $response = $this->get( '/cars?fuel=electric&sort=price' );

        $response->assertOk();
        $response->assertSee( 'Vehicles found: <strong>3</strong>', false );
        $response->assertSee( 'Clear filters' );
        $response->assertSeeInOrder( ['Tesla Model 3', 'Tesla Model Y', 'Tesla Model S'] );
        $response->assertDontSee( 'Porsche 911 GT3' );

        $response = $this->get( '/cars?body=suv&price=40000' );

        $response->assertSee( 'Vehicles found: <strong>2</strong>', false );
        $response->assertSee( 'Audi Q5' );
        $response->assertSee( 'Tesla Model Y' );

        $this->get( '/cars?make=Unknown&sort=bogus' )
            ->assertOk()
            ->assertSee( 'Vehicles found: <strong>18</strong>', false )
            ->assertDontSee( 'Clear filters' );

        $this->get( '/cars?make=Ford&fuel=diesel' )->assertSee( 'No vehicles match your search' );
    }


    public function testVehiclesInvalid() : void
    {
        foreach( ['porsche-911-gt3' => ['price', 'none'], 'mercedes-amg-gt-r' => ['make', ' '], 'bmw-m5-competition' => ['status', 'unknown']] as $path => [$key, $value] )
        {
            $page = PageView::where( 'path', 'cars/' . $path )->firstOrFail();
            $content = $page->content;
            $content[0]->data->{$key} = $value;
            $content[0]->data->regular = 10;
            $content[0]->data->distance = 'mi';
            $page->variant->update( ['content' => $content] );
        }

        $response = $this->get( '/cars' );

        $response->assertOk();
        $response->assertSee( 'Vehicles found: <strong>16</strong>', false );
        $response->assertDontSee( 'Mercedes-AMG GT R' );
        $response->assertDontSee( 'Porsche 911 GT3' );
        $response->assertSee( 'BMW M5 Competition' );
        $response->assertSee( 'class="vehicle-item status-available"', false );
        $response->assertDontSee( '€10<', false );
        $response->assertSee( '36,400 mi' );

        $this->get( '/cars/porsche-911-gt3' )->assertOk()->assertDontSee( '"offers"', false );
    }


    public function testPages() : void
    {
        foreach( ['/cars', '/financing', '/service', '/visit'] as $path ) {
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
