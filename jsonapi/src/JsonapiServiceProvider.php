<?php

namespace Aimeos\Cms;

use Aimeos\Cms\Events\CmsJsonapi;
use Aimeos\Cms\Models\Nav;
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\Scopes\Status;
use Illuminate\Support\ServiceProvider as Provider;

class JsonapiServiceProvider extends Provider
{
    public function boot(): void
    {
        foreach( [PageView::class, Nav::class] as $model )
        {
            $model::addGlobalScope( 'jsonapi', static function( $query ) {
                $request = request();

                if( !$request->attributes->get( 'cms.jsonapi' ) ) {
                    return;
                }

                ( new Status() )->apply( $query, $query->getModel() );
                $query->access( $request->user() );

                // private files of restricted pages are allowed for visitors with access links
                if( $query->getModel() instanceof PageView && Links::granted() ) {
                    PageAccess::exists( $query, 'access_exists' );
                }

                // editors get the drafts in single reads, includes and lists
                if( Permission::can( 'page:view', $request->user() ) ) {
                    $query->with( ['latest' => fn( $q ) => $q->select( [...Version::SELECT_COLUMNS, 'aux'] )] );
                }
            } );
        }

        $this->loadRoutesFrom( dirname( __DIR__ ) . '/routes/jsonapi.php' );
        Utils::limit( 'cms-jsonapi', 60, false );

        $this->publishes( [dirname( __DIR__ ) . '/config/cms/jsonapi.php' => config_path( 'cms/jsonapi.php' )], 'cms-config' );

        $this->watch();
        $this->console();
    }


    protected function watch() : void
    {
        Watch::listen( [CmsJsonapi::class], 'cms.jsonapi.watch' );
    }


    protected function console() : void
    {
        if( $this->app->runningInConsole() )
        {
            $this->commands( [
                \Aimeos\Cms\Commands\InstallJsonapi::class,
            ] );
        }
    }

    public function register()
    {
        $this->mergeConfigFrom( dirname( __DIR__ ) . '/config/cms/jsonapi.php', 'cms.jsonapi' );

        config(['jsonapi.servers' => array_merge(
            config('jsonapi.servers', []) ,
            ['cms' => \Aimeos\Cms\JsonApi\V1\Server::class]),
        ]);
    }
}
