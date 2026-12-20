<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Agents\Dispatcher;
use Aimeos\Cms\Commands\Agents;
use Aimeos\Cms\Commands\Description;
use Aimeos\Cms\Commands\InstallAi;
use Aimeos\Cms\Events\Generated;
use Aimeos\Cms\GraphQL\Directives\AiExceptionDirective;
use Aimeos\Cms\Listeners\AgentListener;
use Aimeos\Cms\Mcp\CmsServer;
use Aimeos\Cms\Models\AgentRun;
use Aimeos\Cms\Tools as CmsTools;
use Aimeos\Prisma\Exceptions\PrismaException;
use Aimeos\Prisma\Prisma;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider as Provider;
use Laravel\Mcp\Response;


class AiServiceProvider extends Provider
{
    /**
     * Media types of the AI operations which don't use text providers.
     */
    private const MEDIA = [
        'describe' => ['audio', 'image', 'video'],
        'erase' => ['image'],
        'imagine' => ['image'],
        'inpaint' => ['image'],
        'isolate' => ['image'],
        'repaint' => ['image'],
        'transcribe' => ['audio'],
        'uncrop' => ['image'],
        'upscale' => ['image'],
    ];

    /**
     * MCP tools calling an AI provider.
     */
    private const TOOLS = [
        CmsTools\RefineContent::class,
        CmsTools\TranslateContent::class,
        CmsTools\TranslatePage::class,
        CmsTools\DescribeFile::class,
        CmsTools\TranscribeAudio::class,
        CmsTools\GenerateImage::class,
        CmsTools\RepaintImage::class,
        CmsTools\IsolateImage::class,
        CmsTools\UpscaleImage::class,
        CmsTools\UncropImage::class,
        CmsTools\EraseImage::class,
        CmsTools\InpaintImage::class,
        CmsTools\RunAgent::class,
    ];


    /**
     * Bootstraps the AI package.
     */
    public function boot() : void
    {
        $basedir = dirname( __DIR__ );

        $this->loadViewsFrom( $basedir . '/views', 'cms' );
        $this->loadJsonTranslationsFrom( $basedir . '/lang' );
        $this->loadRoutesFrom( $basedir . '/routes/ai.php' );
        $this->loadMigrationsFrom( $basedir . '/database/migrations' );
        // like the other limits, 0 means no limit
        if( ( $limit = (int) config( 'cms.ai.limit' ) ) > 0 ) {
            Utils::limit( 'cms-ai', $limit );
        } else {
            RateLimiter::for( 'cms-ai', fn() => Limit::none() );
        }

        $this->publishes( [$basedir . '/config/cms/ai.php' => config_path( 'cms/ai.php' )], 'cms-config' );
        $this->publishes( [$basedir . '/graphql/cms-ai.graphql' => base_path( 'graphql/cms-ai.graphql' )], 'cms-graphql' );
        $this->publishes( [$basedir . '/admin/dist' => public_path( 'vendor/cms/agents' )], 'cms-admin' );

        Permission::register( [
            'agent:drop',
            'agent:run',
            'agent:save',
            'agent:view',
            'audio:transcribe',
            'element:chat',
            'file:chat',
            'file:describe',
            'image:erase',
            'image:imagine',
            'image:inpaint',
            'image:isolate',
            'image:repaint',
            'image:uncrop',
            'image:upscale',
            'page:chat',
            'page:refine',
            'text:translate',
            'text:write',
        ] );

        $this->agents();
        $this->console();
        $this->graphql();
        $this->mcp();
        $this->settings();
        $this->watch();
    }


    /**
     * Registers the AI services.
     */
    public function register() : void
    {
        $this->mergeConfigFrom( dirname( __DIR__ ) . '/config/cms/ai.php', 'cms.ai' );
    }


    /**
     * Registers the agent admin panel, the change listener and the scheduled runs.
     */
    protected function agents() : void
    {
        if( class_exists( Plugin::class ) )
        {
            Plugin::register( 'agents', [
                'label' => 'Agents',
                'i18n' => 'agents',
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" width="1em" height="1em" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12,2A2,2 0 0,1 14,4C14,4.74 13.6,5.39 13,5.73V7H14A7,7 0 0,1 21,14H22A1,1 0 0,1 23,15V18A1,1 0 0,1 22,19H21V20A2,2 0 0,1 19,22H5A2,2 0 0,1 3,20V19H2A1,1 0 0,1 1,18V15A1,1 0 0,1 2,14H3A7,7 0 0,1 10,7H11V5.73C10.4,5.39 10,4.74 10,4A2,2 0 0,1 12,2M7.5,13A2.5,2.5 0 0,0 5,15.5A2.5,2.5 0 0,0 7.5,18A2.5,2.5 0 0,0 10,15.5A2.5,2.5 0 0,0 7.5,13M16.5,13A2.5,2.5 0 0,0 14,15.5A2.5,2.5 0 0,0 16.5,18A2.5,2.5 0 0,0 19,15.5A2.5,2.5 0 0,0 16.5,13Z"/></svg>',
                'permission' => 'agent:view',
                'component' => '/vendor/cms/agents/index.js',
            ] );
        }

        if( !Dispatcher::enabled() ) {
            return;
        }

        Event::listen( [
            Events\Added::class,
            Events\Saved::class,
            Events\Published::class,
            Events\Moved::class,
            Events\Dropped::class,
            Events\Restored::class,
            Events\Bulk::class,
        ], [AgentListener::class, 'handle'] );

        $this->app->afterResolving( Schedule::class, function( Schedule $schedule ) {
            // stancl tenants are processed one after another, the others in one command
            $command = Tenancy::managed() ? $schedule->command( 'tenants:run cms:agents' ) : $schedule->command( 'cms:agents' );

            $command->everyMinute()->withoutOverlapping()->onOneServer();
            $schedule->command( 'model:prune', ['--model' => [AgentRun::class]] )->daily();
        } );
    }


    /**
     * Registers the console commands.
     */
    protected function console() : void
    {
        if( $this->app->runningInConsole() )
        {
            $this->commands( [
                Agents::class,
                Description::class,
                InstallAi::class,
            ] );
        }
    }


    /**
     * Makes AI provider errors in GraphQL client-safe.
     */
    protected function graphql() : void
    {
        $middleware = (array) config( 'lighthouse.field_middleware', [] );
        config( ['lighthouse.field_middleware' => array_values( array_unique( [...$middleware, AiExceptionDirective::class] ) )] );
    }


    /**
     * Registers the MCP tools with client-safe AI errors.
     */
    protected function mcp() : void
    {
        CmsServer::register( self::TOOLS );

        CmsTools\Tool::failing( 'ai', fn( \Throwable $e, CmsTools\Tool $tool ) => $e instanceof PrismaException
            ? Response::structured( ['error' => AiError::report( $e, ['tool' => class_basename( $tool )] )] )
            : null
        );
    }


    /**
     * Returns the AI providers supporting all media types available in Prisma as select options.
     *
     * @param array<int, string> $types Media types, e.g. "text" or "image"
     * @return array<int, array{value: string, label: string}> Options with provider name and label
     */
    protected function providers( array $types ) : array
    {
        $dir = dirname( (string) ( new \ReflectionClass( Prisma::class ) )->getFileName() ) . '/Providers/';
        $lists = array_map( fn( $type ) => array_map(
            fn( $file ) => strtolower( basename( $file, '.php' ) ),
            glob( $dir . ucfirst( $type ) . '/*.php' ) ?: []
        ), $types );

        // operations like "describe" are used for all of their media types, so the provider must support each one
        $names = array_values( count( $lists ) > 1 ? array_intersect( ...$lists ) : ( $lists[0] ?? [] ) );
        sort( $names );

        return array_map( fn( $name ) => ['value' => $name, 'label' => ucfirst( $name )], $names );
    }


    /**
     * Registers the provider, model and API key of the AI operations as tenant settings.
     *
     * Tenants replace all client settings of an operation, so they can't use the base URL
     * or API key of the global configuration. The request options stay the global ones.
     * Only providers supporting the media types of the operation are offered.
     */
    protected function settings() : void
    {
        $fields = $lists = [];
        // operations of the same media types share the list, so the providers are only looked up once
        $providers = function( array $types ) use ( &$lists ) : array {
            return $lists[implode( ',', $types )] ??= $this->providers( $types );
        };

        foreach( (array) config( 'cms.ai', [] ) as $op => $config )
        {
            if( is_string( $op ) && is_array( $config ) && array_key_exists( 'provider', $config ) )
            {
                $types = self::MEDIA[$op] ?? ['text'];

                // Prisma names are lower case, so the global provider shown as default can be saved again
                if( is_string( $config['provider'] ) ) {
                    config( [AiClient::config( $op ) . '.provider' => strtolower( $config['provider'] )] );
                }

                $fields[AiClient::config( $op )] = [
                    'type' => 'composite',
                    'label' => $op,
                    'fields' => [
                        'provider' => ['type' => 'select', 'label' => 'Provider', 'options' => fn() => $providers( $types )],
                        'api_key' => ['type' => 'string', 'label' => 'API key', 'secret' => true],
                        'model' => ['type' => 'string', 'label' => 'Model', 'max' => 100, 'pattern' => '^[A-Za-z0-9._:\/@-]+$'],
                    ],
                ];
            }
        }

        Settings::register( 'ai', $fields );
    }


    /**
     * Records the usage of the AI providers.
     */
    protected function watch() : void
    {
        Watch::listen( [Generated::class] );
    }
}
