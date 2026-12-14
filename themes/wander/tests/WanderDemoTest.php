<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Database\Seeders\WanderDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;


class WanderDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp() : void
    {
        parent::setUp();

        ( new WanderDemo( 'wander', 'wander' ) )->seed();
        Tenancy::valueUsing( fn() => 'wander' );
    }


    public function testDemo() : void
    {
        $journal = PageView::where( 'path', 'journal' )->firstOrFail();
        $items = PageView::where( 'type', 'blog' )->get();

        $this->assertCount( 4, $items );
        $this->assertTrue( $items->every( fn( $item ) => $item->parent_id === $journal->id ) );
        $this->assertSame( 'wander', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-wander', false );
        $response->assertSee( 'wander-cover', false );
        $response->assertSee( 'https://assets.mixkit.co/videos/5363/5363-720.mp4', false );
        $response->assertSee( 'class="video-toggle"', false );
        $response->assertSee( 'class="gallery-list layout-mosaic"', false );
        $response->assertSee( 'class="gallery-dialog"', false );
        $response->assertSee( '"@type":"Person"', false );
        $response->assertSee( '"name":"Lena & Jonas"', false );
        $response->assertSee( '<li class="newsletter">', false );
        $response->assertSee( 'class="profiles"', false );
        $response->assertSee( 'Slow travel, <em>far and wide</em>', false );
    }


    public function testJournal() : void
    {
        $response = $this->get( '/journal' );

        $response->assertOk();
        $response->assertSee( 'class="list-item"', false );
        $response->assertSee( 'Japan in Two Weeks' );
        $response->assertSee( '<a href="http://localhost/journal" class="active" aria-current="page">', false );
    }


    public function testPages() : void
    {
        foreach( ['/destinations', '/about', '/newsletter', '/imprint', '/privacy'] as $path ) {
            $this->get( $path )->assertOk();
        }

        $this->get( '/about' )->assertSee( 'How we got here' );
        $this->get( '/newsletter' )->assertSee( 'Which places would you like to read about?' );
    }


    public function testPost() : void
    {
        $response = $this->get( '/southeast-asia-islands' );

        $response->assertOk();
        $response->assertSee( 'wander-trip', false );
        $response->assertSee( '"@type":"TouristTrip"', false );
        $response->assertSee( 'About 55 € per person and day' );
        $response->assertSee( 'class="gallery-item is-video"', false );
        $response->assertSee( 'data-type="video"', false );
        $response->assertSee( 'https://assets.mixkit.co/videos/5371/5371-720.mp4', false );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\WanderServiceProvider',
        ] );
    }
}
