<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Exceptions\PermissionException;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Tenancy;
use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;


class PermissionTest extends CoreTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    public function testAll()
    {
        $actions = Permission::all();

        $this->assertIsArray( $actions );
        $this->assertContains( 'page:view', $actions );
        $this->assertContains( 'page:access', $actions );
        $this->assertContains( 'file:add', $actions );
        $this->assertContains( 'file:relocate', $actions );
        $this->assertContains( 'image:imagine', $actions );
        $this->assertGreaterThan( 10, count( $actions ) );
    }


    public function testCanNullUser()
    {
        $this->assertFalse( Permission::can( 'page:view', null ) );
        $this->assertFalse( Permission::can( '*', null ) );
    }


    public function testCanNoPermissions()
    {
        $user = new \App\Models\User();

        $this->assertFalse( Permission::can( 'page:view', $user ) );
        $this->assertFalse( Permission::can( 'page:save', $user ) );
        $this->assertFalse( Permission::can( '*', $user ) );
    }


    public function testCanWithPermission()
    {
        $user = new \App\Models\User( ['cmsperms' => ['page:view']] );

        $this->assertTrue( Permission::can( 'page:view', $user ) );
        $this->assertFalse( Permission::can( 'page:save', $user ) );
    }


    public function testCanReflectsRawAttributeChangesWithinOneRequest()
    {
        $user = new \App\Models\User( ['cmsperms' => ['page:view']] );

        $this->assertTrue( Permission::can( 'page:view', $user ) );
        $this->assertFalse( Permission::can( 'page:save', $user ) );

        // Direct attribute writes (outside of set()) must not serve stale resolutions.
        $user->cmsperms = ['page:view', 'page:save'];

        $this->assertTrue( Permission::can( 'page:save', $user ) );
        $this->assertTrue( Permission::can( 'page:view', $user ) );
    }


    public function testCanReflectsRawAttributeRemovalWithinOneRequest()
    {
        $user = new \App\Models\User( ['cmsperms' => ['page:view', 'page:save']] );

        $this->assertTrue( Permission::can( 'page:save', $user ) );

        $user->cmsperms = ['page:view'];

        $this->assertFalse( Permission::can( 'page:save', $user ) );
        $this->assertTrue( Permission::can( 'page:view', $user ) );
    }


    public function testCanRequiresCurrentTenant()
    {
        $user = new \App\Models\User( ['cmsperms' => ['page:view']] );
        $user->tenant_id = 'test';

        $this->assertTrue( Permission::can( 'page:view', $user ) );

        $user->tenant_id = 'other';

        $this->assertFalse( Permission::can( 'page:view', $user ) );
    }


    public function testCanRejectsUnresolvedConfiguredTenant(): void
    {
        $user = new \App\Models\User( ['cmsperms' => ['page:view']] );
        $user->tenant_id = '';
        app()->instance( \Aimeos\Cms\Tenancy::class, new \Aimeos\Cms\Tenancy( '' ) );

        $this->assertFalse( Permission::can( 'page:view', $user ) );
    }


    public function testCanWithoutTenantConfiguration(): void
    {
        $user = new GenericUser( ['id' => 1, 'cmsperms' => ['page:view']] );
        Tenancy::valueUsing( null );
        Tenancy::set( '' );

        $this->assertTrue( Permission::can( 'page:view', $user ) );
    }


    public function testCanWildcard()
    {
        $user = $this->user( 'can-wildcard@example.com' );
        $this->assertFalse( Permission::can( '*', $user ) );

        Permission::set( $user, ['page:view'] );
        $this->assertTrue( Permission::can( '*', $user ) );
    }


    public function testCanUnknownAction()
    {
        $user = new \App\Models\User( ['cmsperms' => ['page:view', 'page:save', 'unknown:action']] );

        $this->assertFalse( Permission::can( 'unknown:action', $user ) );
    }





    public function testAssignedReturnsRawValues(): void
    {
        $user = new \App\Models\User( ['cmsperms' => ['viewer', '!page:save', 'page:view']] );

        $this->assertSame( ['viewer', '!page:save', 'page:view'], Permission::assigned( $user ) );
    }




    public function testGet()
    {
        $user = $this->user( 'get@example.com' );

        Permission::set( $user, ['page:view'] );

        $perms = Permission::get( $user );

        $this->assertIsArray( $perms );
        $this->assertArrayHasKey( 'page:view', $perms );
        $this->assertTrue( $perms['page:view'] );
        $this->assertFalse( $perms['page:save'] );
        $this->assertCount( count( Permission::all() ), $perms );
    }


    public function testGetNullUser()
    {
        $perms = Permission::get( null );

        $this->assertIsArray( $perms );
        $this->assertFalse( $perms['page:view'] );
    }


    public function testRegister()
    {
        Permission::register( 'custom:action' );

        $this->assertTrue( Permission::has( 'custom:action' ) );

        $user = $this->user( 'register@example.com' );
        Permission::set( $user, ['custom:action'] );

        $this->assertTrue( Permission::can( 'custom:action', $user ) );
    }


    public function testHas(): void
    {
        $this->assertTrue( Permission::has( 'page:view' ) );
        $this->assertFalse( Permission::has( 'unknown:action' ) );
    }


    public function testUnregister(): void
    {
        Permission::register( 'custom:remove' );
        $this->assertTrue( Permission::has( 'custom:remove' ) );

        Permission::unregister( 'custom:remove' );

        $this->assertFalse( Permission::has( 'custom:remove' ) );
    }


    public function testRegisterMultiple()
    {
        Permission::register( ['custom:one', 'custom:two'] );

        $this->assertContains( 'custom:one', Permission::all() );
        $this->assertContains( 'custom:two', Permission::all() );
    }


    public function testRegisterDuplicate()
    {
        $countBefore = count( Permission::all() );

        Permission::register( 'page:view' );

        $this->assertCount( $countBefore, Permission::all() );
    }





    public function testCanWithRole()
    {
        $user = new \App\Models\User( ['cmsperms' => ['viewer']] );

        $this->assertTrue( Permission::can( 'page:view', $user ) );
        $this->assertTrue( Permission::can( 'element:view', $user ) );
        $this->assertTrue( Permission::can( 'file:view', $user ) );
        $this->assertFalse( Permission::can( 'page:save', $user ) );
        $this->assertTrue( Permission::can( '*', $user ) );
    }


    public function testCanWithRoleWildcard()
    {
        $user = new \App\Models\User( ['cmsperms' => ['publisher']] );

        // publisher role has page:*, element:*, file:*
        $this->assertTrue( Permission::can( 'element:view', $user ) );
        $this->assertTrue( Permission::can( 'element:save', $user ) );
        $this->assertTrue( Permission::can( 'element:publish', $user ) );
        $this->assertTrue( Permission::can( 'page:access', $user ) );
        $this->assertTrue( Permission::can( 'file:view', $user ) );
        $this->assertTrue( Permission::can( 'file:describe', $user ) );
        $this->assertTrue( Permission::can( 'file:relocate', $user ) );
    }


    public function testCanWithRoleAndOverride()
    {
        $user = new \App\Models\User( ['cmsperms' => ['viewer', 'image:imagine']] );

        $this->assertTrue( Permission::can( 'page:view', $user ) );
        $this->assertTrue( Permission::can( 'image:imagine', $user ) );
        $this->assertFalse( Permission::can( 'page:save', $user ) );
    }


    public function testCanWithMultipleRoles()
    {
        $user = new \App\Models\User( ['cmsperms' => ['viewer', 'publisher']] );

        // viewer permissions
        $this->assertTrue( Permission::can( 'page:view', $user ) );
        // publisher permissions
        $this->assertTrue( Permission::can( 'page:publish', $user ) );
        $this->assertTrue( Permission::can( 'page:config', $user ) );
    }


    public function testCanWithAdminRole()
    {
        $user = new \App\Models\User( ['cmsperms' => ['admin']] );

        $this->assertTrue( Permission::can( 'page:view', $user ) );
        $this->assertTrue( Permission::can( 'image:imagine', $user ) );
        $this->assertTrue( Permission::can( 'text:write', $user ) );
    }





    public function testGetWithRole()
    {
        $user = new \App\Models\User( ['cmsperms' => ['viewer']] );

        $perms = Permission::get( $user );

        $this->assertTrue( $perms['page:view'] );
        $this->assertTrue( $perms['element:view'] );
        $this->assertTrue( $perms['file:view'] );
        $this->assertFalse( $perms['page:save'] );
    }


    public function testRoles()
    {
        $roles = Permission::roles();

        $this->assertContains( 'viewer', $roles );
        $this->assertContains( 'editor', $roles );
        $this->assertContains( 'publisher', $roles );
        $this->assertContains( 'admin', $roles );
    }


    public function testSetPersistsNormalizedAssignments(): void
    {
        $user = $this->user( 'permission-set@example.com', ['viewer'] );

        $this->assertSame(
            ['!page:save', 'editor', 'page:view'],
            Permission::set( $user, [' page:view ', 'editor', '!page:save', 'editor'] ),
        );
        $this->assertSame(
            ['!page:save', 'editor', 'page:view'],
            $user->fresh()->cmsperms,
        );
    }


    public function testSetChecksLockedUser(): void
    {
        $user = $this->user( 'permission-check@example.com', ['viewer'] );
        \App\Models\User::whereKey( $user->getKey() )->update( ['cmslangs' => json_encode( ['de'] )] );

        try {
            // the stale instance is unrestricted, the locked row isn't
            Permission::set( $user, ['editor'], false, function( $locked ) {
                if( Permission::langs( $locked ) !== null ) {
                    throw new \RuntimeException( 'denied' );
                }
            } );
            $this->fail( 'Expected exception' );
        } catch( \RuntimeException $e ) {
            $this->assertSame( 'denied', $e->getMessage() );
        }

        $this->assertSame( ['viewer'], $user->fresh()->cmsperms );
    }


    public function testSetAcceptsSupportedWildcardsAndDenies(): void
    {
        $user = $this->user( 'permission-wildcard@example.com' );

        $this->assertSame(
            ['!*:publish', '*', 'page:*'],
            Permission::set( $user, ['page:*', '!*:publish', '*'] ),
        );
    }


    public function testSetDoesNotInvalidateAssignmentsForOtherUserInstances(): void
    {
        $user = $this->user( 'permission-cache@example.com', ['page:view'] );
        $other = \App\Models\User::findOrFail( $user->getKey() );

        $this->assertTrue( Permission::can( 'page:view', $other ) );
        $this->assertSame( [], Permission::set( $user, [] ) );
        $this->assertSame( ['page:view'], Permission::assigned( $other ) );
        $this->assertTrue( Permission::can( 'page:view', $other ) );
        $this->assertSame( [], Permission::assigned( $other->fresh() ) );
        $this->assertFalse( Permission::can( 'page:view', $other->fresh() ) );
    }


    public function testSetReturnsLatestAssignmentsAfterRepeatedUpdates(): void
    {
        $user = $this->user( 'permission-repeat@example.com' );

        $this->assertSame( ['viewer'], Permission::set( $user, ['viewer'] ) );
        $this->assertSame( ['page:view'], Permission::set( $user, ['page:view'] ) );
        $this->assertSame( ['page:view'], $user->fresh()->cmsperms );
    }


    public function testSetPreservesExistingLegacyAssignments(): void
    {
        $user = $this->user( 'permission-legacy@example.com', ['legacy:permission'] );

        $this->assertSame(
            ['legacy:permission', 'page:view'],
            Permission::set( $user, ['legacy:permission', 'page:view'] ),
        );
    }


    public function testSetRejectsForeignTenantUsers(): void
    {
        $user = new \App\Models\User( ['cmsperms' => []] );
        $user->exists = true;
        $user->id = 42;
        $user->tenant_id = 'other';

        $this->expectException( \Aimeos\Cms\Exception::class );
        $this->expectExceptionMessage( 'CMS permissions can only be changed for users in the current tenant.' );

        Permission::set( $user, ['page:view'] );
    }


    public function testSetRejectsUnknownAssignments(): void
    {
        $user = $this->user( 'permission-invalid@example.com' );

        $this->expectException( \Aimeos\Cms\Exception::class );
        $this->expectExceptionMessage( 'Unknown CMS role or permission "missing:permission".' );

        Permission::set( $user, ['missing:permission'] );
    }


    public function testSetRejectsTooManyAssignments(): void
    {
        $permissions = array_map( fn( int $idx ) => 'custom:' . $idx, range( 1, 251 ) );
        $user = $this->user( 'permission-limit@example.com' );
        Permission::register( $permissions );

        try {
            Permission::set( $user, $permissions );
            $this->fail( 'Oversized CMS permission assignments must be rejected.' );
        } catch( \Aimeos\Cms\Exception $e ) {
            $this->assertSame(
                'CMS permissions may not exceed 250 entries.',
                $e->getMessage(),
            );
        } finally {
            Permission::unregister( $permissions );
        }
    }


    public function testCanWithDeny()
    {
        $user = new \App\Models\User( ['cmsperms' => ['editor', '!page:save']] );

        $this->assertTrue( Permission::can( 'page:view', $user ) );
        $this->assertFalse( Permission::can( 'page:save', $user ) );
        $this->assertTrue( Permission::can( 'element:view', $user ) );
    }


    public function testCanWithDenyWildcard()
    {
        $user = new \App\Models\User( ['cmsperms' => ['publisher', '!image:*']] );

        $this->assertTrue( Permission::can( 'page:view', $user ) );
        $this->assertFalse( Permission::can( 'image:imagine', $user ) );
        $this->assertFalse( Permission::can( 'image:upscale', $user ) );
    }


    public function testGetWithDeny()
    {
        $user = new \App\Models\User( ['cmsperms' => ['admin', '!page:purge', '!page:drop']] );

        $perms = Permission::get( $user );

        $this->assertTrue( $perms['page:view'] );
        $this->assertTrue( $perms['page:save'] );
        $this->assertFalse( $perms['page:purge'] );
        $this->assertFalse( $perms['page:drop'] );
    }


    public function testCanWithDenySuffixWildcard()
    {
        $user = new \App\Models\User( ['cmsperms' => ['publisher', '!*:publish'] ] );

        $this->assertTrue( Permission::can( 'page:view', $user ) );
        $this->assertTrue( Permission::can( 'page:save', $user ) );
        $this->assertFalse( Permission::can( 'page:publish', $user ) );
        $this->assertFalse( Permission::can( 'element:publish', $user ) );
        $this->assertFalse( Permission::can( 'file:publish', $user ) );
        $this->assertTrue( Permission::can( 'element:view', $user ) );
    }


    public function testCanWithSuffixWildcardExcludesPanels(): void
    {
        Permission::register( ['panel:access', 'panel:pages'] );

        $can = fn( string $action, array $perms ) => Permission::can( $action, new \App\Models\User( ['cmsperms' => $perms] ) );

        $this->assertTrue( $can( 'page:access', ['*:access'] ) );
        $this->assertFalse( $can( 'panel:access', ['*:access'] ) );
        $this->assertTrue( $can( 'panel:access', ['panel:*', '!*:access'] ) );
        $this->assertTrue( $can( 'panel:access', ['panel:*'] ) );
        $this->assertTrue( $can( 'panel:access', ['*:*'] ) );
        $this->assertTrue( $can( 'panel:access', ['*'] ) );
    }


    public function testCanWithRoleReferencingRole()
    {
        // editor = ['publisher', '!*:publish', '!*:purge', '!page:access'] in test config
        $user = new \App\Models\User( ['cmsperms' => ['editor']] );

        $this->assertTrue( Permission::can( 'page:view', $user ) );
        $this->assertTrue( Permission::can( 'page:save', $user ) );
        $this->assertFalse( Permission::can( 'page:access', $user ) );
        $this->assertFalse( Permission::can( 'page:publish', $user ) );
        $this->assertFalse( Permission::can( 'page:purge', $user ) );
        $this->assertFalse( Permission::can( 'element:publish', $user ) );
        $this->assertFalse( Permission::can( 'element:purge', $user ) );
        $this->assertTrue( Permission::can( 'element:view', $user ) );
    }


    public function testGate()
    {
        Gate::define( 'app:report', fn() => true );
        $user = new \App\Models\User( ['cmsperms' => ['editor']] );

        $this->assertTrue( $user->can( 'page:save' ) );
        $this->assertFalse( $user->can( 'page:publish' ) );
        $this->assertTrue( $user->can( 'app:report' ) );
        $this->assertFalse( Gate::forUser( null )->allows( 'page:view' ) );
    }


    public function testGateAfterRegister()
    {
        $user = new \App\Models\User( ['cmsperms' => ['test:run']] );
        $this->assertFalse( $user->can( 'test:run' ) );

        Permission::register( 'test:run' );
        $this->assertTrue( $user->can( 'test:run' ) );

        Permission::unregister( 'test:run' );
        $this->assertFalse( $user->can( 'test:run' ) );
    }


    public function testCheckUser()
    {
        $user = new \App\Models\User( ['cmsperms' => ['editor']] );

        Permission::check( 'page:save', $user );

        $this->expectException( PermissionException::class );
        Permission::check( 'page:publish', $user );
    }


    public function testCheckAnonymous()
    {
        $this->actingAs( new \App\Models\User( ['cmsperms' => ['admin']] ) );

        $this->expectException( PermissionException::class );
        Permission::check( 'page:view', null, false );
    }


    public function testAllowed()
    {
        $user = new \App\Models\User( ['cmsperms' => ['page:config']] );

        $this->assertTrue( Permission::allowed( 'page:config', $user ) );
        $this->assertFalse( Permission::allowed( 'page:publish', $user ) );
        $this->assertFalse( Permission::allowed( 'page:config', null ) );
        $this->assertTrue( Permission::system( fn() => Permission::allowed( 'page:config', null ) ) );
        $this->assertFalse( Permission::system( fn() => Permission::allowed( 'page:publish', $user ) ) );
        $this->assertFalse( Permission::system( fn() => Permission::can( 'page:config', null ) ) );
    }


    public function testRendering()
    {
        $editor = new \App\Models\User( ['cmsperms' => ['page:view']] );
        $guest = new \App\Models\User();

        \Illuminate\Support\Facades\Auth::setUser( $editor );

        try {
            $this->assertTrue( Permission::rendering( function() use ( $editor, $guest ) {
                $editor->cmsperms = [];

                // the authenticated user is resolved once while explicit users are still checked
                $this->assertTrue( Permission::previews() );
                $this->assertFalse( Permission::previews( $editor ) );
                $this->assertFalse( Permission::previews( $guest ) );
                $this->assertFalse( Permission::previews( null ) );

                return true;
            } ) );

            $this->assertFalse( Permission::previews() );
        } finally {
            \Illuminate\Support\Facades\Auth::forgetUser();
        }
    }


    public function testRenderingRestores()
    {
        try {
            Permission::rendering( fn() => throw new \RuntimeException() );
        } catch( \RuntimeException $e ) {}

        \Illuminate\Support\Facades\Auth::setUser( new \App\Models\User( ['cmsperms' => ['page:view']] ) );

        try {
            $this->assertTrue( Permission::previews() );
        } finally {
            \Illuminate\Support\Facades\Auth::forgetUser();
        }
    }


    public function testSystem()
    {
        $user = new \App\Models\User( ['cmsperms' => ['editor']] );

        $this->assertSame( 'ok', Permission::system( function() {
            Permission::check( 'page:publish', null );
            return 'ok';
        } ) );

        $this->expectException( PermissionException::class );
        Permission::system( fn() => Permission::check( 'page:publish', $user ) );
    }


    public function testSystemRestores()
    {
        try {
            Permission::system( fn() => throw new \RuntimeException() );
        } catch( \RuntimeException $e ) {}

        $this->expectException( PermissionException::class );
        Permission::check( 'page:publish', null );
    }


    /** @param array<int, string> $permissions */
    private function user( string $email, array $permissions = [] ) : \App\Models\User
    {
        return \App\Models\User::create( [
            'name' => 'Editor',
            'email' => $email,
            'password' => 'secret',
            'cmsperms' => $permissions,
        ] );
    }
}
