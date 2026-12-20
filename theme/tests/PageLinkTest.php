<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Access;
use Aimeos\Cms\FileResponse;
use Aimeos\Cms\Links;
use Aimeos\Cms\SignedCookie;
use Aimeos\Cms\Facades\Pages;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Models\PageView;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;


class PageLinkTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected $seeder = TestSeeder::class;


    protected function setUp(): void
    {
        parent::setUp();

        Access::using( fn() => ['frontend.member'] );
    }


    /**
     * Keeps the CMS cookies of the responses for the next requests like browsers.
     */
    public function call( $method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null )
    {
        $response = parent::call( $method, $uri, $parameters, $cookies, $files, $server, $content );

        foreach( $response->headers->getCookies() as $cookie ) {
            if( in_array( $cookie->getName(), [Links::COOKIE, FileResponse::COOKIE], true ) ) {
                $this->withUnencryptedCookie( $cookie->getName(), (string) $cookie->getValue() );
            }
        }

        return $response;
    }


    public function testLinkVisitorSessionIsNotStored(): void
    {
        $this->opened();
        config( ['session.driver' => 'file'] );
        $files = fn() => glob( config( 'session.files' ) . '/*' ) ?: [];
        $before = $files();

        $this->get( '/hidden' )->assertOk()->assertCookieMissing( (string) config( 'session.cookie' ) );

        $this->assertSame( $before, $files() );
    }


    public function testLinkVisitorKeepsSessionWithState(): void
    {
        $page = $this->restrict( 'hidden', [] );
        $this->restrict( 'blog', [] );

        $this->get( $this->link( $page->id ) )->assertRedirect();

        // the intended URL is stored in the session for the redirect after the login
        $response = $this->get( '/blog' )->assertRedirect( '/login' );
        $response->assertCookie( (string) config( 'session.cookie' ) );
        $this->assertSame( 'http://localhost/blog', session( 'url.intended' ) );
    }


    public function testLinkGrantsRestrictedPage(): void
    {
        $page = $this->restrict( 'hidden', ['frontend.member'] );
        $url = $this->link( $page->id );

        $this->get( '/hidden' )->assertRedirect( '/login' );

        $response = $this->get( $url );
        $response->assertRedirect( 'http://localhost/hidden' );
        $response->assertHeader( 'Referrer-Policy', 'no-referrer' );
        $response->assertCookieMissing( (string) config( 'session.cookie' ) );
        $this->assertStringContainsString( 'no-store', (string) $response->headers->get( 'Cache-Control' ) );

        $response = $this->get( '/hidden' );
        $response->assertOk();
        $this->assertStringContainsString( 'no-cache', (string) $response->headers->get( 'Cache-Control' ) );
        $this->assertStringContainsString( 'private', (string) $response->headers->get( 'Cache-Control' ) );
    }


    public function testLinkGrantsAuthenticatedOnlyPage(): void
    {
        $this->opened();
        $this->get( '/hidden' )->assertOk();
    }


    public function testLinkDoesNotGrantOtherPages(): void
    {
        $page = $this->restrict( 'hidden', [] );
        $this->restrict( 'blog', [] );

        $this->get( $this->link( $page->id ) )->assertRedirect();
        $this->get( '/blog' )->assertRedirect( '/login' );
    }


    public function testLinkWithoutDescendantsDoesNotGrantSubPages(): void
    {
        $blog = $this->restrict( 'blog', [], true );

        $this->get( $this->link( $blog->id ) )->assertRedirect();
        $this->get( '/blog' )->assertOk();
        $this->get( '/welcome-to-laravelcms' )->assertRedirect( '/login' );
    }


    public function testLinkWithDescendantsGrantsSubPages(): void
    {
        $blog = $this->restrict( 'blog', [], true );

        $this->get( $this->link( $blog->id, true ) )->assertRedirect();
        $this->get( '/welcome-to-laravelcms' )->assertOk();
    }


    public function testLinkShowsGrantedPagesInNavigation(): void
    {
        $blog = $this->restrict( 'blog', [] );

        // the blog page has sub-pages and is shown as dropdown without link
        $this->get( '/hidden' )->assertDontSee( '>Blog</summary>', false );
        $this->get( $this->link( $blog->id ) )->assertRedirect();

        // the publicly cached page doesn't contain the granted pages
        $this->get( '/hidden' )->assertSee( '>Blog</summary>', false );
    }


    public function testLinkDoesNotStartSession(): void
    {
        $this->opened();

        $response = $this->get( '/hidden' )->assertOk();
        $response->assertCookieMissing( (string) config( 'session.cookie' ) );
        $response->assertCookieMissing( 'XSRF-TOKEN' );
        $response->assertCookie( FileResponse::COOKIE, null, false );
    }


    public function testLinkCachesRestrictedPage(): void
    {
        $this->freezeSecond();

        $page = $this->opened( 10 );
        $this->get( '/hidden' )->assertOk()->assertSee( 'Hidden page' );

        $this->title( $page, 'Changed page' );

        $response = $this->get( '/hidden' );
        $response->assertOk()->assertSee( 'Hidden page' );
        $response->assertHeaderMissing( 'Expires' );
        $this->assertStringContainsString( 'no-cache', (string) $response->headers->get( 'Cache-Control' ) );
        $this->assertStringContainsString( 'private', (string) $response->headers->get( 'Cache-Control' ) );

        $this->travel( 601 )->seconds();
        $this->get( '/hidden' )->assertOk()->assertSee( 'Changed page' );
    }


    public function testLinkPageIsRevalidatedByBrowser(): void
    {
        $this->opened( 1440 );

        // editors and logged in users request the same URL, so the browser must not reuse the page
        $response = $this->get( '/hidden' )->assertOk();
        $this->assertStringContainsString( 'no-cache', (string) $response->headers->get( 'Cache-Control' ) );
        $this->assertStringNotContainsString( 'max-age', (string) $response->headers->get( 'Cache-Control' ) );
    }


    public function testLinkCacheAnswersSameVersionWithNotModified(): void
    {
        $this->opened( 10 );
        $etag = (string) $this->get( '/hidden' )->assertOk()->headers->get( 'ETag' );
        $this->assertStringStartsWith( 'W/"', $etag );

        $response = $this->withHeader( 'If-None-Match', $etag )->get( '/hidden' );
        $response->assertStatus( 304 )->assertHeader( 'ETag', $etag );
        $this->assertSame( '', $response->getContent() );
        $this->assertStringContainsString( 'private', (string) $response->headers->get( 'Cache-Control' ) );
        $this->assertNotNull( $response->getCookie( \Aimeos\Cms\FileResponse::COOKIE, false ) );

        // a new rendering of the page has another version
        \Aimeos\Cms\PageCache::invalidate( '', ['hidden'], 'test' );

        $response = $this->withHeader( 'If-None-Match', $etag )->get( '/hidden' );
        $response->assertOk()->assertSee( 'Hidden page' );
        $this->assertNotSame( $etag, $response->headers->get( 'ETag' ) );
    }


    public function testLinkCacheIgnoresPagesWithQueryParameters(): void
    {
        $this->opened( 10 );
        $this->get( '/hidden?page=2' )->assertOk();

        // the page with query parameters isn't stored for the visitors with the same links
        $this->assertGreaterThan( 0, $this->pageQueries( fn() => $this->get( '/hidden' )->assertOk() ) );
    }


    public function testLinkCacheIsServedWithoutQueries(): void
    {
        $this->opened( 10 );
        $this->get( '/hidden' )->assertOk();

        $this->assertSame( [], $this->queries( fn() => $this->get( '/hidden' )->assertOk()
            ->assertCookie( FileResponse::COOKIE, null, false ) ) );
    }


    public function testLinkCacheIsServedWithSessionCookie(): void
    {
        $this->opened( 10 );
        $this->get( '/hidden' )->assertOk();

        // a session cookie, e.g. from a login form, bypasses the middleware, so only the route is looked up
        $this->assertSame( 1, $this->pageQueries( fn() => $this->withCookie( (string) config( 'session.cookie' ), 'session' )
            ->get( '/hidden' )->assertOk()->assertSee( 'Hidden page' ) ) );
    }


    public function testLinkCacheIsInvalidated(): void
    {
        $page = $this->opened( 10 );
        $this->get( '/hidden' )->assertOk()->assertSee( 'Hidden page' );

        $this->title( $page, 'Changed page' );
        \Aimeos\Cms\PageCache::invalidate( '', ['hidden'], 'test' );

        $this->get( '/hidden' )->assertOk()->assertSee( 'Changed page' );
    }


    public function testLinkCacheIsInvalidatedByAccessChanges(): void
    {
        $page = $this->opened( 10 );
        $this->get( '/hidden' )->assertOk()->assertSee( 'Hidden page' );

        // the access rules of other pages change the navigation
        $this->title( $page, 'Changed page' );
        $this->restrict( 'blog', [] );

        $this->get( '/hidden' )->assertOk()->assertSee( 'Changed page' );
    }


    public function testLinkCacheIsInvalidatedByMove(): void
    {
        $blog = $this->restrict( 'blog', [], true );
        $page = PageView::where( 'path', 'welcome-to-laravelcms' )->firstOrFail();
        $this->cache( $page, 10 );

        $this->get( $this->link( $blog->id, true ) )->assertRedirect();
        $this->get( '/welcome-to-laravelcms' )->assertOk();

        // the page isn't in the granted sub-tree any more
        Permission::system( fn() => Pages::move( $page->id, ref: $blog->id ) );

        $this->get( '/welcome-to-laravelcms' )->assertRedirect( '/login' );
    }


    public function testLinkCacheIsSeparatedByGrants(): void
    {
        $page = $this->restrict( 'hidden', [] );
        $blog = $this->restrict( 'blog', [] );
        $this->cache( $page, 10 );

        $this->get( $this->link( $page->id ) )->assertRedirect();
        $this->get( '/hidden' )->assertOk()->assertSee( 'Hidden page' );

        $this->title( $page, 'Changed page' );

        // visitors with other grants may see other pages in the navigation
        $this->get( $this->link( $blog->id ) )->assertRedirect();
        $this->get( '/hidden' )->assertOk()->assertSee( 'Changed page' );
    }


    public function testLinkCacheIsNotUsedWithoutPageCache(): void
    {
        $page = $this->opened( 0 );
        $this->get( '/hidden' )->assertOk();

        $this->title( $page, 'Changed page' );

        $this->get( '/hidden' )->assertOk()->assertSee( 'Changed page' );
    }


    public function testLinkCacheIsNotUsedForUsers(): void
    {
        $page = $this->opened( 10 );
        $this->get( '/hidden' )->assertOk();

        $this->title( $page, 'Changed page' );

        $this->actingAs( new \App\Models\User() )->get( '/hidden' )->assertOk()->assertSee( 'Changed page' );
    }


    public function testTamperedLinkIsRejected(): void
    {
        $page = $this->restrict( 'hidden', [] );
        $url = str_replace( 'sub=0', 'sub=1', $this->link( $page->id ) );

        $this->get( $url )->assertForbidden();
        $this->get( '/hidden' )->assertRedirect( '/login' );
    }


    public function testExpiredLinkIsRejected(): void
    {
        $page = $this->restrict( 'hidden', [] );
        $url = $this->link( $page->id, false, 1 );

        $this->travel( 2 )->days();

        // the signature is checked first, the expired link is rejected without looking up the page
        $this->assertSame( 0, $this->pageQueries( fn() => $this->get( $url )->assertForbidden() ) );

        $this->get( '/hidden' )->assertRedirect( '/login' );
    }


    public function testGrantExpiresWithLink(): void
    {
        $page = $this->restrict( 'hidden', [] );

        $this->get( $this->link( $page->id, false, 1 ) )->assertRedirect();
        $this->get( '/hidden' )->assertOk();

        $this->travel( 2 )->days();

        $this->get( '/hidden' )->assertRedirect( '/login' );
    }


    public function testRevokeInvalidatesLinksAndGrants(): void
    {
        $page = $this->restrict( 'hidden', [] );
        $first = $this->link( $page->id );
        $second = $this->link( $page->id );

        $this->get( $first )->assertRedirect();
        $this->get( '/hidden' )->assertOk();

        $this->travel( 1 )->seconds();
        Permission::system( fn() => Links::revoke() );

        $this->get( '/hidden' )->assertRedirect( '/login' );

        // revoked links are rejected without looking up the page
        $this->assertSame( 0, $this->pageQueries( fn() => $this->get( $second )->assertGone() ) );

        $this->travel( 1 )->seconds();
        $this->get( $this->link( $page->id ) )->assertRedirect();
        $this->get( '/hidden' )->assertOk();
    }


    public function testLinkOfOtherTenantIsRejected(): void
    {
        $page = $this->restrict( 'hidden', [] );
        $url = $this->link( $page->id );

        \Aimeos\Cms\Tenancy::valueUsing( fn() => 'other' );

        try {
            $this->get( $url )->assertNotFound();
        } finally {
            \Aimeos\Cms\Tenancy::valueUsing( fn() => 'test' );
        }
    }


    public function testDisabledPageLinkIsNotFound(): void
    {
        $page = PageView::where( 'path', 'disabled' )->firstOrFail();

        $this->get( $this->link( $page->id ) )->assertNotFound();
    }


    public function testTrashedVariantLinkIsNotFound(): void
    {
        $page = $this->restrict( 'hidden', [] );
        $url = $this->link( $page->id );

        \Illuminate\Support\Facades\DB::connection( 'testing' )->table( 'cms_page_variants' )
            ->where( 'id', $page->variant_id )->update( ['deleted_at' => now()] );

        $this->get( $url )->assertNotFound()->assertCookieMissing( Links::COOKIE );
    }


    public function testCreateRequiresPermission(): void
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();

        $this->expectException( \Aimeos\Cms\Exceptions\PermissionException::class );
        Links::create( $page->id );
    }


    public function testCreateValidatesDays(): void
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();

        $this->expectException( \Aimeos\Cms\Exception::class );
        Permission::system( fn() => Links::create( $page->id, days: 31 ) );
    }


    public function testCreateRejectsUnknownLanguage(): void
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();

        $this->expectException( \Illuminate\Database\Eloquent\ModelNotFoundException::class );
        Permission::system( fn() => Links::create( $page->id, 'xx' ) );
    }


    public function testCreateUsesDefaultLifetime(): void
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();
        $url = Permission::system( fn() => Links::create( $page->id ) );

        parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $params );

        $this->assertEqualsWithDelta( now()->addDays( 7 )->getTimestamp(), (int) $params['expires'], 2 );
        $this->assertArrayNotHasKey( 'tenant', $params );
        $this->assertSame( (string) PageView::where( 'path', 'hidden' )->value( 'variant_id' ), $params['variant'] );
    }


    public function testCookieKeepsLimitedNumberOfGrants(): void
    {
        $page = $this->restrict( 'hidden', [] );

        for( $i = 1; $i <= 5; $i++ ) {
            $this->get( $this->link( $page->id, false, $i ) )->assertRedirect();
        }

        request()->cookies->set( Links::COOKIE, $this->unencryptedCookies[Links::COOKIE] ?? '' );
        $grants = SignedCookie::get( Links::COOKIE )['test']['page'] ?? [];

        // the same page is granted once using the link with the latest expiry
        $this->assertCount( 1, $grants );
        $this->assertEqualsWithDelta( now()->addDays( 5 )->getTimestamp(), $grants[$page->id][0], 2 );
    }


    /**
     * Sets the minutes the page may be cached.
     */
    protected function cache( PageView $page, int $minutes ) : void
    {
        \Illuminate\Support\Facades\DB::connection( 'testing' )->table( 'cms_page_variants' )
            ->where( 'id', $page->variant_id )->update( ['cache' => $minutes] );
    }


    /**
     * Changes the title of the page without invalidating the cached pages.
     */
    protected function title( PageView $page, string $title ) : void
    {
        \Illuminate\Support\Facades\DB::connection( 'testing' )->table( 'cms_page_variants' )
            ->where( 'id', $page->variant_id )->update( ['title' => $title] );
    }


    /**
     * Creates an access link for the page.
     */
    protected function link( string $id, bool $descendants = false, ?int $days = null ) : string
    {
        return Permission::system( fn() => Links::create( $id, null, $descendants, $days ) );
    }


    /**
     * Restricts the "hidden" page and opens an access link to it.
     *
     * @param int|null $minutes Minutes the page is cached or NULL to keep the setting
     */
    protected function opened( ?int $minutes = null ) : PageView
    {
        $page = $this->restrict( 'hidden', [] );

        if( $minutes !== null ) {
            $this->cache( $page, $minutes );
        }

        $this->get( $this->link( $page->id ) )->assertRedirect();
        return $page;
    }


    /**
     * Returns the number of statements reading the pages executed by the callback.
     */
    protected function pageQueries( \Closure $fn ) : int
    {
        return count( array_filter( $this->queries( $fn ), fn( $query ) => str_contains( $query, 'cms_page' ) ) );
    }


    /**
     * Returns the SQL statements executed by the callback.
     *
     * @return list<string>
     */
    protected function queries( \Closure $fn ) : array
    {
        $db = \Illuminate\Support\Facades\DB::connection( 'testing' );
        $db->flushQueryLog();
        $db->enableQueryLog();

        try {
            $fn();
        } finally {
            $db->disableQueryLog();
        }

        return array_column( $db->getQueryLog(), 'query' );
    }


    /**
     * Restricts the page with the given path.
     *
     * @param list<string> $access
     */
    protected function restrict( string $path, array $access, bool $descendants = false ) : PageView
    {
        $page = PageView::where( 'path', $path )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$page->id], $access, null, $descendants ) );

        return $page;
    }
}
