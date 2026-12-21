<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Permission;
use Aimeos\Cms\Tenancy;
use Aimeos\Cms\Facades\Files;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Jobs\DeleteFilePaths;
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
        $file = ( new File() )->forceFill( ['id' => ( new File() )->newUniqueId(), 'disk' => 'public', 'kbytes' => 0] );
        $other = ( new File() )->forceFill( ['id' => ( new File() )->newUniqueId(), 'disk' => 'public'] );
        $disk = Storage::disk( 'sizes-public' );

        $this->assertFalse( $file->measure() );

        // files of all versions in the directory are counted, the ones of other files aren't
        $disk->put( $file->dir() . '/photo.jpg', str_repeat( 'x', 1500 ) );
        $disk->put( $file->dir() . '/photo_480_abcd.webp', str_repeat( 'x', 600 ) );
        $disk->put( $other->dir() . '/other.jpg', str_repeat( 'x', 5000 ) );

        $this->assertTrue( $file->measure() );
        $this->assertSame( 3, $file->kbytes );
    }


    public function testMeasureUpperCase(): void
    {
        $id = ( new File() )->newUniqueId();
        $file = ( new File() )->forceFill( ['id' => strtoupper( $id ), 'disk' => 'public', 'kbytes' => 0] );
        $disk = Storage::disk( 'sizes-public' );

        // SQL Server returns upper case UUIDs, files added before are stored in the lower case directory
        $disk->put( 'cms/test/' . $id . '/photo.jpg', str_repeat( 'x', 1500 ) );
        $disk->put( 'cms/test/' . strtoupper( $id ) . '/photo_480.webp', str_repeat( 'x', 1500 ) );

        $this->assertTrue( $file->measure() );
        $this->assertSame( 3, $file->kbytes );
    }


    public function testAdd(): void
    {
        $file = $this->file();

        $this->assertGreaterThan( 0, $file->kbytes );
        $this->assertSame( $this->stored( $file ), $file->kbytes );
        $this->assertObjectNotHasProperty( 'kbytes', $file->latest?->data ?? new \stdClass );
    }


    public function testSave(): void
    {
        $file = $this->file();

        // saving metadata only doesn't change the size
        $saved = Permission::system( fn() => Files::save( $file->id, ['name' => 'Renamed'] ) );
        $this->assertSame( $file->kbytes, $saved->kbytes );

        $saved = Permission::system( fn() => Files::save( $file->id, [], upload:
            UploadedFile::fake()->createWithContent( 'doc.pdf', '%PDF-1.4 ' . str_repeat( 'x', 2100 ) ) ) );

        // the files of the previous version are kept until it's pruned
        $this->assertSame( $this->stored( $file ), $saved->kbytes );
        $this->assertSame( $saved->kbytes, File::findOrFail( $file->id )->kbytes );
        $this->assertGreaterThan( $file->kbytes, $saved->kbytes );
    }


    public function testDeletePaths(): void
    {
        $file = $this->file();
        $path = $file->dir() . '/unused.jpg';

        Storage::disk( 'sizes-public' )->put( $path, str_repeat( 'x', 3000 ) );
        File::whereKey( $file->id )->toBase()->update( ['kbytes' => $file->kbytes + 3] );

        ( new DeleteFilePaths( 'test', [$path] ) )->handle();
        $this->assertSame( $file->kbytes, File::findOrFail( $file->id )->kbytes );
    }


    public function testDeletePathsMeasuresOnlyTheirFiles(): void
    {
        $file = $this->file();
        $other = $this->file();
        $path = $file->dir() . '/unused.jpg';

        Storage::disk( 'sizes-public' )->put( $path, str_repeat( 'x', 3000 ) );
        File::whereKey( $file->id )->toBase()->update( ['kbytes' => $file->kbytes + 3] );
        File::whereKey( $other->id )->toBase()->update( ['kbytes' => $other->kbytes + 3] );

        // the used path of the other file is kept and its size isn't measured again
        ( new DeleteFilePaths( 'test', [$path, $other->path] ) )->handle();
        $this->assertFalse( Storage::disk( 'sizes-public' )->exists( $path ) );
        $this->assertTrue( Storage::disk( 'sizes-public' )->exists( $other->path ) );
        $this->assertSame( $file->kbytes, File::findOrFail( $file->id )->kbytes );
        $this->assertSame( $other->kbytes + 3, File::findOrFail( $other->id )->kbytes );
    }


    public function testPreviewsCommand(): void
    {
        $file = $this->file();

        config( ['cms.image.preview-sizes' => [['width' => 480], ['width' => 720]]] );
        $this->artisan( 'cms:previews', ['--tenant' => 'test'] )->assertExitCode( 0 );

        $this->assertSame( $this->stored( $file ), File::findOrFail( $file->id )->kbytes );
    }


    public function testSizesCommand(): void
    {
        $file = $this->file();

        // sizes of files stored before upgrading are unknown
        File::whereKey( $file->id )->toBase()->update( ['kbytes' => 0] );
        // files saved before the command started use the listing of the tenant
        $this->travel( 1 )->seconds();

        $this->artisan( 'cms:sizes', ['--tenant' => 'test'] )
            ->expectsOutput( 'Tenant "test": 1 file(s) updated' )
            ->assertExitCode( 0 );

        $this->assertSame( $file->kbytes, File::findOrFail( $file->id )->kbytes );

        // files saved while the command runs list their directories again, nothing changes if the sizes are up to date
        File::whereKey( $file->id )->touch();
        $this->travelBack();

        $this->artisan( 'cms:sizes', ['--tenant' => 'test'] )
            ->expectsOutput( 'Tenant "test": 0 file(s) updated' )
            ->assertExitCode( 0 );
    }


    public function testUsage(): void
    {
        $usage = File::usage();
        $file = $this->file();

        $this->assertGreaterThan( 0, $file->kbytes );
        $this->assertSame( $usage + $file->kbytes, File::usage() );

        // trashed files still use storage
        $file->delete();
        $this->assertSame( $usage + $file->kbytes, File::usage() );

        // other tenants aren't counted
        Tenancy::run( 'other', fn() => $this->assertSame( 0, File::usage() ) );
    }


    /**
     * Adds and publishes an image with its previews.
     */
    protected function file(): File
    {
        $file = Permission::system( fn() => Files::add( UploadedFile::fake()->image( 'photo.jpg', 1200, 600 ) ) );
        Permission::system( fn() => Files::publish( $file->id ) );

        return File::findOrFail( $file->id );
    }


    /**
     * Returns the KiB of the files stored in the directory of the file.
     */
    protected function stored( File $file ): int
    {
        $disk = Storage::disk( 'sizes-public' );
        return (int) ceil( array_sum( array_map( fn( $path ) => $disk->size( $path ), $disk->allFiles( $file->dir() ) ) ) / 1024 );
    }
}
