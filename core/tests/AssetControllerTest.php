<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Tests;

use Aimeos\Cms\Permission;
use Aimeos\Cms\Access;
use Aimeos\Cms\FileResponse;
use Aimeos\Cms\Links;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Facades\Variants;
use Aimeos\Cms\SignedCookie;
use Aimeos\Cms\Tenancy;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;


class AssetControllerTest extends CoreTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected $seeder = TestSeeder::class;


    protected function setUp(): void
    {
        parent::setUp();

        config( ['cms.disks.private.name' => 'asset-private'] );
        Storage::fake( 'asset-private' );
        Access::using( fn() => [] );
    }


    protected function defineRoutes( $router ) : void
    {
        $router->get( '/login', fn() => '' )->name( 'login' );
    }


    public function testAssetRateLimiter()
    {
        $this->assertNotNull( RateLimiter::limiter( 'cms-asset' ) );
        $this->assertNotNull( RateLimiter::limiter( 'cms-asset-signed' ) );
    }


    public function testPublicPageDeliversPrivateFileToUsers()
    {
        [$page, $file] = $this->asset();
        $this->expectsDatabaseQueryCount( 3 );

        $response = $this->actingAs( $this->viewer() )
            ->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false ) )
            ->assertOk();

        $this->assertStringContainsString( 'private', (string) $response->headers->get( 'Cache-Control' ) );
        $this->assertStringContainsString( 'no-store', (string) $response->headers->get( 'Cache-Control' ) );
        $this->assertSame( 'private document', $response->baseResponse->getFile()->getContent() );
    }


    public function testPublicPageDeliversPrivateFileFromSharedElementToUsers()
    {
        [$page, $file] = $this->asset( false );
        $this->expectsDatabaseQueryCount( 3 );

        $response = $this->actingAs( $this->viewer() )
            ->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false ) )
            ->assertOk();

        $this->assertSame( 'private document', $response->baseResponse->getFile()->getContent() );
    }


    public function testPublicPageHidesPrivateFileFromGuests()
    {
        [$page, $file] = $this->asset();

        $this->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false ) )->assertNotFound();
    }


    public function testPublicPageHidesPrivateFileFromUsersOfOtherTenants()
    {
        [$page, $file] = $this->asset();
        $user = $this->viewer();
        $user->tenant_id = 'other';

        $this->actingAs( $user )->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false ) )->assertNotFound();
    }


    public function testPublicPageHidesPrivateFileFromAccessLinks()
    {
        [$page, $file] = $this->asset();
        $url = route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false );
        $link = Links::grant( $page->id, false, now()->getTimestamp() + 300, now()->getTimestampMs() );

        $this->withUnencryptedCookie( Links::COOKIE, (string) $link->getValue() )->get( $url )->assertNotFound();
    }


    public function testSignedPrivateFileOfPublicPageRequiresCookie()
    {
        [$page, $file] = $this->asset();
        $url = $this->signed( $page->id, $file->id );

        $this->get( $url )->assertNotFound();

        $this->granted( $page->id );
        \Aimeos\Cms\Settings::internal( 'cms.links.revoked' ); // the revocation time is read from the cached settings
        $this->expectsDatabaseQueryCount( 1 );

        $this->get( $url )->assertOk();
    }


    public function testPrivateFileRequiresAccessToItsPage()
    {
        [$page, $file] = $this->asset();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        $url = route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false );

        $this->get( $url )->assertRedirect( '/login' );

        $user = new \App\Models\User( [
            'tenant_id' => 'test',
            'cmsperms' => [],
        ] );

        $response = $this->actingAs( $user )->get( $url )->assertOk();
        $this->assertSame( 'private document', $response->baseResponse->getFile()->getContent() );
    }


    public function testSignedPrivateFileSkipsRepeatedPageAuthorization()
    {
        [$page, $file] = $this->asset();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        $url = $this->signed( $page->id, $file->id );
        $this->granted( $page->id );
        \Aimeos\Cms\Settings::internal( 'cms.links.revoked' ); // the revocation time is read from the cached settings
        $this->expectsDatabaseQueryCount( 1 );

        $response = $this->get( $url )->assertOk();

        $this->assertSame( 'private document', $response->baseResponse->getFile()->getContent() );
        $response->assertCookieMissing( (string) config( 'session.cookie' ) );
    }


    public function testSignedPrivateFileIsRateLimited()
    {
        [$page, $file] = $this->asset();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        RateLimiter::for( 'cms-asset-signed', fn() => \Illuminate\Cache\RateLimiting\Limit::perMinute( 1 ) );
        $url = $this->signed( $page->id, $file->id );
        $this->granted( $page->id );

        $this->get( $url )->assertOk();
        $this->get( $url )->assertStatus( 429 );
    }


    public function testSignedPrivateFileRequiresCookie()
    {
        [$page, $file] = $this->asset();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );

        $this->get( $this->signed( $page->id, $file->id ) )->assertRedirect( '/login' );
    }


    public function testPrivateFileCookieRequiresSignedUrl()
    {
        [$page, $file] = $this->asset();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        $this->granted( $page->id );

        $this->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false ) )
            ->assertRedirect( '/login' );
    }


    public function testPrivateFileCookieExpires()
    {
        [$page, $file] = $this->asset();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        config( ['cms.disks.private.cookie' => 60] );
        $url = $this->signed( $page->id, $file->id );
        $this->granted( $page->id );

        $this->travel( 61 )->seconds();

        $this->get( $url )->assertRedirect( '/login' );
    }


    public function testPrivateFileCookieEndsWithAccessLinks()
    {
        $this->freezeSecond();
        $expires = now()->getTimestamp() + 300;
        request()->cookies->set( Links::COOKIE, (string) Links::grant( 'page', false, $expires, now()->getTimestampMs() )->getValue() );
        request()->cookies->set( FileResponse::COOKIE, (string) FileResponse::cookie( 'page', 'rev' )->getValue() );

        $this->assertSame( $expires, FileResponse::granted( 'page', 'rev' ) );
    }


    public function testRevokedAccessLinksRevokePrivateFileCookie()
    {
        [$page, $file] = $this->asset();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        $url = $this->signed( $page->id, $file->id );
        $this->granted( $page->id );

        $this->travel( 1 )->seconds();
        Permission::system( fn() => Links::revoke() );

        $this->get( $url )->assertRedirect( '/login' );
    }


    public function testSignedPrivateRemoteUrlDoesNotOutliveCookie()
    {
        $this->freezeSecond();
        [$page, $file] = $this->asset();
        config( [
            'cms.disks.private.name' => 'asset-signed',
            'cms.disks.private.ttl' => 300,
            'cms.disks.private.cookie' => 30,
        ] );
        $expiration = now()->addSeconds( 30 );
        $target = 'https://storage.example/private.txt?signature=test';
        $storage = \Mockery::mock( \Illuminate\Filesystem\FilesystemAdapter::class );

        $storage->shouldReceive( 'getAdapter' )->once()
            ->andReturn( \Mockery::mock( \League\Flysystem\FilesystemAdapter::class ) );
        $storage->shouldReceive( 'providesTemporaryUrls' )->once()->andReturnTrue();
        $storage->shouldReceive( 'temporaryUrl' )->once()->with(
            $file->path,
            \Mockery::on( fn( \DateTimeInterface $value ) =>
                $value->getTimestamp() === $expiration->getTimestamp()
            ),
            \Mockery::type( 'array' ),
        )->andReturn( $target );
        Storage::shouldReceive( 'disk' )->with( 'asset-signed' )->andReturn( $storage );

        $url = $this->signed( $page->id, $file->id );
        $this->granted( $page->id );

        $this->get( $url )->assertRedirect( $target );
    }


    public function testExpiredPrivateFileTokenDoesNotBypassPageAuthorization()
    {
        [$page, $file] = $this->asset();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        $url = URL::temporarySignedRoute(
            'cms.asset',
            now()->subMinute(),
            ['page' => $page->id, 'file' => $file->id, 'r' => 'rev'],
        );
        $this->granted( $page->id );

        $this->get( $url )->assertRedirect( '/login' );
    }


    public function testSignedPrivateFileTokenIsBoundToTenant()
    {
        [$page, $file] = $this->asset();
        $url = $this->signed( $page->id, $file->id );
        $this->granted( $page->id );

        Tenancy::run( 'other', fn() => $this->get( $url )->assertNotFound() );
    }


    public function testSignedPrivateFileRequiresSameRevision()
    {
        [$page, $file] = $this->asset();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        $url = $this->signed( $page->id, $file->id, ['r' => 'old'] );

        // the page has been viewed again after a file has been removed
        $this->granted( $page->id, 'new' );

        $this->get( $url )->assertRedirect( '/login' );
    }


    public function testRevisionChangesWithPrivateFiles()
    {
        $file = fn( string $id, string $disk = 'private' ) => ( new File() )->forceFill( ['id' => $id, 'disk' => $disk] );
        $page = fn( array $files, array $elementFiles ) => ( new PageView() )
            ->forceFill( ['id' => 'page-id', 'access_exists' => true] )
            ->setRelation( 'files', collect( $files ) )
            ->setRelation( 'elements', collect( [( new Element() )->setRelation( 'files', collect( $elementFiles ) )] ) );
        $revision = function( array $files, array $elementFiles = [] ) use ( $page ) {
            $grant = FileResponse::bind( $page( $files, $elementFiles ), null );
            return $grant[1] ?? null;
        };

        $expected = $revision( [$file( 'a' ), $file( 'p', 'public' )], [$file( 'b' )] );

        $this->assertSame( $expected, $revision( [$file( 'b' ), $file( 'a' )] ) );
        $this->assertNotSame( $expected, $revision( [$file( 'a' )] ) );
        $this->assertNotSame( $expected, $revision( [$file( 'a' ), $file( 'b' ), $file( 'c' )] ) );
    }


    public function testVersionedSignedFileIsCachedByBrowsers()
    {
        $this->freezeSecond();
        [$page, $file] = $this->asset();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        config( ['cms.disks.private.cookie' => 600] );
        $url = $this->signed( $page->id, $file->id, ['v' => 'abc'] );
        $this->granted( $page->id );

        $this->get( $url )->assertOk()->assertHeader( 'Cache-Control', 'max-age=600, private' );
    }


    public function testFileCookieDropsPagesOfOtherTenantsFirst()
    {
        $add = fn( string $page ) => request()->cookies->set( FileResponse::COOKIE, (string) FileResponse::cookie( $page, 'rev' )->getValue() );

        for( $i = 1; $i <= 15; $i++ ) {
            Tenancy::run( 'other', fn() => $add( 'other-' . $i ) );
        }

        for( $i = 1; $i <= 10; $i++ ) {
            $add( 'page-' . $i );
        }

        $pages = SignedCookie::get( FileResponse::COOKIE );

        $this->assertCount( 10, $pages['test'] );
        $this->assertCount( 10, $pages['other'] );
        $this->assertArrayHasKey( 'other-15', $pages['other'] );
        $this->assertArrayNotHasKey( 'other-5', $pages['other'] );
    }


    public function testFileCookieReplacesOldRevisionOfPage()
    {
        $add = fn( string $revision ) => request()->cookies->set( FileResponse::COOKIE, (string) FileResponse::cookie( 'page', $revision )->getValue() );

        // the page is viewed again after a file has been removed
        $add( 'old' );
        $add( 'new' );

        $this->assertNull( FileResponse::granted( 'page', 'old' ) );
        $this->assertNotNull( FileResponse::granted( 'page', 'new' ) );
        $this->assertCount( 1, SignedCookie::get( FileResponse::COOKIE )['test'] );
    }


    public function testVersionedFileIsCachedByBrowsers()
    {
        [$page, $file] = $this->asset();
        config( ['cms.disks.private.cookie' => 600] );
        $this->actingAs( $this->viewer() );

        $this->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id, 'v' => 'abc'], false ) )
            ->assertOk()->assertHeader( 'Cache-Control', 'max-age=600, private' );

        $this->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false ) )
            ->assertOk()->assertHeader( 'Cache-Control', 'no-store, private' );
    }


    public function testVersionedFileIsNotCachedLongerThanAccessLinks()
    {
        $this->freezeSecond();
        [$page, $file] = $this->asset();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        $link = Links::grant( $page->id, false, now()->getTimestamp() + 300, now()->getTimestampMs() );
        $this->withUnencryptedCookie( Links::COOKIE, (string) $link->getValue() );

        $this->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id, 'v' => 'abc'], false ) )
            ->assertOk()->assertHeader( 'Cache-Control', 'max-age=300, private' );
    }


    public function testSendfileUsesInternalLocation()
    {
        [$page, $file] = $this->asset();
        config( ['cms.disks.private.sendfile' => '/cms-private/'] );

        $response = $this->actingAs( $this->viewer() )->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false ) )->assertOk();

        $response->assertHeader( 'X-Accel-Redirect', '/cms-private/' . $file->path );
        $response->assertHeader( 'Content-Type', 'application/octet-stream' );
        $response->assertHeader( 'Content-Disposition', 'attachment; filename=private.txt' );
        $this->assertSame( '', $response->getContent() );
    }


    public function testSendfileUsesAbsolutePath()
    {
        [$page, $file] = $this->asset();
        config( ['cms.disks.private.sendfile' => 'X-Sendfile'] );

        $this->actingAs( $this->viewer() )->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false ) )
            ->assertOk()->assertHeader( 'X-Sendfile', Storage::disk( 'asset-private' )->path( $file->path ) );
    }


    public function testSendfileRequiresExistingFile()
    {
        [$page, $file] = $this->asset();
        config( ['cms.disks.private.sendfile' => 'X-Sendfile'] );
        Storage::disk( 'asset-private' )->delete( $file->path );

        $this->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false ) )->assertNotFound();
    }


    public function testPrivateFileMustBelongToAuthorizationPage()
    {
        [$page, $file] = $this->asset();
        $other = PageView::whereKeyNot( $page->id )->firstOrFail();

        $this->get( route( 'cms.asset', ['page' => $other->id, 'file' => $file->id], false ) )
            ->assertNotFound();
    }


    public function testPrivatePreviewUsesItsStoredMimeType()
    {
        [$page, $file] = $this->asset();
        $path = dirname( $file->path ) . '/private.svg';
        Storage::disk( 'asset-private' )->put( $path, '<svg xmlns="http://www.w3.org/2000/svg"/>' );
        $file->previews = [500 => $path];
        $file->save();

        $this->actingAs( $this->viewer() )->get( route( 'cms.asset', [
            'page' => $page->id,
            'file' => $file->id,
            'variant' => 500,
        ], false ) )
            ->assertOk()
            ->assertHeader( 'Content-Disposition', 'inline; filename=private.svg' )
            ->assertHeader( 'Content-Security-Policy', "sandbox; default-src 'none'" )
            ->assertHeader( 'Content-Type', 'image/svg+xml' );
    }


    public function testPrivateUnsafeContentIsDownloaded()
    {
        [$page, $file] = $this->asset();
        $file->forceFill( ['mime' => 'text/html', 'name' => 'unsafe.html'] )->saveQuietly();

        $this->actingAs( $this->viewer() )->get( route( 'cms.asset', [
            'page' => $page->id,
            'file' => $file->id,
        ], false ) )
            ->assertOk()
            ->assertHeader( 'Content-Disposition', 'attachment; filename=unsafe.html' )
            ->assertHeader( 'Content-Security-Policy', "sandbox; default-src 'none'" )
            ->assertHeader( 'Content-Type', 'application/octet-stream' )
            ->assertHeader( 'X-Content-Type-Options', 'nosniff' );
    }


    public function testPrivateFileRejectsPathOwnedByAnotherUuid()
    {
        [$page, $file] = $this->asset();
        $other = new File();
        $other->setUniqueIds();
        $path = $other->dir() . '/private.txt';
        Storage::disk( 'asset-private' )->put( $path, 'other private document' );
        $file->forceFill( ['path' => $path] )->saveQuietly();

        $this->get( route( 'cms.asset', [
            'page' => $page->id,
            'file' => $file->id,
        ], false ) )->assertNotFound();
    }


    public function testPrivateRemoteDiskUsesFilesystemResponse()
    {
        config( ['cms.disks.private.name' => 'asset-remote'] );
        [, $file] = $this->asset();
        $path = $file->path;
        $headers = [
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename=private.txt',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ];
        $response = response()->stream( fn() => null, 200, $headers );
        $storage = \Mockery::mock( \Illuminate\Filesystem\FilesystemAdapter::class );

        $storage->shouldReceive( 'getAdapter' )
            ->andReturn( \Mockery::mock( \League\Flysystem\FilesystemAdapter::class ) );
        $storage->shouldReceive( 'exists' )->with( $path )->andReturnTrue();
        $storage->shouldReceive( 'providesTemporaryUrls' )->andReturnFalse();
        $storage->shouldReceive( 'response' )->with( $path, null, $headers )->andReturn( $response );
        Storage::shouldReceive( 'disk' )->with( 'asset-remote' )->andReturn( $storage );

        $this->assertSame( $response, FileResponse::make( $file->id ) );
        $this->assertStringContainsString( 'private', (string) $response->headers->get( 'Cache-Control' ) );
    }


    public function testPrivateRemoteDiskUsesTemporaryUrlWithoutExistenceCheck()
    {
        config( [
            'cms.disks.private.name' => 'asset-signed',
            'cms.disks.private.ttl' => 120,
        ] );
        [, $file] = $this->asset();
        $path = $file->path;
        $url = 'https://storage.example/private.txt?signature=test';
        $options = [
            'ResponseCacheControl' => 'private, no-store',
            'ResponseContentDisposition' => 'attachment; filename=private.txt',
            'ResponseContentType' => 'application/octet-stream',
        ];
        $storage = \Mockery::mock( \Illuminate\Filesystem\FilesystemAdapter::class );

        $storage->shouldReceive( 'getAdapter' )->once()
            ->andReturn( \Mockery::mock( \League\Flysystem\FilesystemAdapter::class ) );
        $storage->shouldReceive( 'providesTemporaryUrls' )->once()->andReturnTrue();
        $storage->shouldReceive( 'temporaryUrl' )->once()
            ->with( $path, \Mockery::type( \DateTimeInterface::class ), $options )->andReturn( $url );
        $storage->shouldNotReceive( 'exists' );
        $storage->shouldNotReceive( 'response' );
        Storage::shouldReceive( 'disk' )->with( 'asset-signed' )->andReturn( $storage );

        $response = FileResponse::make( $file->id );

        $this->assertSame( $url, $response->headers->get( 'Location' ) );
        $this->assertSame( 'attachment; filename=private.txt', $response->headers->get( 'Content-Disposition' ) );
        $this->assertStringContainsString( 'private', (string) $response->headers->get( 'Cache-Control' ) );
    }


    public function testPrivateDraftElementFileCanBePreviewedByEditor()
    {
        $page = PageView::where( 'path', 'blog' )->firstOrFail();
        $element = Element::firstOrFail();
        $file = new File();
        $file->setUniqueIds();
        $path = $file->dir() . '/private-draft.txt';
        Storage::disk( 'asset-private' )->put( $path, 'private draft document' );

        $file = File::forceCreate( [
            'id' => $file->id,
            'disk' => 'private',
            'lang' => 'en',
            'mime' => 'text/plain',
            'name' => 'private-draft.txt',
            'path' => $path,
            'editor' => 'test',
        ] );

        $page->latest->elements()->syncWithoutDetaching( [$element->id] );
        $element->latest->files()->syncWithoutDetaching( [$file->id] );

        $user = new \App\Models\User( [
            'tenant_id' => 'test',
            'cmsperms' => \Aimeos\Cms\Permission::all(),
        ] );

        $this->expectsDatabaseQueryCount( 3 );

        $response = $this->actingAs( $user )
            ->get( route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false ) )
            ->assertOk();

        $this->assertSame( 'private draft document', $response->baseResponse->getFile()->getContent() );
    }


    public function testPrivateFileOfTranslationCanBeDelivered()
    {
        $page = PageView::where( 'path', 'blog' )->firstOrFail();
        $variant = Permission::system( fn() => Variants::add( $page->id, 'de' ) );
        PageVariant::whereKey( $variant->variant_id )->update( ['status' => 1] );

        [$page, $file] = $this->asset( true, $variant );
        $url = route( 'cms.asset', ['page' => $page->id, 'file' => $file->id], false );
        $this->actingAs( $this->viewer() );

        $response = $this->get( $url )->assertOk();
        $this->assertSame( 'private document', $response->baseResponse->getFile()->getContent() );

        // the hidden source variant doesn't hide the files of published translations
        PageVariant::whereKey( $page->id )->update( ['status' => 0] );
        $this->get( $url )->assertOk();

        PageVariant::whereKey( $variant->variant_id )->update( ['status' => 3] );
        $this->get( $url )->assertNotFound();

        PageVariant::whereKey( $variant->variant_id )->update( ['status' => 1] );
        PageVariant::whereKey( $variant->variant_id )->delete();
        $this->get( $url )->assertNotFound();
    }


    /**
     * Adds the cookie allowing access to the private files of the page to the next requests.
     */
    private function granted( string $page, string $revision = 'rev' ) : void
    {
        $this->withUnencryptedCookie( FileResponse::COOKIE, (string) FileResponse::cookie( $page, $revision )->getValue() );
    }


    /**
     * Returns the signed URL of the private file used by the page.
     *
     * @param array<string, string> $params Additional URL parameters
     */
    private function signed( string $page, string $file, array $params = [] ) : string
    {
        return URL::temporarySignedRoute(
            'cms.asset',
            now()->addMinute(),
            $params + ['page' => $page, 'file' => $file, 'r' => 'rev'],
        );
    }


    /**
     * @return array{PageView, File}
     */
    private function asset( bool $direct = true, ?PageView $variant = null ) : array
    {
        $page = $variant ?? PageView::where( 'path', 'blog' )->firstOrFail();
        $file = new File();
        $file->setUniqueIds();
        $path = $file->dir() . '/private.txt';
        Storage::disk( 'asset-private' )->put( $path, 'private document' );

        $file = File::forceCreate( [
            'id' => $file->id,
            'disk' => 'private',
            'lang' => 'en',
            'mime' => 'text/plain',
            'name' => 'private.txt',
            'path' => $path,
            'editor' => 'test',
        ] );

        $db = DB::connection( config( 'cms.db', 'sqlite' ) );

        if( $direct ) {
            $db->table( 'cms_page_file' )->insert( [
                'variant_id' => $page->variant_id,
                'file_id' => $file->id,
            ] );
        } else {
            $element = Element::firstOrFail();
            $db->table( 'cms_page_element' )->updateOrInsert( [
                'variant_id' => $page->variant_id,
                'element_id' => $element->id,
            ] );
            $db->table( 'cms_element_file' )->updateOrInsert( [
                'element_id' => $element->id,
                'file_id' => $file->id,
            ] );
        }

        return [$page, $file];
    }
}
