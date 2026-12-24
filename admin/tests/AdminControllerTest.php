<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Controllers\AdminController;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\ProxyToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;


class AdminControllerTest extends AdminTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected ?\App\Models\User $user = null;
    protected string $proxyToken = '';


    protected function setUp(): void
    {
        parent::setUp();

        $this->user = new \App\Models\User( [
            'name' => 'Admin',
            'email' => 'admin@testbench',
            'password' => 'secret',
            'cmsperms' => \Aimeos\Cms\Permission::all(),
        ] );

        $this->proxyToken = app( ProxyToken::class )->make( $this->user );
    }


    public function testIndex()
    {
        config( ['cms.multidomain' => true, 'cms.admin.login' => 'https://sso.example.com/login', 'session.lifetime' => 30] );
        Route::domain( '{domain}' )->get( 'cmsapi/csrf', fn() => '' )->name( 'cms.api.csrf' );
        Route::getRoutes()->refreshNameLookups();
        app( 'url' )->setRoutes( Route::getRoutes() );

        // Create the manifest file so the view can render
        $manifestDir = public_path( 'vendor/cms/admin/.vite' );
        $manifestPath = $manifestDir . '/manifest.json';

        if( !is_dir( $manifestDir ) ) {
            mkdir( $manifestDir, 0755, true );
        }

        file_put_contents( $manifestPath, json_encode( ['index.html' => ['file' => 'app.js', 'css' => []]] ) );

        try {
            $response = $this->actingAs( $this->user )->get( route( 'cms.admin' ) );

            $response->assertStatus( 200 );
            $response->assertSee( 'data-urlcsrf="http://localhost/cmsapi/csrf', false );
            $response->assertSee( 'data-urllogin="https://sso.example.com/login"', false );
            $response->assertSee( 'data-sessionlifetime="30"', false );

            $csp = $response->headers->get( 'Content-Security-Policy' );
            $this->assertNotNull( $csp );
            $this->assertStringContainsString( "base-uri 'self'", $csp );
            $this->assertStringContainsString( "default-src 'self'", $csp );
            $this->assertStringContainsString( "script-src 'self'", $csp );
            $this->assertStringContainsString( "style-src 'self'", $csp );
            $this->assertStringContainsString( "media-src 'self' data: blob: http: https:;", $csp );
            $this->assertStringContainsString( 'nonce-', $csp );
        } finally {
            config( ['cms.multidomain' => false, 'cms.admin.login' => null, 'session.lifetime' => 120] );
            @unlink( $manifestPath );
            @rmdir( $manifestDir );
            @rmdir( dirname( $manifestDir ) );
        }
    }


    public function testIndexLoading()
    {
        config( [
            'app.name' => 'Test & <b>name</b>',
            'cms.admin.colors' => ['dark' => ['colors' => ['background' => '#F0F0F0']]]
        ] );

        $response = $this->get( route( 'cms.admin' ) );

        $response->assertOk();
        $response->assertSee( '<div id="loading-name" dir="auto">Test &amp; &lt;b&gt;name&lt;/b&gt;</div>', false );
        $response->assertSee( 'role="progressbar" aria-label="Loading"', false );
        $response->assertSeeInOrder( ['--loading-bg: #1E293B;', '--loading-text: #F1F5F9;'], false );
        $response->assertSeeInOrder( ['--loading-bg: #F0F0F0;', '--loading-text: #0F172A;'], false );

        $this->assertStringContainsString( '\'nonce-', (string) $response->headers->get( 'Content-Security-Policy' ) );
        $this->assertSame( 0, preg_match( '/<script(?![^>]*(nonce|src)=)/', (string) $response->getContent() ) );
    }


    public function testPrivateAsset()
    {
        config( ['cms.disks.private.name' => 'admin-private'] );
        Storage::fake( 'admin-private' );
        $file = new File();
        $file->setUniqueIds();
        $path = $file->dir() . '/private.txt';
        Storage::disk( 'admin-private' )->put( $path, 'private document' );

        $file = File::forceCreate( [
            'id' => $file->id,
            'disk' => 'private',
            'mime' => 'text/plain',
            'name' => 'private.txt',
            'path' => $path,
            'editor' => 'test',
        ] );

        $response = $this->actingAs( $this->user )
            ->get( route( 'cms.admin.asset', ['file' => $file->id], false ) )
            ->assertOk();

        $this->assertStringContainsString( 'no-store', (string) $response->headers->get( 'Cache-Control' ) );
        $this->assertSame( 'private document', $response->baseResponse->getFile()->getContent() );
    }


    public function testPrivateAssetUsesLatestPreview()
    {
        config( ['cms.disks.private.name' => 'admin-private-latest'] );
        Storage::fake( 'admin-private-latest' );
        $file = new File();
        $file->setUniqueIds();
        $published = $file->dir() . '/published-500.webp';
        $draft = $file->dir() . '/draft-500.webp';
        Storage::disk( 'admin-private-latest' )->put( $published, 'published preview' );
        Storage::disk( 'admin-private-latest' )->put( $draft, 'draft preview' );

        $file = File::forceCreate( [
            'id' => $file->id,
            'disk' => 'private',
            'mime' => 'image/jpeg',
            'name' => 'published.jpg',
            'path' => $file->dir() . '/published.jpg',
            'previews' => [500 => $published],
            'editor' => 'test',
        ] );
        $version = $file->versions()->forceCreate( [
            'data' => [
                'mime' => 'image/jpeg',
                'name' => 'draft.jpg',
                'path' => $file->dir() . '/draft.jpg',
                'previews' => [500 => $draft],
            ],
            'editor' => 'test',
        ] );
        $file->forceFill( ['latest_id' => $version->id] )->saveQuietly();

        $response = $this->actingAs( $this->user )->get( route( 'cms.admin.asset', [
            'file' => $file->id,
            'variant' => 500,
        ], false ) )->assertOk();

        $this->assertSame( 'draft preview', $response->baseResponse->getFile()->getContent() );
    }


    public function testPrivateAssetRequiresFileView()
    {
        $user = new \App\Models\User( ['cmsperms' => []] );

        $this->actingAs( $user )
            ->get( route( 'cms.admin.asset', ['file' => \Illuminate\Support\Str::uuid7()], false ) )
            ->assertForbidden();
    }


    public function testProxyRateLimiter()
    {
        $this->assertNotNull( RateLimiter::limiter( 'cms-admin-asset' ) );
        $this->assertNotNull( RateLimiter::limiter( 'cms-proxy' ) );
    }


    public function testProxyOptions()
    {
        $response = $this->actingAs( $this->user )->options( route( 'cms.proxy' ) );

        $response->assertStatus( 204 );
        $this->assertEquals( '*', $response->headers->get( 'Access-Control-Allow-Origin' ) );
        $this->assertStringContainsString( 'GET', $response->headers->get( 'Access-Control-Allow-Methods' ) );
        $this->assertStringContainsString( 'OPTIONS', $response->headers->get( 'Access-Control-Allow-Methods' ) );
    }


    public function testProxyUnsupportedMethod()
    {
        $response = $this->actingAs( $this->user )->post( route( 'cms.proxy', ['token' => $this->proxyToken] ) );

        $response->assertStatus( 405 );
    }


    public function testProxyInvalidUrl()
    {
        $response = $this->actingAs( $this->user )->get( route( 'cms.proxy', ['token' => $this->proxyToken, 'url' => 'not-a-url'] ) );

        $response->assertStatus( 400 );
    }


    public function testProxyMissingUrl()
    {
        $response = $this->actingAs( $this->user )->get( route( 'cms.proxy', ['token' => $this->proxyToken] ) );

        $response->assertStatus( 400 );
    }


    public function testProxyConnectionException()
    {
        config( ['cms.allow-internal' => true] );

        Http::fake( fn() => throw new \Illuminate\Http\Client\ConnectionException( 'Connection timed out' ) );

        $response = $this->actingAs( $this->user )->get( route( 'cms.proxy', ['token' => $this->proxyToken, 'url' => 'https://localhost/video.mp4'] ) );

        $response->assertStatus( 504 );
    }


    public function testProxyGetRequest()
    {
        config( ['cms.allow-internal' => true] );

        $body = 'fake-media-content';

        Http::fake( [
            'localhost/*' => Http::response( $body, 200, [
                'Content-Type' => 'video/mp4',
                'Content-Length' => strlen( $body ),
            ] ),
        ] );

        $response = $this->actingAs( $this->user )->get( route( 'cms.proxy', ['token' => $this->proxyToken, 'url' => 'https://localhost/video.mp4'] ) );

        $response->assertStatus( 200 );
        $this->assertEquals( 'video/mp4', $response->headers->get( 'Content-Type' ) );
        $this->assertEquals( '*', $response->headers->get( 'Access-Control-Allow-Origin' ) );
        $this->assertEquals( 'bytes', $response->headers->get( 'Accept-Ranges' ) );
    }


    public function testProxyInvalidToken()
    {
        $response = $this->actingAs( $this->user )->get( route( 'cms.proxy', ['token' => 'invalid', 'url' => 'https://example.com/video.mp4'] ) );

        $response->assertStatus( 403 );
    }


    public function testProxyNoPermission()
    {
        // A token issued before the file:view permission was revoked
        $this->user->cmsperms = [];

        $response = $this->actingAs( $this->user )->get( route( 'cms.proxy', ['token' => $this->proxyToken, 'url' => 'https://example.com/video.mp4'] ) );

        $response->assertStatus( 403 );
    }


    public function testProxyMissingToken()
    {
        $response = $this->actingAs( $this->user )->get( route( 'cms.proxy', ['url' => 'https://example.com/video.mp4'] ) );

        $response->assertStatus( 403 );
    }


    public function testProxyExpiredToken()
    {
        config()->set( 'cms.admin.proxy.ttl', -1 );
        $token = app( ProxyToken::class )->make( $this->user );

        $response = $this->actingAs( $this->user )->get( route( 'cms.proxy', ['token' => $token, 'url' => 'https://example.com/video.mp4'] ) );

        $response->assertStatus( 403 );
    }


}
