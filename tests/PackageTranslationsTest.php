<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;


class PackageTranslationsTest extends \Orchestra\Testbench\TestCase
{
    use ChecksTranslations;


    /**
     * Checks the language files of the packages, keys of their dependencies are shared
     */
    public function testTranslations() : void
    {
        $root = dirname( __DIR__ );
        $packages = [];

        foreach( glob( $root . '/*/composer.json' ) ?: [] as $file )
        {
            $json = (array) json_decode( (string) file_get_contents( $file ), true );
            $packages[$json['name'] ?? ''] = ['dir' => dirname( $file ), 'require' => array_keys( $json['require'] ?? [] )];
        }

        $deps = function( string $name, array $seen = [] ) use ( &$deps, $packages ) : array {
            foreach( $packages[$name]['require'] ?? [] as $dep )
            {
                if( isset( $packages[$dep] ) && !isset( $seen[$dep] ) ) {
                    $seen = $deps( $dep, $seen + [$dep => $packages[$dep]['dir'] . '/lang'] );
                }
            }

            return $seen;
        };

        $count = 0;

        foreach( $packages as $name => $package )
        {
            if( $package['dir'] === $root . '/theme' || !is_dir( $package['dir'] . '/lang' ) ) {
                continue; // theme package is tested by its own test
            }

            $sources = array_filter( [$package['dir'] . '/src', $package['dir'] . '/views', $package['dir'] . '/resources/views'], 'is_dir' );
            $this->assertTranslations( $package['dir'] . '/lang', $sources, $this->sharedKeys( ...array_values( $deps( $name ) ) ) );
            $count++;
        }

        $this->assertGreaterThan( 0, $count );
    }
}
