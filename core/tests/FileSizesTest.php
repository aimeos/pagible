<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Permission;
use Aimeos\Cms\Facades\Files;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\Version;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;


class FileSizesTest extends CoreTestAbstract
{
    use CmsWithMigrations;
    use \Illuminate\Foundation\Testing\RefreshDatabase;


    protected function setUp(): void
    {
        parent::setUp();

        config( [
            'cms.disks.public.name' => 'sizes-public',
            'cms.image.preview-sizes' => [['width' => 480], ['width' => 960]],
        ] );
        Storage::fake( 'sizes-public' );
    }


    protected function tearDown(): void
    {
        config( [
            'cms.disks.public.name' => 'public',
            'cms.image.preview-sizes' => [
                ['width' => 480, 'height' => 270],
                ['width' => 720, 'height' => 405],
                ['width' => 960, 'height' => 540],
                ['width' => 1920, 'height' => 1080],
            ],
        ] );

        parent::tearDown();
    }


    public function testMeasure(): void
    {
        $file = ( new File() )->forceFill( ['id' => ( new File() )->newUniqueId(), 'disk' => 'public'] );
        $disk = Storage::disk( 'sizes-public' );
        $path = $file->dir() . '/photo.jpg';
        $preview = $file->dir() . '/photo_480_abcd.webp';

        $disk->put( $path, str_repeat( 'x', 1500 ) );
        $disk->put( $preview, str_repeat( 'x', 600 ) );

        // the file itself as preview counts once and remote files aren't counted
        $file->path = $path;
        $file->previews = [480 => $preview, 960 => $path, 1920 => 'https://example.com/photo.jpg'];
        $known = [];

        $this->assertSame( 3, $file->measure( $known ) );
        $this->assertSame( 3, $file->kbytes );
        $this->assertSame( [$path => 1500, $preview => 600], $known );

        // known sizes aren't requested from the storage again
        $disk->delete( [$path, $preview] );
        $this->assertSame( 3, $file->measure( $known ) );

        $file->path = 'https://example.com/photo.jpg';
        $file->previews = [];
        $this->assertSame( 0, $file->measure() );
    }


    public function testAdd(): void
    {
        $file = $this->file();

        $this->assertGreaterThan( 0, $file->kbytes );
        $this->assertSame( $this->stored( $file->path, $file->previews ), $file->kbytes );
        $this->assertSame( $file->kbytes, $file->latest?->data->kbytes );
    }


    public function testSaveMetadataKeepsSize(): void
    {
        $file = $this->file();
        $saved = Permission::system( fn() => Files::save( $file->id, ['name' => 'Renamed'] ) );

        $this->assertSame( $file->kbytes, $saved->latest?->data->kbytes );
    }


    public function testSaveUpload(): void
    {
        $file = $this->file();
        $saved = Permission::system( fn() => Files::save( $file->id, [], upload:
            UploadedFile::fake()->createWithContent( 'doc.pdf', '%PDF-1.4 ' . str_repeat( 'x', 2100 ) ) ) );

        $this->assertSame( 3, $saved->latest?->data->kbytes );
        // the live file is changed by publishing
        $this->assertSame( $file->kbytes, File::findOrFail( $file->id )->kbytes );

        Permission::system( fn() => Files::publish( $file->id ) );
        $this->assertSame( 3, File::findOrFail( $file->id )->kbytes );
    }


    public function testSavePreview(): void
    {
        $file = $this->file();
        $saved = Permission::system( fn() => Files::save( $file->id, [], preview:
            UploadedFile::fake()->image( 'preview.jpg', 300, 200 ) ) );
        $data = $saved->latest?->data;

        $this->assertNotEquals( (array) $file->previews, (array) $data->previews );
        $this->assertSame( $this->stored( $data->path, $data->previews ), $data->kbytes );
    }


    public function testSaveClearPreviews(): void
    {
        $file = $this->file();
        $saved = Permission::system( fn() => Files::save( $file->id, [], preview: false ) );

        $this->assertSame( $this->stored( $file->path, [] ), $saved->latest?->data->kbytes );
    }


    public function testPreviewsCommand(): void
    {
        $file = $this->file();

        config( ['cms.image.preview-sizes' => [['width' => 480], ['width' => 720]]] );
        $this->artisan( 'cms:previews', ['--tenant' => 'test'] )->assertExitCode( 0 );

        $file = File::findOrFail( $file->id );

        $this->assertSame( $this->stored( $file->path, $file->previews ), $file->kbytes );
        $this->assertSame( $file->kbytes, Version::findOrFail( $file->latest_id )->data->kbytes );
    }


    public function testSizesCommand(): void
    {
        $file = $this->file();
        Permission::system( fn() => Files::save( $file->id, [], upload:
            UploadedFile::fake()->createWithContent( 'doc.pdf', '%PDF-1.4 ' . str_repeat( 'x', 2100 ) ) ) );

        // sizes of files stored before upgrading are unknown
        File::whereKey( $file->id )->toBase()->update( ['kbytes' => 0] );

        foreach( Version::where( 'versionable_id', $file->id )->get() as $version )
        {
            $data = $version->data;
            unset( $data->kbytes );
            Version::whereKey( $version->id )->toBase()->update( ['data' => json_encode( $data )] );
        }

        $this->artisan( 'cms:sizes', ['--tenant' => 'test'] )
            ->expectsOutput( 'Tenant "test": 1 file(s) updated, 0 failed' )
            ->assertExitCode( 0 );

        $versions = Version::where( 'versionable_id', $file->id )->orderBy( 'id' )->get();

        $this->assertSame( $file->kbytes, File::findOrFail( $file->id )->kbytes );
        $this->assertSame( [$file->kbytes, 3], $versions->map( fn( $version ) => $version->data->kbytes )->all() );

        // nothing changes if the sizes are up to date
        $this->artisan( 'cms:sizes', ['--id' => [$file->id]] )
            ->expectsOutput( 'Tenant "test": 0 file(s) updated, 0 failed' )
            ->assertExitCode( 0 );
    }


    public function testSizesCommandMissingFile(): void
    {
        $file = $this->file();
        Storage::disk( 'sizes-public' )->delete( $file->path );

        $this->artisan( 'cms:sizes', ['--tenant' => 'test'] )
            ->expectsOutput( 'Tenant "test": 0 file(s) updated, 1 failed' )
            ->assertExitCode( 1 );
    }


    /**
     * Adds and publishes an image with its previews.
     */
    protected function file(): File
    {
        $file = Permission::system( fn() => Files::add( UploadedFile::fake()->image( 'photo.jpg', 1200, 600 ) ) );
        return Permission::system( fn() => Files::publish( $file->id ) );
    }


    /**
     * Returns the KiB of the stored file and its previews.
     *
     * @param string|null $path Path of the file
     * @param mixed $previews Previews as width/path pairs
     */
    protected function stored( ?string $path, mixed $previews ): int
    {
        $disk = Storage::disk( 'sizes-public' );
        $paths = array_unique( array_filter( [$path, ...array_values( (array) $previews )] ) );

        return (int) ceil( array_sum( array_map( fn( $path ) => $disk->size( $path ), $paths ) ) / 1024 );
    }
}
