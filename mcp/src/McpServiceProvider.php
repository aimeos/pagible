<?php

namespace Aimeos\Cms;

use Illuminate\Support\ServiceProvider as Provider;

class McpServiceProvider extends Provider
{
    public function boot(): void
    {
        // MCP server registration is handled by laravel/mcp package discovery
        Utils::limit( 'cms-mcp', 120 );
        $this->loadJsonTranslationsFrom( dirname( __DIR__ ) . '/lang' );

        if( $this->app->runningInConsole() )
        {
            $this->commands( [
                \Aimeos\Cms\Commands\InstallMcp::class,
            ] );
        }
    }
}
