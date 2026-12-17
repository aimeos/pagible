<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Access;
use Aimeos\Cms\Links;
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


    public function testLinkGrantsRestrictedPage(): void
    {
        $page = $this->restrict( 'hidden', ['frontend.member'] );
        $url = $this->link( $page->id );

        $this->get( '/hidden' )->assertRedirect( '/login' );

        $response = $this->get( $url );
        $response->assertRedirect( 'http://localhost/hidden' );
        $response->assertHeader( 'Referrer-Policy', 'no-referrer' );
        $this->assertStringContainsString( 'no-store', (string) $response->headers->get( 'Cache-Control' ) );

        $response = $this->get( '/hidden' );
        $response->assertOk();
        $this->assertStringContainsString( 'no-store', (string) $response->headers->get( 'Cache-Control' ) );
        $this->assertStringContainsString( 'private', (string) $response->headers->get( 'Cache-Control' ) );
    }


    public function testLinkGrantsAuthenticatedOnlyPage(): void
    {
        $page = $this->restrict( 'hidden', [] );

        $this->get( $this->link( $page->id ) )->assertRedirect();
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

        // browsers send the session cookie after opening the link which bypasses the page cache
        $this->withCookie( (string) config( 'session.cookie' ), 'session' )
            ->get( '/hidden' )->assertSee( '>Blog</summary>', false );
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

        $this->get( $url )->assertForbidden();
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
        $this->get( $second )->assertGone();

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

        $this->get( $url )->assertNotFound();
        $this->assertNull( session( Links::SESSION ) );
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

        $this->assertEquals( now()->addDays( 7 )->getTimestamp(), (int) $params['expires'], '', 2 );
        $this->assertArrayNotHasKey( 'tenant', $params );
        $this->assertSame( (string) PageView::where( 'path', 'hidden' )->value( 'variant_id' ), $params['variant'] );
    }


    public function testSessionKeepsLimitedNumberOfGrants(): void
    {
        $page = $this->restrict( 'hidden', [] );

        for( $i = 1; $i <= 5; $i++ ) {
            $this->get( $this->link( $page->id, false, $i ) )->assertRedirect();
        }

        $grants = session( Links::SESSION )['test']['page'] ?? [];

        // the same page is granted once using the link with the latest expiry
        $this->assertCount( 1, $grants );
        $this->assertEquals( now()->addDays( 5 )->getTimestamp(), $grants[$page->id][0], '', 2 );
    }


    /**
     * Creates an access link for the page.
     */
    protected function link( string $id, bool $descendants = false, ?int $days = null ) : string
    {
        return Permission::system( fn() => Links::create( $id, null, $descendants, $days ) );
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
