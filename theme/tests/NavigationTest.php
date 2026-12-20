<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Tests;

use Aimeos\Cms\Permission;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Access;
use Aimeos\Cms\Models\Nav;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Navigation;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;


class NavigationTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected $seeder = TestSeeder::class;


    protected function setUp(): void
    {
        parent::setUp();
        Access::using( fn() => [] );
    }


    public function testPageLookupPreservesEloquentFind(): void
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();

        $this->assertSame( $page->id, Nav::find( $page->id )?->id );
        $route = Nav::lookup( $page->path, $page->domain );
        $this->assertNotNull( $route );
        $this->assertFalse( $route->access_exists );

        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        $route = Nav::lookup( $page->path, $page->domain );

        $this->assertNotNull( $route );
        $this->assertSame( $page->id, $route->id );
        $this->assertTrue( $route->access_exists );
    }


    public function testGuestNavigationQueryExcludesRestrictedPages(): void
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();
        $blog = PageView::where( 'path', 'blog' )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$blog->id], [] ) );

        $nav = new Navigation( $page, null );

        $this->assertNotContains( $blog->id, $nav->items()->pluck( 'id' ) );
    }


    public function testHiddenParentHidesVisibleDescendants(): void
    {
        config( ['cms.navdepth' => 3] );

        $hidden = PageView::where( 'path', 'hidden' )->firstOrFail();
        $blog = PageView::where( 'path', 'blog' )->firstOrFail();
        $dev = PageView::where( 'path', 'dev' )->firstOrFail();
        $blog->page->appendToNode( Page::findOrFail( $hidden->id ) )->save();

        $ids = ( new Navigation( $hidden, null ) )->items()->pluck( 'id' );

        $this->assertNotContains( $hidden->id, $ids );
        $this->assertNotContains( $blog->id, $ids );
        $this->assertContains( $dev->id, $ids );
    }


    public function testAuthenticatedNavigationIncludesAuthenticationOnlyPages(): void
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();
        $blog = PageView::where( 'path', 'blog' )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$blog->id], [] ) );
        $user = new \App\Models\User();
        $user->id = 42;
        $user->tenant_id = 'test';

        $nav = new Navigation( $page, $user );

        $this->assertContains( $blog->id, $nav->items()->pluck( 'id' ) );
    }


    public function testRestrictedParentDoesNotPromotePublicChildren(): void
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();
        $blog = PageView::where( 'path', 'blog' )->firstOrFail();
        $article = PageView::where( 'path', 'welcome-to-laravelcms' )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$blog->id], [] ) );

        $ids = ( new Navigation( $page, null ) )->items()->pluck( 'id' );

        $this->assertNotContains( $blog->id, $ids );
        $this->assertNotContains( $article->id, $ids );
    }


    public function testDisabledFirstChildDoesNotHideVisibleDescendants(): void
    {
        $blog = PageView::where( 'path', 'blog' )->firstOrFail();
        $disabled = PageView::where( 'path', 'disabled' )->firstOrFail();
        $child = PageView::where( 'path', 'disabled-child' )->firstOrFail();
        $article = PageView::where( 'path', 'welcome-to-laravelcms' )->firstOrFail();
        $disabled->page->beforeNode( Page::findOrFail( $article->id ) )->save();

        $items = ( new Navigation( $article, null ) )->items( 1 );

        $this->assertSame( [$child->id, $article->id], $items->pluck( 'id' )->all() );
    }


    public function testMemoizesLazyCollections(): void
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();
        $nav = new Navigation( $page, null );

        $this->assertSame( $nav->ancestors(), $nav->ancestors() );
        $this->assertSame( $nav->items(), $nav->items() );
        $this->assertNotSame( $nav->items(), $nav->items( 1 ) );
    }


    public function testNavigationCollectionsUseTwoQueries(): void
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();
        $nav = new Navigation( $page, null );
        // settings are cached and not loaded by each request
        \Aimeos\Cms\Settings::get( 'cms.navdepth' );
        DB::flushQueryLog();
        DB::enableQueryLog();

        $ancestors = $nav->ancestors();
        $nav->items();

        $this->assertCount( 2, DB::getQueryLog() );
        $this->assertNotEmpty( $ancestors );
        $this->assertFalse( $page->relationLoaded( 'ancestors' ) );
    }


    public function testRootPageAncestorsUseNoQuery(): void
    {
        $page = PageView::whereNull( 'parent_id' )->firstOrFail();
        DB::flushQueryLog();
        DB::enableQueryLog();

        // also without ancestors loaded with the page like for editors
        $this->assertCount( 0, ( new Navigation( $page, null ) )->ancestors() );
        $this->assertCount( 0, DB::getQueryLog() );
    }


    public function testLoadedAncestorsMatchQueriedAncestors(): void
    {
        $article = PageView::where( 'path', 'welcome-to-laravelcms' )->firstOrFail();
        $blog = PageView::where( 'path', 'blog' )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$blog->id], [] ) );

        $user = new \App\Models\User();
        $user->id = 42;
        $user->tenant_id = 'test';

        foreach( [null, $user] as $current )
        {
            $expected = ( new Navigation( PageView::findOrFail( $article->id ), $current ) )->ancestors()->pluck( 'id' )->all();

            $page = PageView::findOrFail( $article->id );
            $page->setRelation( 'ancestors', $page->ancestors()->withAccess( $current )->get() );
            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->assertSame( $expected, ( new Navigation( $page, $current ) )->ancestors()->pluck( 'id' )->all() );
            $this->assertCount( 0, DB::getQueryLog() );
            $current ? $this->assertContains( $blog->id, $expected ) : $this->assertNotContains( $blog->id, $expected );
        }
    }
}
