<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Commands\CheckSchema;
use Aimeos\Cms\Schema;


class CheckSchemaTest extends ThemeTestAbstract
{
    public function testErrors() : void
    {
        $dir = sys_get_temp_dir() . '/cms-check-' . uniqid();
        mkdir( $dir );
        file_put_contents( $dir . '/schema.json', json_encode( ['content' => ['promo' => ['fields' => [
            'action' => ['type' => 'hidden', 'value' => '\\App\\Missing'],
            'list' => ['type' => 'items', 'item' => ['flag' => ['type' => 'boolean']]],
            'mode' => ['type' => 'select'],
        ]]]] ) );

        try
        {
            Schema::register( $dir, 'broken' );

            $this->artisan( 'cms:schema:check', ['theme' => ['broken']] )
                ->expectsOutput( 'broken: "broken::promo.list.flag" has the unknown type "boolean"' )
                ->expectsOutput( 'broken: "broken::promo.mode" has no options' )
                ->expectsOutput( 'broken: "broken::promo" uses the action "\\App\\Missing" which doesn\'t exist' )
                ->expectsOutput( 'broken: "broken::promo" has no view' )
                ->assertExitCode( 1 );
        }
        finally
        {
            unlink( $dir . '/schema.json' );
            rmdir( $dir );
        }
    }


    public function testColors() : void
    {
        $dir = sys_get_temp_dir() . '/cms-check-' . uniqid();
        mkdir( $dir . '/public', 0777, true );
        file_put_contents( $dir . '/public/cms.css', '/* :root { --pico-color: #000; } */
            :root[data-theme="light"] { --pico-color: #222; --pico-primary: var(--pico-color); }
            @media (prefers-color-scheme: dark) { :root:not([data-theme=light]) { --pico-color: #EEEEEE; } }' );
        file_put_contents( $dir . '/schema.json', json_encode( ['config' => [
            'theme' => ['fields' => [
                '--pico-color' => ['type' => 'color', 'default' => '#111111'],
                '--pico-primary' => ['type' => 'color', 'default' => '#333333'],
            ]],
            'theme-dark' => ['fields' => [
                '--pico-color' => ['type' => 'color', 'default' => '#eee'],
            ]],
        ]] ) );

        try
        {
            Schema::register( $dir, 'colors' );

            $this->artisan( 'cms:schema:check', ['theme' => ['colors']] )
                ->expectsOutput( 'colors: "colors::theme.--pico-color" has the default "#111111" but cms.css uses "#222222"' )
                ->doesntExpectOutputToContain( '--pico-primary' )
                ->doesntExpectOutputToContain( 'theme-dark' )
                ->expectsOutput( 'No errors found' )
                ->assertExitCode( 0 );
        }
        finally
        {
            unlink( $dir . '/public/cms.css' );
            unlink( $dir . '/schema.json' );
            rmdir( $dir . '/public' );
            rmdir( $dir );
        }
    }


    public function testRegistered() : void
    {
        $this->artisan( 'cms:schema:check' )->expectsOutput( 'No errors found' )->assertExitCode( 0 );
    }


    public function testTypes() : void
    {
        $files = glob( dirname( __DIR__, 2 ) . '/admin/js/fields/*.vue' ) ?: [];
        $types = array_map( fn( $file ) => strtolower( basename( $file, '.vue' ) ), $files );

        if( empty( $types ) ) {
            $this->markTestSkipped( 'Admin sources not available' );
        }

        // the media fields are aliases of the file field (admin/js/fieldtypes.js)
        $types = array_merge( $types, ['audio', 'image', 'media', 'video'] );

        $this->assertEqualsCanonicalizing( $types, CheckSchema::TYPES );
    }
}
