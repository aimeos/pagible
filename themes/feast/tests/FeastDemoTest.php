<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Database\Seeders\FeastDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;


class FeastDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp() : void
    {
        parent::setUp();

        ( new FeastDemo( 'feast', 'feast' ) )->seed();
        Tenancy::valueUsing( fn() => 'feast' );
    }


    public function testDemo() : void
    {
        $this->assertSame( 'feast', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
        $this->assertCount( 4, PageView::all() );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-feast', false );
        $response->assertSee( '"@type":"FoodEstablishment"', false );
        $response->assertSee( '"hasMenu":"http://localhost/menus"', false );
        $response->assertSee( '"areaServed":["Munich","Starnberg","Freising","Rosenheim"]', false );
        $response->assertSee( 'href="tel:+49895557130"', false );
        $response->assertSee( 'class="menu-card"', false );
        $response->assertSee( 'The Wedding Menu' );
    }


    public function testMenu() : void
    {
        $response = $this->get( '/menus' );

        $response->assertOk();
        $response->assertSee( 'feast-menu', false );
        $response->assertSee( '{"@context":"https://schema.org","@type":"Menu"', false );
        $response->assertSee( '"@type":"MenuItem"', false );
        $response->assertSee( 'https://schema.org/VeganDiet', false );
        $response->assertSee( 'https://schema.org/GlutenFreeDiet', false );
        $response->assertSee( '<abbr class="diet" title="Vegan">VG</abbr>', false );
        $response->assertSee( 'class="legend"', false );
        $response->assertSee( 'class="choice"', false );
        $response->assertSee( 'Minimum 20 guests' );
        $response->assertSee( 'Celeriac baked in salt crust' );
    }


    public function testMenuWithoutDiets() : void
    {
        $page = PageView::where( 'path', 'menus' )->firstOrFail();
        $content = $page->content;
        $content[3]->data->courses = [(object) ['name' => 'Snacks', 'dishes' => [(object) ['name' => 'Pretzel']]]];
        $content = array_slice( $content, 0, 4 );
        $content[1]->data->courses = [];
        $content[2]->data->courses = [];
        $page->variant->update( ['content' => $content] );

        $response = $this->get( '/menus' );

        $response->assertOk();
        $response->assertSee( 'Pretzel' );
        $response->assertDontSee( 'class="legend"', false );
        $response->assertDontSee( 'class="choice"', false );
    }


    public function testPages() : void
    {
        foreach( ['/menus', '/events', '/about'] as $path ) {
            $this->get( $path )->assertOk();
        }

        $this->get( '/events' )->assertSee( 'Dietary requirements' );
        $this->get( '/about' )->assertSee( 'Wörthstraße 18' );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\FeastServiceProvider',
        ] );
    }
}
