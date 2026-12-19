<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Commands\InstallCore;
use Illuminate\Console\OutputStyle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;


class InstallCoreTest extends CoreTestAbstract
{
    public function testMigratesExistingDiskConfiguration() : void
    {
        $path = base_path( 'config/cms.php' );
        $backup = file_exists( $path ) ? file_get_contents( $path ) : null;
        $config = config( 'cms' );

        try
        {
            if( !is_dir( dirname( $path ) ) ) {
                mkdir( dirname( $path ), 0755, true );
            }

            file_put_contents( $path, "<?php\nreturn [\n    'disk' => env( 'CMS_DISK', 'media' ),\n];\n" );

            $command = new InstallCore();
            $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );
            $result = ( new \ReflectionMethod( $command, 'config' ) )->invoke( $command );
            $content = (string) file_get_contents( $path );

            $this->assertSame( 0, $result );
            $this->assertStringNotContainsString( "'disk' =>", $content );
            $this->assertStringContainsString( "'disks' =>", $content );
            $this->assertStringContainsString( "'name' => env( 'CMS_DISK', 'media' )", $content );
            $this->assertStringContainsString( "'ttl' => (int) env( 'CMS_PRIVATE_TTL', 300 )", $content );
            $this->assertStringContainsString( "'cookie' => (int) env( 'CMS_PRIVATE_COOKIE', 3600 )", $content );
            $this->assertStringContainsString( "'limit' => (int) env( 'CMS_PRIVATE_LIMIT', 1200 )", $content );
            $this->assertStringContainsString( "'sendfile' => env( 'CMS_PRIVATE_SENDFILE', '' )", $content );
            $this->assertSame( 'media', config( 'cms.disks.public.name' ) );
            $this->assertSame( 'local', config( 'cms.disks.private.name' ) );
            $this->assertSame( 300, config( 'cms.disks.private.ttl' ) );
            $this->assertSame( 3600, config( 'cms.disks.private.cookie' ) );
        }
        finally
        {
            config( ['cms' => $config] );

            if( $backup !== null ) {
                file_put_contents( $path, $backup );
            } else {
                @unlink( $path );
            }
        }
    }


    public function testRenamesExistingBroadcastLimiter() : void
    {
        $path = base_path( 'config/cms.php' );
        $backup = file_exists( $path ) ? file_get_contents( $path ) : null;
        $config = config( 'cms' );

        try
        {
            if( !is_dir( dirname( $path ) ) ) {
                mkdir( dirname( $path ), 0755, true );
            }

            file_put_contents( $path, "<?php\nreturn [\n"
                . "    'broadcast-middleware' => ['throttle:cms-admin'],\n"
                . "    'disks' => [],\n"
                . "];\n" );

            $command = new InstallCore();
            $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );
            $result = ( new \ReflectionMethod( $command, 'config' ) )->invoke( $command );

            $content = (string) file_get_contents( $path );

            $this->assertSame( 0, $result );
            $this->assertStringContainsString( 'throttle:cms-broadcast', $content );
            $this->assertStringNotContainsString( 'throttle:cms-admin', $content );
            $this->assertStringContainsString( "'disks' => []", $content );
        }
        finally
        {
            config( ['cms' => $config] );

            if( $backup !== null ) {
                file_put_contents( $path, $backup );
            } else {
                @unlink( $path );
            }
        }
    }


    public function testConvertsExistingLocalesConfiguration() : void
    {
        $path = base_path( 'config/cms.php' );
        $backup = file_exists( $path ) ? file_get_contents( $path ) : null;
        $config = config( 'cms' );

        try
        {
            if( !is_dir( dirname( $path ) ) ) {
                mkdir( dirname( $path ), 0755, true );
            }

            file_put_contents( $path, "<?php\nreturn [\n"
                . "    'disks' => [],\n"
                . "    'locales' => explode( ',', env( 'CMS_LOCALES', env( 'APP_LOCALE', 'en' ) ) ),\n"
                . "    'translate' => [\n"
                . "        'fallback' => env( 'CMS_TRANSLATE_FALLBACK', 'show' ),\n"
                . "        'chains' => [],\n"
                . "    ],\n"
                . "];\n" );

            $command = new InstallCore();
            $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );
            $result = ( new \ReflectionMethod( $command, 'config' ) )->invoke( $command );

            $content = (string) file_get_contents( $path );

            $this->assertSame( 0, $result );
            $this->assertStringContainsString( "    'locales' => env( 'CMS_LOCALES', env( 'APP_LOCALE', 'en' ) ),\n", $content );
            $this->assertStringContainsString( "    'locales-mode' => env( 'CMS_TRANSLATE_FALLBACK', 'show' ),\n", $content );
            $this->assertStringNotContainsString( 'explode', $content );
            $this->assertStringNotContainsString( "'translate'", $content );
            $this->assertSame( 'show', config( 'cms.locales-mode' ) );
        }
        finally
        {
            config( ['cms' => $config] );

            if( $backup !== null ) {
                file_put_contents( $path, $backup );
            } else {
                @unlink( $path );
            }
        }
    }


    public function testReportsCustomLocalesConfiguration() : void
    {
        $path = base_path( 'config/cms.php' );
        $backup = file_exists( $path ) ? file_get_contents( $path ) : null;
        $config = config( 'cms' );

        try
        {
            if( !is_dir( dirname( $path ) ) ) {
                mkdir( dirname( $path ), 0755, true );
            }

            $file = "<?php\nreturn [\n"
                . "    'disks' => [],\n"
                . "    'locales' => ['en', 'de'],\n"
                . "    'translate' => [\n"
                . "        'fallback' => 'hide',\n"
                . "        'chains' => ['lb' => ['de']],\n"
                . "    ],\n"
                . "];\n";

            file_put_contents( $path, $file );

            $output = new BufferedOutput();
            $command = new InstallCore();
            $command->setOutput( new OutputStyle( new ArrayInput( [] ), $output ) );
            ( new \ReflectionMethod( $command, 'config' ) )->invoke( $command );

            $text = $output->fetch();

            $this->assertSame( $file, file_get_contents( $path ) );
            $this->assertStringContainsString( 'contains a [locales] array', $text );
            $this->assertStringContainsString( 'contains a [translate] entry', $text );
        }
        finally
        {
            config( ['cms' => $config] );

            if( $backup !== null ) {
                file_put_contents( $path, $backup );
            } else {
                @unlink( $path );
            }
        }
    }


    public function testDbCreatesSqliteFileOnly() : void
    {
        $path = sys_get_temp_dir() . '/cms-install-' . uniqid() . '.sqlite';
        $config = config( 'database.connections' );
        $db = config( 'cms.db' );

        $command = new InstallCore();
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );
        $method = new \ReflectionMethod( $command, 'db' );

        try
        {
            config( ['cms.db' => 'cmstest', 'database.connections.cmstest' => ['driver' => 'mysql', 'database' => $path]] );
            $this->assertSame( 0, $method->invoke( $command ) );
            $this->assertFileDoesNotExist( $path );

            config( ['database.connections.cmstest' => ['driver' => 'sqlite', 'database' => $path]] );
            $this->assertSame( 0, $method->invoke( $command ) );
            $this->assertFileExists( $path );
        }
        finally
        {
            config( ['cms.db' => $db, 'database.connections' => $config] );
            @unlink( $path );
        }
    }
}
