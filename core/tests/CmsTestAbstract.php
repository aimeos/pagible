<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Illuminate\Foundation\Testing\Concerns\InteractsWithViews;


abstract class CmsTestAbstract extends \Orchestra\Testbench\TestCase
{
    use InteractsWithViews;


    protected ?\App\Models\User $user = null;
    protected $enablesPackageDiscoveries = true;


    protected function defineEnvironment( $app )
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver'   => env('DB_DRIVER', 'sqlite'),
            'host'     => env('DB_HOST', ''),
            'port'     => env('DB_PORT', ''),
            'database' => env('DB_DRIVER', 'sqlite') === 'sqlite' ? ':memory:' : env('DB_DATABASE', ''),
            'username' => env('DB_USERNAME', ''),
            'password' => env('DB_PASSWORD', ''),
            'foreign_key_constraints' => true,
        ]);

        $app['config']->set('queue.batching.database', 'testing');
        $app['config']->set('queue.failed.database', 'testing');
        $app['config']->set('auth.providers.users.model', 'App\\Models\\User');
        $app['config']->set('scout.driver', 'collection');
        // Pulse rescues missing-storage errors, which leaves PostgreSQL test transactions aborted.
        $app['config']->set('pulse.enabled', false);
        $app['config']->set('cms.db', 'testing');

        \Aimeos\Cms\Tenancy::valueUsing( function() {
            return 'test';
        } );
    }


    /**
     * Simulates the tenant context managed by Stancl tenancy.
     */
    protected function manageTenancy( bool $managed = true ) : void
    {
        \Aimeos\Cms\Hooks::get()->managed = $managed;
    }


    /**
     * Returns a logged in user of the tenant without CMS permissions.
     */
    protected function viewer() : \App\Models\User
    {
        return new \App\Models\User( ['cmsperms' => []] );
    }


    protected function tearDown(): void
    {
        \Aimeos\Cms\Access::resetExtensions();
        \Aimeos\Cms\Access::using( null );
        $this->manageTenancy( false );
        $this->app?->forgetInstance( \Aimeos\Cms\Hooks::class );
        parent::tearDown();
    }


    protected function getPackageProviders( $app )
    {
        return [
            'Aimeos\Cms\CoreServiceProvider',
            'Aimeos\Nestedset\NestedSetServiceProvider',
        ];
    }
}
