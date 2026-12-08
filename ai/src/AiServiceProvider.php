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
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider as Provider;
use Laravel\Mcp\Response;


class AiServiceProvider extends Provider
{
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
        CmsTools\SearchAgents::class,
        CmsTools\GetAgent::class,
        CmsTools\SaveAgent::class,
        CmsTools\DropAgent::class,
        CmsTools\RunAgent::class,
    ];


    /**
     * Bootstraps the AI package.
     */
    public function boot() : void
    {
        $basedir = dirname( __DIR__ );

        $this->loadViewsFrom( $basedir . '/views', 'cms' );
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

            $command->cron( '*/' . Dispatcher::interval() . ' * * * *' )->withoutOverlapping()->onOneServer();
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
     * Records the usage of the AI providers.
     */
    protected function watch() : void
    {
        Watch::listen( [Generated::class] );
    }
}
