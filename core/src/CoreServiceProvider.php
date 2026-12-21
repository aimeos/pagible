<?php

namespace Aimeos\Cms;

use Aimeos\Cms\Events\Channel;
use Aimeos\Cms\Events\Bulk;
use Aimeos\Cms\Events\LinkChanged;
use Aimeos\Cms\Events\PermissionChanged;
use Aimeos\Cms\Events\SettingsSaved;
use Aimeos\Cms\Listeners\LogListener;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Query\SearchQuery;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\ServiceProvider as Provider;
use Aimeos\Cms\Commands\InstallCore;
use Aimeos\Cms\Commands\Previews;
use Aimeos\Cms\Commands\Publish;
use Aimeos\Cms\Commands\Sizes;
use Aimeos\Cms\Commands\User;
use Aimeos\Cms\Contracts\SearchesFields;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Laravel\Scout\Builder;

class CoreServiceProvider extends Provider
{
    public function boot(): void
    {
        $basedir = dirname( __DIR__ );

        $this->loadMigrationsFrom( $basedir . '/database/migrations' );
        $this->loadJsonTranslationsFrom( $basedir . '/lang' );
        $this->loadRoutesFrom( $basedir . '/routes/core.php' );
        $this->publishes( [
            $basedir . '/config/cms.php' => config_path( 'cms.php' ),
        ], 'cms-config' );

        // valid language codes and the ones from "cms.locales"
        Validator::extend( 'cms_lang', fn( $attribute, $value ) => is_string( $value ) && Utils::isValidLang( $value ),
            'The :attribute must be a valid language code.' );
        Validator::extend( 'cms_locale', fn( $attribute, $value ) => is_string( $value ) && Utils::isLocale( $value ),
            'The :attribute must be a configured language.' );

        Watch::registerChannel();
        $this->broadcast();
        $this->watch();
        Utils::limit( 'cms-asset', 600 );
        // applied before the session is started, so the user isn't known yet
        Utils::limit( 'cms-asset-signed', max( 1, (int) config( 'cms.disks.private.limit', 1200 ) ), false );
        Utils::limit( 'cms-broadcast', 120 );
        Utils::limit( 'cms-link', 60, false );
        // copies of whole subtrees are expensive, shared by the GraphQL API and MCP
        Utils::limit( 'cms-copy', 10 );
        // signed instead of encrypted, so they are read before the session is started
        EncryptCookies::except( [Links::COOKIE, FileResponse::COOKIE] );
        $this->settings();
        $this->userCasts();
        $this->schedule();
        $this->console();
        $this->gate();
        $this->scout();
    }

    public function register()
    {
        $cfgdir = dirname( __DIR__ ) . '/config';
        $this->mergeConfigFrom( $cfgdir . '/cms.php', 'cms' );

        $this->app->scoped( Tenancy::class, fn() => new Tenancy( ( $tenant = Hooks::get()->tenant ) ? $tenant() : '' ) );

        $this->app->scoped( Access::class );

        // instances behind the facades in Aimeos\Cms\Facades, applications can bind their own subclasses
        foreach( [Resource\Pages::class, Resource\Elements::class, Resource\Files::class, Resource\Variants::class] as $class ) {
            $this->app->singletonIf( $class );
        }
    }


    protected function broadcast() : void
    {
        if( !config( 'cms.broadcast' ) ) {
            return;
        }

        Broadcast::routes( ['middleware' => config( 'cms.broadcast-middleware' )] );

        foreach( ['page', 'element', 'file'] as $type )
        {
            // Single-tenant only: the tenant-less channel is authorized solely when no tenancy is
            // configured at all. Requiring !Tenancy::configured() fails closed - in a
            // multi-tenant deployment whose /broadcasting/auth route lacks the tenancy-init
            // middleware, Tenancy::value() would be '' and would otherwise open this channel to
            // every tenant.
            Broadcast::channel( Channel::type( '', $type ), fn( $user ) =>
                Tenancy::value() === '' && !Tenancy::configured() && Permission::can( "{$type}:view", $user )
            );

            // Multi-tenant: the channel's tenant segment must match the request's tenant; the
            // permission check also binds the user to the current tenant.
            Broadcast::channel( Channel::type( '{tenant}', $type ), fn( $user, string $tenant ) =>
                $tenant === Tenancy::value() && Permission::can( "{$type}:view", $user )
            );
        }
    }


    /**
     * Subscribes the log listener to the per-action content events when watch logging is enabled.
     *
     * Gated on "cms.watch.channel" so nothing listens when logging is off, which keeps
     * Broadcasts::announce() short-circuiting (no event built, no latest version loaded).
     */
    protected function watch() : void
    {
        $actions = array_filter( Action::cases(), fn( Action $action ) => $action->single() );
        Watch::listen( [...array_map( fn( Action $action ) => $action->event(), $actions ), Bulk::class] );

        // Permission grants, access links and settings are security-relevant and must always be audited, so this
        // listener is registered unconditionally — NOT through the watch-channel-gated
        // Watch::listen() above. Warnings fall back to the default log channel when
        // no cms.watch.channel is configured.
        Event::listen( [LinkChanged::class, PermissionChanged::class, SettingsSaved::class], [LogListener::class, 'handle'] );

        // external search engines index the pages for the languages falling back to their variants
        Event::listen( SettingsSaved::class, function( SettingsSaved $event ) {
            if( in_array( 'cms.locales', [...$event->saved, ...$event->reset], true ) && Scout::usesExternalSearch() )
            {
                try {
                    // reindexing all pages takes too long for the request saving the settings
                    Jobs\IndexPages::dispatch( Tenancy::value() );
                } catch( \Throwable $e ) {
                    // the saved settings stay valid, "php artisan cms:index" reindexes the pages
                    report( $e );
                }
            }
        } );
    }


    protected function console() : void
    {
        if( $this->app->runningInConsole() )
        {
            $this->commands( [
                InstallCore::class,
                Previews::class,
                Sizes::class,
                Publish::class,
                User::class,
            ] );
        }
    }

    protected function gate() : void
    {
        // CMS actions like "page:publish" work with can(), @can, authorize() and "can:" middleware,
        // returning NULL for other abilities keeps the gates and policies of the application
        Gate::before( function( Authenticatable $user, string $ability ) {
            return Permission::has( $ability ) ? Permission::can( $ability, $user ) : null;
        } );
    }

    protected function scout() : void
    {
        if( !Builder::hasMacro( 'searchFields' ) )
        {
            Builder::macro( 'searchFields', function( string ...$fields ) {
                match( config( 'scout.driver' ) ) {
                    'collection' => $this->callback = fn( $query, $builder ) => SearchQuery::collection( $query, $builder, $fields ),
                    'algolia' => $this->options( ['restrictSearchableAttributes' => $fields] ),
                    'typesense' => $this->options( ['query_by' => implode( ',', $fields )] ),
                    'meilisearch' => $this->options( ['attributesToSearchOn' => $fields] ),
                    default => ( $engine = $this->engine() ) instanceof SearchesFields ? $engine->searchFields( $this, $fields ) : null,
                };
                return $this;
            } );
        }
    }

    /**
     * Registers the core settings tenants can change in the settings panel.
     */
    protected function settings() : void
    {
        // each fallback language adds a join to the page queries
        $langs = 50;
        $fallbacks = 3;

        // the lookahead limits the length of each code like Utils::isValidLang()
        $code = '(?=[^,:|]{1,' . Utils::LANGLEN . '}([,:|]|$))' . Utils::LANGCHECK;
        $entry = $code . '(:' . $code . '(\\|' . $code . '){0,' . ( $fallbacks - 1 ) . '})?';

        Settings::register( 'core', [
            'cms.navdepth' => [
                'type' => 'number',
                'label' => 'Navigation depth',
                'hint' => 'Number of levels shown in the navigation menus',
                'min' => 1,
                'max' => 4,
            ],
            'cms.locales' => [
                'type' => 'string',
                'label' => 'Languages',
                'hint' => 'Comma separated language codes, the first one is used for new pages. Fallback languages follow after a colon, e.g. en,de,lb:de|fr',
                'pattern' => '^' . $entry . '(,' . $entry . '){0,' . ( $langs - 1 ) . '}$',
                'required' => true,
                // languages and fallback languages with their separators
                'max' => $langs * ( $fallbacks + 1 ) * ( Utils::LANGLEN + 1 ),
            ],
            'cms.locales-mode' => [
                'type' => 'select',
                'label' => 'Missing translations',
                'hint' => 'Pages without variant in the current language are hidden or shown in their source language',
                'options' => [
                    ['value' => 'hide', 'label' => 'Hide'],
                    ['value' => 'source', 'label' => 'Source language'],
                ],
            ],
            'cms.image.quality' => [
                'type' => 'slider',
                'label' => 'Image quality',
                'hint' => 'Quality of the generated preview images in percent',
                'min' => 10,
                'max' => 100,
            ],
        ] );
    }


    protected function userCasts() : void
    {
        $this->app->booted( function() {
            $userClass = config( 'auth.providers.users.model', 'App\\Models\\User' );

            if( !$userClass || !class_exists( $userClass ) || !method_exists( $userClass, 'mergeCasts' ) ) {
                return;
            }

            $casts = ['cmsperms' => 'array'];

            $userClass::retrieved( function( $model ) use ( $casts ) {
                $model->mergeCasts( $casts );
            } );

            // the database default of the uncast "cmslangs" column (unrestricted) for actors created in the same request
            $userClass::created( function( $model ) {
                if( !array_key_exists( 'cmslangs', $model->getAttributes() ) ) {
                    $model->forceFill( ['cmslangs' => null] )->syncOriginalAttribute( 'cmslangs' );
                }
            } );

            $userClass::saving( function( $model ) use ( $casts ) {
                $model->mergeCasts( $casts );

                if( is_array( $model->getAttributes()['cmsperms'] ?? null ) ) {
                    $model->setAttribute( 'cmsperms', $model->getAttributes()['cmsperms'] );
                }
            } );
        } );
    }


    protected function schedule() : void
    {
        $this->app->afterResolving( Schedule::class, function( Schedule $schedule ) {
            $schedule->command( 'cms:publish' )->everyThirtyMinutes()
                ->withoutOverlapping()->onOneServer();
            $schedule->command( 'model:prune', ['--model' => [Page::class, PageVariant::class, Element::class, File::class]] )->daily();
        } );
    }
}
