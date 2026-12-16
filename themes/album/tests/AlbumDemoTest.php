<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Access;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Database\Seeders\AlbumDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;


class AlbumDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp() : void
    {
        parent::setUp();

        Access::using( fn() => [] );
        ( new AlbumDemo( 'album', 'album' ) )->seed();
        Tenancy::valueUsing( fn() => 'album' );
    }


    public function testDemo() : void
    {
        $notes = PageView::where( 'path', 'notes' )->firstOrFail();

        $this->assertSame( 1, PageView::where( 'type', 'blog' )->where( 'parent_id', $notes->id )->count() );
        $this->assertSame( 'album', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
    }


    public function testEditorNotes() : void
    {
        // enable the template page, its photo book has no photos
        $id = PageView::where( 'path', 'new-photo-book' )->firstOrFail()->id;
        DB::connection( config( 'cms.db', 'sqlite' ) )->table( 'cms_page_variants' )->where( 'page_id', $id )->update( ['status' => 1] );

        $this->get( '/' )->assertDontSee( 'class="shelf-notes"', false );
        $this->assertSame( 4, substr_count( $this->get( '/' )->getContent() ?: '', 'class="shelf-book' ) );

        $user = new \App\Models\User();
        $user->id = 42;
        $user->tenant_id = 'album';
        $user->cmsperms = ['editor'];

        $response = $this->actingAs( $user )->get( '/' );

        $response->assertOk();
        $response->assertSee( 'New photo book is not on the shelf because its photo book has no photos' );
        $this->assertSame( 4, substr_count( $response->getContent() ?: '', 'class="shelf-book' ) );

        $this->get( '/a-summer-in-brittany' )->assertSee( 'class="public-note"', false );
        $this->get( '/the-wedding' )->assertSee( 'class="private-ribbon"', false )->assertDontSee( 'class="public-note"', false );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-album', false );
        $response->assertSee( 'class="shelf-list layout-shelf"', false );
        $response->assertSee( 'class="shelf-book cloth-linen"', false );
        $response->assertSee( 'Invite only' );
        $response->assertSee( '8 pages' );
        $this->assertSame( 4, substr_count( $response->getContent() ?: '', 'class="shelf-book' ) );
        $response->assertSee( 'the-wedding">The Wedding</a>', false );
        $this->assertSame( 2, substr_count( $response->getContent() ?: '', '<span class="lock">' ) );
        $response->assertSee( 'class="book-viewer spreads"', false );
        $response->assertSee( 'class="gallery-list layout-album"', false );
        $this->assertSame( 9, substr_count( $response->getContent() ?: '', 'class="gallery-item' ) );
        $response->assertDontSee( 'new-photo-book', false );
        $response->assertSee( 'class="invite-card"', false );
        $response->assertSee( 'class="btn btn-login"', false );
        $response->assertSeeInOrder( ['class="invite-card"', '/access" class="btn"', 'Request access'], false );
        $response->assertSee( '<li class="request">', false );
        $this->assertSame( 1, substr_count( strstr( strstr( $response->getContent() ?: '', '<ul class="menu">' ) ?: '', '</header>', true ) ?: '', '/access"' ) );
        $response->assertSee( 'Our photo books, bound for the people in them' );
        $response->assertDontSee( 'class="private-ribbon"', false );
        $response->assertDontSee( 'noindex', false );
    }


    public function testOwnerName() : void
    {
        // remove the owner name from the stored config of the root page
        $db = DB::connection( config( 'cms.db', 'sqlite' ) );

        foreach( ['cms_pages', 'cms_page_variants'] as $table )
        {
            foreach( $db->table( $table )->where( 'config', 'like', '%album::owner%' )->get( ['id', 'config'] ) as $row )
            {
                $config = json_decode( $row->config );
                unset( $config->{'album::owner'}->data->name );
                $db->table( $table )->where( 'id', $row->id )->update( ['config' => json_encode( $config )] );
            }
        }

        $this->get( '/' )->assertSee( '<span class="name">Albers Family Photo Books</span>', false );
    }


    public function testPages() : void
    {
        foreach( ['/notes', '/letters-from-the-attic', '/access', '/imprint', '/privacy'] as $path ) {
            $this->get( $path )->assertOk();
        }

        $this->get( '/new-photo-book' )->assertNotFound();
        $this->get( '/access' )->assertSee( 'I lost my invitation' );
        $this->get( '/imprint' )->assertSee( 'fictional family' );

        $notes = $this->get( '/notes' )->assertSee( 'letters-from-the-attic', false );
        $menu = strstr( strstr( $notes->getContent() ?: '', '<ul class="menu">' ) ?: '', '</header>', true ) ?: '';

        $this->assertStringContainsString( '/notes"', $menu );
        $this->assertStringNotContainsString( 'letters-from-the-attic', $menu );
        $this->assertStringNotContainsString( 'is-menu', $menu );
    }


    public function testPrivateBook() : void
    {
        $this->get( '/the-wedding' )->assertRedirect( '/login' );
        $this->get( '/year-one' )->assertRedirect( '/login' );

        $user = new \App\Models\User();
        $user->id = 42;
        $user->tenant_id = 'album';
        $user->cmsperms = [];

        $response = $this->actingAs( $user )->get( '/the-wedding' );

        $response->assertOk();
        $response->assertSee( 'class="private-ribbon"', false );
        $response->assertSee( '<meta name="robots" content="noindex, nofollow">', false );
        $response->assertSee( 'Lake Hallstatt, Austria' );
    }


    public function testPublicBook() : void
    {
        $response = $this->get( '/a-summer-in-brittany' );

        $response->assertOk();
        $response->assertSee( 'class="chapter-opener with-photo"', false );
        $response->assertSee( 'class="book-page layout-text"', false );
        $response->assertSee( 'class="book-page layout-full"', false );
        $response->assertSee( 'Page 2 of 6' );
        $response->assertSee( '<p class="label">Book 1</p>', false );
        $response->assertSee( 'class="gallery-list layout-album"', false );
        $response->assertDontSee( 'class="private-ribbon"', false );
        $response->assertDontSee( 'class="public-note"', false );
    }


    public function testPhotosBook() : void
    {
        $response = $this->get( '/winter-in-the-north' );

        $response->assertOk();
        $response->assertSee( '<p class="label">Book 4</p>', false );
        $response->assertSee( '<h2 class="title">Winter in the North</h2>', false );
        $response->assertSee( 'class="chapter-opener with-photo"', false );
        $response->assertSee( 'Page 4 of 4' );
        $this->assertSame( 2, substr_count( $response->getContent() ?: '', 'class="book-page layout-full"' ) );
        $this->assertSame( 2, substr_count( $response->getContent() ?: '', 'class="book-page layout-framed"' ) );
        $response->assertSee( '<figcaption>Green and violet northern lights over a snowy landscape</figcaption>', false );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\AlbumServiceProvider',
        ] );
    }
}
