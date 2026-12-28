<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Commands\CheckSchema;
use Aimeos\Cms\Schema;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;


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


    public function testShared() : void
    {
        $dir = sys_get_temp_dir() . '/cms-check-' . uniqid();
        mkdir( $dir . '/views', 0777, true );
        mkdir( $dir . '/own', 0777, true );
        file_put_contents( $dir . '/views/xylophone.blade.php', '' );
        file_put_contents( $dir . '/own/marimba.blade.php', '' );
        file_put_contents( $dir . '/schema.json', json_encode( ['content' => [
            'heading' => ['fields' => ['title' => ['type' => 'string']]],
            'xylophone' => ['fields' => ['title' => ['type' => 'string']]],
            'marimba' => ['fields' => ['title' => ['type' => 'string']]],
        ]] ) );

        try
        {
            Schema::register( $dir, 'shared', prefix: false );
            View::addNamespace( 'cms', $dir . '/views' );
            View::addNamespace( 'shared', $dir . '/own' );

            $this->artisan( 'cms:schema:check', ['theme' => ['shared']] )
                ->expectsOutput( 'shared: "marimba" has no view' )
                ->doesntExpectOutputToContain( '"xylophone" has no view' )
                ->expectsOutput( 'shared: "heading" is already defined by another schema and ignored' )
                ->doesntExpectOutputToContain( '"xylophone" is already' )
                ->assertExitCode( 1 );
        }
        finally
        {
            File::deleteDirectory( $dir );
        }
    }


    public function testFile() : void
    {
        $dir = sys_get_temp_dir() . '/cms-check-' . uniqid();
        mkdir( $dir );
        file_put_contents( $dir . '/schema.json', json_encode( ['file' => [
            'taken' => ['type' => 'number'],
            'text' => ['type' => 'html'],
            'license' => ['type' => 'select'],
            'other' => ['type' => 'unknown'],
            'code' => ['type' => 'string', 'pattern' => '('],
            'source' => ['type' => 'url', 'rel' => true],
            'title' => ['type' => 'string', 'required' => true],
            'size' => ['type' => 'string'],
        ]] ) );

        try
        {
            Schema::register( $dir, 'photos', prefix: false );

            $this->artisan( 'cms:schema:check', ['theme' => ['photos']] )
                ->expectsOutput( 'photos: "file.license" has no options' )
                ->expectsOutput( 'photos: "file.other" has the unknown type "unknown"' )
                ->expectsOutput( 'photos: "file.text" has a type, option or pattern which isn\'t supported for files' )
                ->expectsOutput( 'photos: "file.code" has a type, option or pattern which isn\'t supported for files' )
                ->expectsOutput( 'photos: "file.source" has a type, option or pattern which isn\'t supported for files' )
                ->expectsOutput( 'photos: "file.title" has a type, option or pattern which isn\'t supported for files' )
                ->expectsOutput( 'photos: "size" is already defined by another schema and ignored' )
                ->doesntExpectOutputToContain( 'taken' )
                ->assertExitCode( 1 );
        }
        finally
        {
            File::deleteDirectory( $dir );
        }
    }


    public function testTypesWithoutPrefix() : void
    {
        $dir = sys_get_temp_dir() . '/cms-check-' . uniqid();
        mkdir( $dir );
        file_put_contents( $dir . '/schema.json', json_encode( [
            'types' => ['page' => ['sections' => ['main']]],
            'config' => ['shared-config' => ['fields' => ['color' => ['type' => 'color']]]],
        ] ) );

        try
        {
            Schema::register( $dir, 'shared', prefix: false );

            $this->artisan( 'cms:schema:check', ['theme' => ['shared']] )
                ->expectsOutput( 'shared: Page types require a schema registered with prefix' )
                ->assertExitCode( 1 );
        }
        finally
        {
            File::deleteDirectory( $dir );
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
