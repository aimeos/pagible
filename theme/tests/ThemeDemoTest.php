<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Commands\Demo;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;


/**
 * Imports the demo data of all themes, because most theme tests are executed with SQLite only.
 */
class ThemeDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    public function testSeedThemes() : void
    {
        $errors = [];
        $files = glob( dirname( __DIR__, 2 ) . '/themes/*/database/seeders/*Demo.php' ) ?: [];

        if( empty( $files ) ) {
            $this->markTestSkipped( 'Themes not available' );
        }

        foreach( $files as $file )
        {
            $theme = basename( dirname( $file, 3 ) );

            try
            {
                // failed statements are rolled back alone, PostgreSQL would reject the following themes too otherwise
                DB::transaction( fn() => Demo::make( $theme, $theme )->seed() );

                if( !Tenancy::run( $theme, fn() => PageView::where( 'tag', 'root' )->where( 'theme', $theme )->exists() ) ) {
                    $errors[$theme] = 'No home page';
                }
            }
            catch( \Throwable $t )
            {
                $errors[$theme] = mb_substr( $t->getMessage(), 0, 500 );
            }
        }

        $this->assertSame( [], $errors );
    }


    protected function getPackageProviders( $app )
    {
        $providers = parent::getPackageProviders( $app );

        foreach( glob( dirname( __DIR__, 2 ) . '/themes/*/composer.json' ) ?: [] as $file )
        {
            $json = json_decode( (string) file_get_contents( $file ), true );
            $providers = array_merge( $providers, $json['extra']['laravel']['providers'] ?? [] );
        }

        return $providers;
    }
}
