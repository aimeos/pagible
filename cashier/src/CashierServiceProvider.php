<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Events\CashierChanged;
use Aimeos\Cms\GraphQL\Directives\CmsPermissionDirective;
use Aimeos\Cms\Models\CashierEvent;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider as Provider;
use Nuwave\Lighthouse\Events\BuildSchemaString;


class CashierServiceProvider extends Provider
{
    /**
     * Registers Cashier routes, migrations, throttling, commands, access grants, and the purchase history.
     */
    public function boot(): void
    {
        $basedir = dirname( __DIR__ );

        RateLimiter::for( 'cms-cashier', function( $request ) {
            $limits = [Limit::perMinute( 10 )->by( 'ip:' . $request->ip() )];
            $user = $request->user();

            if( $user instanceof Authenticatable ) {
                $limits[] = Limit::perMinute( 10 )->by( 'user:' . $user->getAuthIdentifier() );
            }

            return $limits;
        } );

        Permission::register( 'cashier:view' );
        $this->loadMigrationsFrom( $basedir . '/database/migrations' );
        $this->loadJsonTranslationsFrom( $basedir . '/lang' );
        $this->loadRoutesFrom( $basedir . '/routes/cashier.php' );
        $this->publishes( [
            $basedir . '/config/cms/cashier.php' => config_path( 'cms/cashier.php' ),
        ], 'cms-config' );
        $this->publishes( [
            $basedir . '/admin/dist' => public_path( 'vendor/cms/cashier' ),
        ], 'cms-admin' );

        // The GraphQL package requires Lighthouse
        if( class_exists( CmsPermissionDirective::class ) ) {
            Event::listen(
                BuildSchemaString::class,
                fn() => file_get_contents( $basedir . '/graphql/cms-cashier.graphql' ) ?: '',
            );
        }

        if( class_exists( Plugin::class ) ) {
            Plugin::register( 'cashier', [
                'label' => 'Purchases',
                'i18n' => 'cashier',
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="1em" height="1em" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M20,8H4V6H20M20,18H4V12H20M20,4H4C2.89,4 2,4.89 2,6V18A2,2 0 0,0 4,20H20A2,2 0 0,0 22,18V6C22,4.89 21.1,4 20,4Z"/></svg>',
                'permission' => 'cashier:view',
                'component' => '/vendor/cms/cashier/index.js',
            ] );
        }

        // deletes nothing unless "cms.cashier.retention" is set
        $this->app->afterResolving( Schedule::class, function( Schedule $schedule ) {
            $schedule->command( 'model:prune', ['--model' => [CashierEvent::class]] )->daily();
        } );

        if( $this->app->runningInConsole() ) {
            $this->commands( [
                \Aimeos\Cms\Commands\CheckCashier::class,
                \Aimeos\Cms\Commands\InstallCashier::class,
            ] );
        }

        Access::extend( fn( Authenticatable $user ) => app( CashierAccess::class )->roles( $user ) );
        Watch::listen( [CashierChanged::class] );
    }


    /**
     * Merges the default Cashier configuration.
     */
    public function register(): void
    {
        $this->mergeConfigFrom( dirname( __DIR__ ) . '/config/cms/cashier.php', 'cms.cashier' );
    }
}
