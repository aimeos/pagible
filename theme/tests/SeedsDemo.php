<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Commands\Demo;
use Aimeos\Cms\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;


/**
 * Imports the demo data of the theme in the "$theme" property once per test class.
 *
 * The data is imported before the transaction of the first test starts, so changes of the tests are rolled back only.
 */
trait SeedsDemo
{
    use CmsWithMigrations;
    use RefreshDatabase {
        migrateDatabases as private migrateFresh;
    }


    protected function afterRefreshingDatabase()
    {
        $theme = $this->theme;
        Tenancy::valueUsing( fn() => $theme );
    }


    protected function migrateDatabases()
    {
        $this->migrateFresh();
        Demo::make( $this->theme, $this->theme )->seed();
    }
}
