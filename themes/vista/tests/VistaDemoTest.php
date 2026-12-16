<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Database\Seeders\VistaDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;


class VistaDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp() : void
    {
        parent::setUp();

        ( new VistaDemo( 'vista', 'vista' ) )->seed();
        Tenancy::valueUsing( fn() => 'vista' );
    }


    public function testDemo() : void
    {
        $root = PageView::where( 'tag', 'root' )->firstOrFail();

        $this->assertSame( 'vista', $root->theme );
        $this->assertSame( 5, PageView::where( 'parent_id', $root->id )->count() );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'data-theme="dark"', false );
        $response->assertSee( 'theme-vista', false );
        $response->assertSee( 'class="vista-cover"', false );
        $response->assertSee( 'class="cover-next"', false );
        $response->assertSee( 'Far &amp; <em>Light</em>', false );
        $response->assertSee( 'class="trips-list"', false );
        $response->assertSeeInOrder( ['Japan', 'Iceland', 'Italy by train', 'Southeast Asia', 'West Coast'] );
        $response->assertSee( 'Kyoto &amp; Mount Fuji · <time datetime="2026-04-06">April 2026</time>', false );
        $response->assertSee( '4 photos' );
        $response->assertDontSee( 'data-section="footer"', false );
        $response->assertDontSee( '<header', false );
        $response->assertSee( 'class="photos-list layout-squares"', false );
        $response->assertSee( 'class="photos-dialog"', false );
    }


    public function testTrip() : void
    {
        $response = $this->get( '/iceland' );

        $response->assertOk();
        $response->assertSee( 'Ring Road, Iceland' );
        $response->assertSee( 'class="photos-list layout-rows"', false );
        $response->assertSee( 'class="photos-list layout-large"', false );
        $response->assertSee( 'Minus eight degrees' );

        $this->get( '/italy' )->assertOk()->assertSee( 'class="photos-list layout-squares"', false );
    }


    public function testBreadcrumb() : void
    {
        $this->get( '/iceland' )->assertSeeInOrder( ['class="breadcrumb"', 'href="http://localhost">Home</a>', '<li>Iceland</li>'], false );
        $this->get( '/' )->assertDontSee( 'class="breadcrumb"', false );
    }


    public function testTripDate() : void
    {
        // trips are sorted by travel date and covers without headline show the page title
        $page = PageView::where( 'path', 'japan' )->firstOrFail();
        $content = $page->content;
        $content[0]->data->date = '2019-07-01';
        unset( $content[0]->data->title );
        $page->variant->update( ['content' => $content] );

        $this->get( '/' )->assertSeeInOrder( ['Iceland', 'West Coast', 'Japan'] );
        $this->get( '/japan' )->assertSee( '<h1 class="title">' . e( $page->title ?: $page->name ) . '</h1>', false );
    }


    public function testVideo() : void
    {
        // videos in the photos are counted separately and play in the lightbox
        $page = PageView::where( 'path', 'japan' )->firstOrFail();
        $item = collect( $page->content )->first( fn( $el ) => $el->type === 'vista::photos' );
        File::whereKey( $item->data->files[1]->id )->toBase()->update( ['mime' => 'video/mp4'] );

        $this->get( '/' )->assertSee( '3 photos · 1 video' );
        $this->get( '/japan' )->assertSee( 'data-video', false )->assertSee( 'Play video' )->assertSee( 'class="photos-badge"', false );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\VistaServiceProvider',
        ] );
    }
}
