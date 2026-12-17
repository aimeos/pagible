<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Events\LinkChanged;
use Aimeos\Cms\Links;
use Aimeos\Cms\Listeners\LogListener;
use Aimeos\Cms\Models\PageView;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;


class LinksTest extends CoreTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected $seeder = TestSeeder::class;


    protected function defineEnvironment( $app )
    {
        parent::defineEnvironment( $app );

        $app['config']->set( 'cms.watch.channel', 'cms' );
    }


    /**
     * Page route of the theme package which isn't installed in the core tests.
     */
    protected function defineRoutes( $router ) : void
    {
        $router->get( 'page/{path?}', fn() => 'page' )->where( 'path', '.*' )->name( 'cms.page' );
    }


    public function testCreateDispatchesAuditEvent() : void
    {
        Event::fake( [LinkChanged::class] );
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();

        Links::create( $page->id, null, true, 2, $this->editor() );

        Event::assertDispatched( LinkChanged::class, fn( LinkChanged $e ) =>
            $e->action === 'create'
            && $e->actorEmail === 'editor@example.com'
            && $e->pageId === (string) $page->id
            && $e->variantId === (string) $page->variant_id
            && $e->descendants === true
            && abs( $e->expires - now()->addDays( 2 )->getTimestamp() ) <= 2
            && $e->tenant === 'test'
        );
    }


    public function testRevokeDispatchesAuditEvent() : void
    {
        Event::fake( [LinkChanged::class] );

        Links::revoke( $this->editor() );

        Event::assertDispatched( LinkChanged::class, fn( LinkChanged $e ) =>
            $e->action === 'revoke' && $e->actorEmail === 'editor@example.com' && $e->pageId === ''
        );
    }


    public function testRevokeRequiresPermission() : void
    {
        $this->expectException( \Aimeos\Cms\Exceptions\PermissionException::class );
        Links::revoke( $this->editor( ['page:save'] ) );
    }


    public function testListenerWritesWarningLine() : void
    {
        $logger = \Mockery::mock( \Psr\Log\LoggerInterface::class );
        $logger->shouldReceive( 'warning' )->once()->with( 'cms.link', \Mockery::on( fn( $ctx ) =>
            $ctx['action'] === 'create'
            && $ctx['actor'] === 'editor@example.com'
            && $ctx['page_id'] === 'page-1'
            && $ctx['variant_id'] === 'variant-1'
            && $ctx['descendants'] === false
            && $ctx['expires'] === '2027-01-01T00:00:00+00:00'
            && $ctx['tenant_id'] === 'test'
        ) );
        Log::shouldReceive( 'channel' )->with( 'cms' )->andReturn( $logger );

        ( new LogListener )->handle( new LinkChanged(
            action: 'create',
            actorEmail: 'editor@example.com',
            pageId: 'page-1',
            variantId: 'variant-1',
            expires: gmmktime( 0, 0, 0, 1, 1, 2027 ),
            ip: '127.0.0.1',
            tenant: 'test',
        ) );
    }


    public function testControllerRedirectsWithoutTheme() : void
    {
        $page = PageView::where( 'path', 'hidden' )->firstOrFail();
        $response = $this->get( Links::create( $page->id, user: $this->editor() ) );

        $response->assertRedirect( 'http://localhost/page/hidden' );
        $response->assertHeader( 'Referrer-Policy', 'no-referrer' );
        $this->assertArrayHasKey( (string) $page->id, session( Links::SESSION )['test']['page'] ?? [] );
    }


    public function testPagesWithoutLinks() : void
    {
        $this->assertNull( Links::pages() );
        $this->assertFalse( Links::granted() );
    }


    public function testGrantRejectsRevokedLinks() : void
    {
        $this->startSession();
        request()->setLaravelSession( app( 'session.store' ) );

        $issued = now()->getTimestampMs();
        $expires = now()->addDay()->getTimestamp();

        $this->travel( 1 )->seconds();
        Links::revoke( $this->editor() );

        $this->assertFalse( Links::grant( 'page-1', false, $expires, $issued ) );
        $this->assertTrue( Links::grant( 'page-1', false, $expires, now()->addSecond()->getTimestampMs() ) );
        $this->assertTrue( Links::granted() );
    }


    public function testGrantKeepsLatestGrants() : void
    {
        $this->startSession();
        request()->setLaravelSession( app( 'session.store' ) );

        for( $i = 1; $i <= 12; $i++ ) {
            Links::grant( 'page-' . $i, false, now()->addDays( $i )->getTimestamp(), now()->getTimestampMs() );
        }

        $grants = session( Links::SESSION )['test']['page'];

        $this->assertCount( 10, $grants );
        $this->assertArrayNotHasKey( 'page-1', $grants );
        $this->assertArrayNotHasKey( 'page-2', $grants );
        $this->assertArrayHasKey( 'page-12', $grants );
    }


    public function testGrantKeepsOpenedLink() : void
    {
        $this->startSession();
        request()->setLaravelSession( app( 'session.store' ) );

        for( $i = 1; $i <= 10; $i++ ) {
            Links::grant( 'page-' . $i, false, now()->addDays( 10 + $i )->getTimestamp(), now()->getTimestampMs() );
        }

        Links::grant( 'page-new', false, now()->addDay()->getTimestamp(), now()->getTimestampMs() );
        $grants = session( Links::SESSION )['test']['page'];

        $this->assertCount( 10, $grants );
        $this->assertArrayHasKey( 'page-new', $grants );
        $this->assertArrayNotHasKey( 'page-1', $grants );
    }


    /**
     * @param list<string>|null $perms
     */
    protected function editor( ?array $perms = null ) : \App\Models\User
    {
        return new \App\Models\User( [
            'name' => 'Editor',
            'email' => 'editor@example.com',
            'cmsperms' => $perms ?? ['page:access'],
        ] );
    }
}
