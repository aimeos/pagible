<?php

namespace Aimeos\Cms;

use Aimeos\Cms\Commands\DrupalImport;
use Aimeos\Cms\Commands\JoomlaImport;
use Aimeos\Cms\Commands\StatamicImport;
use Aimeos\Cms\Commands\T3Import;
use Aimeos\Cms\Commands\WpImport;
use Illuminate\Support\ServiceProvider as Provider;

class ImportServiceProvider extends Provider
{
    public function boot(): void
    {
        $this->loadJsonTranslationsFrom( dirname( __DIR__ ) . '/lang' );

        if ($this->app->runningInConsole()) {
            $this->commands([
                DrupalImport::class,
                JoomlaImport::class,
                StatamicImport::class,
                T3Import::class,
                WpImport::class,
            ]);
        }
    }
}
