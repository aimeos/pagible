<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Concerns\PatchesFiles;
use Aimeos\Cms\DB;
use Illuminate\Console\Command;


class InstallCore extends Command
{
    use PatchesFiles;


    /**
     * Command name
     */
    protected $signature = 'cms:install:core  {--seed : Add example pages to the database}';

    /**
     * Command description
     */
    protected $description = 'Installing Pagible CMS core package';


    /**
     * Execute command
     */
    public function handle(): int
    {
        $result = 0;

        $this->comment( '  Publishing core files ...' );
        $result += $this->call( 'vendor:publish', ['--provider' => 'Aimeos\Cms\CoreServiceProvider'] );

        $this->comment( '  Updating CMS configuration ...' );
        $result += $this->config();

        $this->comment( '  Creating database ...' );
        $result += $this->db();

        $this->comment( '  Migrating database ...' );
        $result += $this->call( 'migrate' );

        if( $this->option( 'seed' ) )
        {
            $this->comment( '  Seed database ...' );
            $result += $this->call( 'db:seed', ['--class' => 'TestSeeder'] );
        }

        $this->comment( '  Link public storage folder ...' );
        $result += $this->call( 'storage:link', ['--force' => null] );

        return $result ? 1 : 0;
    }


    /**
     * Converts the former language entries of the CMS configuration.
     *
     * "locales" was an array and is a comma separated string now, "translate.fallback" has been
     * replaced by "locales-mode" and "translate.chains" by the fallback languages in "locales".
     * Entries which can't be converted safely are reported to be changed manually.
     *
     * @param string $content Content of the configuration file
     * @param string $filename Name of the configuration file
     * @return string Updated content
     */
    protected function locales( string $content, string $filename ) : string
    {
        $pattern = "/^(?<indent>[ \t]*)'locales'[ \t]*=>[ \t]*explode\([ \t]*','[ \t]*,[ \t]*(?<value>.+?)[ \t]*\)[ \t]*,[ \t]*$/m";
        $content = (string) preg_replace( $pattern, "$1'locales' => $2,", $content, 1 );

        if( preg_match( "/^[ \t]*'locales'[ \t]*=>[ \t]*(\[|array\(|explode\()/m", $content ) ) {
            $this->error( "  File [$filename] contains a [locales] array, replace it by a comma separated string manually." );
        }

        // the fallback value is kept as it is, so the existing environment variable still works
        $pattern = "/^(?<indent>[ \t]*)'translate'[ \t]*=>[ \t]*\[\s*'fallback'[ \t]*=>[ \t]*(?<value>[^\n]+?)[ \t]*,\s*'chains'[ \t]*=>[ \t]*\[\s*\][ \t]*,?\s*\][ \t]*,[ \t]*$/m";
        $content = (string) preg_replace( $pattern, "$1'locales-mode' => $2,", $content, 1 );

        if( preg_match( "/^[ \t]*'translate'[ \t]*=>/m", $content ) ) {
            $this->error( "  File [$filename] contains a [translate] entry, move its [chains] to [locales], replace [fallback] by [locales-mode] and remove it manually." );
        }

        return $content;
    }


    /**
     * Updates existing CMS configuration entries.
     *
     * @return int 0 on success, 1 on failure
     */
    protected function config() : int
    {
        $filename = 'config/cms.php';

        $result = $this->patch( $filename, function( string $content ) use ( $filename ) {

            $content = str_replace( 'throttle:cms-admin', 'throttle:cms-broadcast', $content );
            $content = $this->locales( $content, $filename );

            if( preg_match( "/^[ \t]*'disks'[ \t]*=>/m", $content ) ) {
                return $content;
            }

            $pattern = "/^(?<indent>[ \t]*)'disk'[ \t]*=>[ \t]*(?<value>.+?)[ \t]*,[ \t]*$/m";

            if( !preg_match( $pattern, $content, $match ) ) {
                $this->error( "  File [$filename] contains no safely replaceable top-level [disk] entry." );
                $this->line( "  Replace it manually with [disks.public.name] and [disks.private.name/ttl]." );
                return null;
            }

            $indent = $match['indent'];
            $value = trim( $match['value'] );
            $replacement = implode( PHP_EOL, [
                "{$indent}'disks' => [",
                "{$indent}    'public' => [",
                "{$indent}        'name' => {$value},",
                "{$indent}    ],",
                "{$indent}    'private' => [",
                "{$indent}        'name' => env( 'CMS_PRIVATE_DISK', 'local' ),",
                "{$indent}        'ttl' => (int) env( 'CMS_PRIVATE_TTL', 300 ),",
                "{$indent}        'cookie' => (int) env( 'CMS_PRIVATE_COOKIE', 3600 ),",
                "{$indent}        'limit' => (int) env( 'CMS_PRIVATE_LIMIT', 1200 ),",
                "{$indent}        'sendfile' => env( 'CMS_PRIVATE_SENDFILE', '' ),",
                "{$indent}    ],",
                "{$indent}],",
            ] );

            if( ( $content = preg_replace( $pattern, $replacement, $content, 1 ) ) === null ) {
                $this->error( "  Updating file [$filename] failed!" );
            }

            return $content;
        } );

        if( $result ) {
            return $result;
        }

        $values = require base_path( $filename );

        if( !is_array( $values ) ) {
            $this->error( "  File [$filename] doesn't return a configuration array!" );
            return 1;
        }

        config( ['cms' => array_merge( (array) config( 'cms', [] ), $values )] );
        return 0;
    }


    /**
     * Creates the database if necessary
     *
     * @return int 0 on success, 1 on failure
     */
    protected function db() : int
    {
        $name = DB::name();
        $path = (string) config( "database.connections.{$name}.database", database_path( 'database.sqlite' ) );

        if( config( "database.connections.{$name}.driver" ) !== 'sqlite' || $path === ':memory:' || file_exists( $path ) )
        {
            $this->line( '  Creating database is not necessary' . PHP_EOL );
            return 0;
        }

        if( !touch( $path ) )
        {
            $this->error( sprintf( '  Creating database [%1$s] failed!' . PHP_EOL, $path ) );
            return 1;
        }

        $this->line( sprintf( '  Created database [%1$s]' . PHP_EOL, $path ) );
        return 0;
    }
}
