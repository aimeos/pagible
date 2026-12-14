<?php

namespace Aimeos\Cms;

use Illuminate\Support\ServiceProvider as Provider;
use Nuwave\Lighthouse\Events\BuildSchemaString;

class AdminServiceProvider extends Provider
{
    public function boot(): void
    {
        $basedir = dirname( __DIR__ );

        $this->app->make( 'events' )->listen(
            BuildSchemaString::class,
            fn() => file_get_contents( $basedir . '/schema/admin.graphql' ) ?: ''
        );

        $this->loadViewsFrom( $basedir . '/views', 'cms' );
        $this->loadRoutesFrom( $basedir . '/routes/admin.php' );
        Utils::limit( 'cms-admin-asset', 300 );
        Utils::limit( 'cms-proxy', 30, false );

        $this->publishes( [$basedir . '/dist' => public_path( 'vendor/cms/admin' )], 'cms-admin' );
        $this->publishes( [$basedir . '/config/cms/admin.php' => config_path( 'cms/admin.php' )], 'cms-config' );

        if( $this->app->runningInConsole() ) {
            $this->commands( [\Aimeos\Cms\Commands\InstallAdmin::class] );
        }

        $this->settings();
    }


    public function register()
    {
        $this->mergeConfigFrom( dirname( __DIR__ ) . '/config/cms/admin.php', 'cms.admin' );
    }


    /**
     * Registers the admin settings tenants can change in the settings panel.
     */
    protected function settings() : void
    {
        Settings::register( 'admin', [
            'cms.admin.locales' => [
                'type' => 'select',
                'label' => 'Languages',
                'hint' => 'Languages offered for new page variants, none for all',
                'multiple' => true,
                'options' => fn() => array_map( fn( $code ) => ['value' => $code, 'label' => $code], Utils::locales() ),
            ],
        ] );
    }
}
