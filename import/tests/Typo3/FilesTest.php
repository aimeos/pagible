<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests\Typo3;

use Aimeos\Cms\Import\Files;
use Aimeos\Cms\Import\Typo3;
use Aimeos\Cms\Models\File;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;


/**
 * Tests the import of the TYPO3 files and file references.
 */
class FilesTest extends TestAbstract
{
    public function testFilesCropImagesAndDescribeFilesPerLanguage(): void
    {
        $calls = [];
        $files = new Typo3\Files( $this->reader(), 'https://t3.org', function( string $mime, string $name, string $path, array $options ) use ( &$calls ) {
            $calls[] = [$name, $path, $options];
            return 'file-' . count( $calls );
        }, fn( string $path ) => 'url:' . $path, null, '', new Typo3\Languages( [1 => ['lang' => 'de', 'domain' => '']], [] ), 'en' );

        $png = (object) ['uid' => 1, 'identifier' => '/a.png', 'name' => 'a.png', 'extension' => 'png', 'mime_type' => 'image/png'];
        $svg = (object) ['uid' => 2, 'identifier' => '/b.svg', 'name' => 'b.svg', 'extension' => 'svg', 'mime_type' => 'image/svg+xml'];
        $crop = json_encode( ['default' => ['cropArea' => ['x' => 0.1, 'y' => 0, 'width' => 0.5, 'height' => 1]]] );
        $full = json_encode( ['default' => ['cropArea' => ['x' => 0, 'y' => 0, 'width' => 1, 'height' => 1]]] );

        $this->assertSame( ['x' => 0.1, 'y' => 0.0, 'width' => 0.5, 'height' => 1.0], Typo3\Crop::area( (object) ['crop' => $crop] ) );
        $this->assertNull( Typo3\Crop::area( (object) ['crop' => $full] ) );
        $this->assertNull( Typo3\Crop::area( (object) ['crop' => '{"default":{"cropArea":{"x":2,"y":0,"width":1,"height":1}}}'] ) );
        $this->assertNull( Typo3\Crop::area( (object) ['crop' => ''] ) );
        $this->assertSame( ['x' => 0.25, 'y' => 0.5, 'width' => 0.75, 'height' => 0.5], Typo3\Crop::area( (object) ['crop' => '{"default":{"cropArea":{"x":0.25,"y":0.5,"width":0.8,"height":0.6}}}'] ) );
        $this->assertNull( Typo3\Crop::area( (object) ['crop' => '{"default":{"cropArea":{"x":1,"y":0,"width":0.5,"height":1}}}'] ) );

        $files->reference( (object) ['sys_file' => $png, 'crop' => $crop, 'alternative' => 'Bild', 'sys_language_uid' => 1] );
        $files->reference( (object) ['sys_file' => $png, 'crop' => $full, 'description' => '<p>Caption</p>'] );
        // vector images can't be cropped
        $files->reference( (object) ['sys_file' => $svg, 'crop' => $crop] );

        $this->assertSame( [
            ['a.png', 'https://t3.org/a.png#crop=0.1,0,0.5,1', ['description' => ['de' => 'Bild'], 'crop' => ['x' => 0.1, 'y' => 0.0, 'width' => 0.5, 'height' => 1.0]]],
            ['a.png', 'https://t3.org/a.png', ['description' => ['en' => 'Caption']]],
            ['b.svg', 'https://t3.org/b.svg', []],
        ], $calls );
        // cropped images are separate files
        $this->assertSame( ['https://t3.org/a.png#crop=0.1,0,0.5,1'], $files->paths( [(object) ['sys_file' => $png, 'crop' => $crop]] ) );
    }


    public function testFilesResolvesReferencesAndUrls(): void
    {
        $calls = [];
        $calls = $lookups = [];
        $logo = (object) ['uid' => 1, 'identifier' => '/user_upload/Ä b.svg', 'name' => 'Logo.svg', 'extension' => 'svg', 'mime_type' => 'text/plain'];
        $pdf = (object) ['uid' => 2, 'identifier' => 'docs/a.pdf', 'name' => 'a.pdf', 'extension' => 'pdf', 'mime_type' => 'application/pdf'];
        $files = new Typo3\Files( $this->reader( ['filesByIdentifier' => function( array $identifiers ) use ( $logo, &$lookups ) {
            $lookups[] = $identifiers;
            return $this->rows( ['/user_upload/Ä b.svg' => $logo] )->only( $identifiers );
        }] ), 'https://t3.org', function( string $mime, string $name, string $path ) use ( &$calls ) {
            $calls[] = [$mime, $name, $path];
            return 'file-' . count( $calls );
        }, fn( string $path ) => 'url:' . $path );

        $this->assertSame( ['id' => 'file-1', 'url' => 'url:https://t3.org/user_upload/%C3%84%20b.svg'], $files->html( 'https://old.org/fileadmin/user_upload/%C3%84%20b.svg' ) );
        $this->assertSame( 'file-2', $files->reference( (object) ['uid_local' => 2, 'title' => 'Title', 'alternative' => 'Alt', 'sys_file' => $pdf] ) );
        $this->assertSame( 'file-3', $files->reference( (object) ['uid_local' => 2, 'title' => '', 'alternative' => 'Alt', 'sys_file' => $pdf] ) );
        $this->assertNull( $files->reference( (object) ['uid_local' => 3, 'sys_file' => null] ) );

        // the files of the identifiers are only looked up once
        $this->assertSame( ['id' => 'file-4', 'url' => 'url:https://t3.org/user_upload/%C3%84%20b.svg'], $files->html( 'https://old.org/fileadmin/user_upload/%C3%84%20b.svg' ) );
        $this->assertSame( [['/user_upload/%C3%84%20b.svg', '/user_upload/Ä b.svg']], $lookups );
        $this->assertNull( $files->html( 'javascript:fileadmin/a.pdf' ) );
        // files in the legacy uploads folder have no sys_file record but are imported too
        $this->assertSame( ['id' => 'file-5', 'url' => 'url:https://t3.org/uploads/a.pdf'], $files->html( 'https://old.org/uploads/a.pdf' ) );

        $this->assertSame( [
            ['image/svg+xml', 'Logo.svg', 'https://t3.org/user_upload/%C3%84%20b.svg'],
            ['application/pdf', 'Title', 'https://t3.org/docs/a.pdf'],
            // the alternative text is the description of the file, not its name
            ['application/pdf', 'a.pdf', 'https://t3.org/docs/a.pdf'],
            ['image/svg+xml', 'Logo.svg', 'https://t3.org/user_upload/%C3%84%20b.svg'],
            ['application/pdf', 'a.pdf', 'https://t3.org/uploads/a.pdf'],
        ], $calls );
    }


    public function testFilesKeepsUrlsOfOtherHosts(): void
    {
        $files = new Typo3\Files( $this->reader( ['filesByIdentifier' => fn() => Collection::make()] ), 'https://cdn.t3.org/fileadmin',
            fn() => 'id', fn( string $path ) => 'url:' . $path, null, '', null, '', ['example.com', 'example.de'] );

        // URLs of the site, the base URL and relative ones are TYPO3 files, also with "www." or another port
        $this->assertTrue( $files->isLocal( '/fileadmin/a.png' ) );
        $this->assertTrue( $files->isLocal( 'https://www.example.com:8080/fileadmin/a.png' ) );
        $this->assertTrue( $files->isLocal( '//example.de/fileadmin/a.png' ) );
        $this->assertTrue( $files->isLocal( 'https://cdn.t3.org/fileadmin/a.png' ) );
        $this->assertFalse( $files->isLocal( 'https://partner.example/fileadmin/logo.png' ) );
        // backslashes are slashes in URLs for browsers
        $this->assertFalse( $files->isLocal( 'https:\\\\partner.example/fileadmin/logo.png' ) );
        $this->assertFalse( $files->isLocal( '\\\\partner.example/fileadmin/logo.png' ) );
        $this->assertFalse( $files->isLocal( '/\\partner.example/fileadmin/logo.png' ) );
        $this->assertTrue( $files->isLocal( 'https:\\\\www.example.com\\fileadmin\\a.png' ) );
        // one or more than two slashes after the scheme are followed by the host name for browsers too
        $this->assertFalse( $files->isLocal( 'https:/partner.example/fileadmin/logo.png' ) );
        $this->assertFalse( $files->isLocal( 'HTTP:///partner.example/fileadmin/logo.png' ) );
        $this->assertFalse( $files->isLocal( 'https:\\/partner.example/fileadmin/logo.png' ) );
        $this->assertTrue( $files->isLocal( 'https:/www.example.com/fileadmin/a.png' ) );

        $this->assertSame( ['id' => 'id', 'url' => 'url:https://cdn.t3.org/fileadmin/a.png'], $files->html( 'https://example.com/fileadmin/a.png' ) );
        $this->assertNull( $files->html( 'https://partner.example/fileadmin/logo.png' ) );
        $this->assertSame( ['https://cdn.t3.org/fileadmin/a.png'], $files->paths( [], ['<img src="https://partner.example/fileadmin/logo.png"><img src="/fileadmin/a.png">'] ) );

        // external images and links are kept unchanged instead of being removed
        $links = new Typo3\Links( $files->html( ... ), fn() => null, null, $files->pattern(), null, null, $files->isLocal( ... ) );
        $html = '<img src="https://partner.example/fileadmin/logo.png" alt="Logo"><a href="https://partner.example/uploads/a.pdf">PDF</a>';

        $this->assertSame( $html, $links->rewrite( $html )['html'] );

        // without site hosts, all http(s) URLs are TYPO3 files
        $files = new Typo3\Files( $this->reader( ['filesByIdentifier' => fn() => Collection::make()] ), 'https://t3.org', fn() => 'id', fn( string $path ) => 'url:' . $path );
        $this->assertTrue( $files->isLocal( 'https://partner.example/fileadmin/logo.png' ) );
    }


    public function testFilesKeepsUrlsWithOtherSchemes(): void
    {
        $files = new Typo3\Files( $this->reader( ['filesByIdentifier' => fn() => Collection::make()] ), 'https://t3.org', fn() => 'id', fn( string $path ) => 'url:' . $path );

        $this->assertFalse( $files->isLocal( 'ftp://partner.example/fileadmin/doc.pdf' ) );
        $this->assertFalse( $files->isLocal( 'file:///fileadmin/doc.pdf' ) );
        $this->assertTrue( $files->isLocal( 'fileadmin/a:b.pdf' ) );

        // links with other schemes aren't removed
        $links = new Typo3\Links( $files->html( ... ), fn() => null, null, $files->pattern(), null, null, $files->isLocal( ... ) );
        $html = '<a href="ftp://partner.example/fileadmin/doc.pdf">doc</a>';

        $this->assertSame( $html, $links->rewrite( $html )['html'] );
    }


    public function testFilesSkipsUnavailableStorages(): void
    {
        $calls = [];
        $files = new Typo3\Files( $this->reader( ['storageConfigs' => fn() => [1 => 'fileadmin', 2 => null]] ), 'https://t3.org/fileadmin', function( string $mime, string $name, string $path ) use ( &$calls ) {
            $calls[] = $path;
            return 'id';
        }, fn( string $path ) => 'url:' . $path );

        $local = (object) ['uid' => 1, 'identifier' => '/a.png', 'name' => 'a.png', 'extension' => 'png', 'storage' => 1];
        $remote = (object) ['uid' => 2, 'identifier' => '/a.png', 'name' => 'a.png', 'extension' => 'png', 'storage' => 2];

        // files of storages with other drivers or absolute paths aren't fetched from the wrong fileadmin URL
        $this->assertSame( 'id', $files->reference( (object) ['sys_file' => $local] ) );
        $this->assertNull( $files->reference( (object) ['sys_file' => $remote] ) );
        $this->assertNull( $files->file( $remote ) );
        $this->assertNull( $files->source( (object) ['sys_file' => $remote] ) );
        $this->assertNull( $files->publicPath( (object) ['sys_file' => $remote] ) );
        $this->assertSame( '/fileadmin/a.png', $files->publicPath( (object) ['sys_file' => $local] ) );
        $this->assertSame( ['https://t3.org/fileadmin/a.png'], $files->paths( [(object) ['sys_file' => $local], (object) ['sys_file' => $remote]] ) );
        $this->assertSame( ['https://t3.org/fileadmin/a.png'], $calls );
    }


    public function testFilesSkipsStoragesWithParentPaths(): void
    {
        $calls = [];
        $storages = [1 => 'fileadmin', 2 => '../../etc', 3 => 'files\\..\\..', 4 => 'a..b'];
        $files = new Typo3\Files( $this->reader( ['storageConfigs' => fn() => $storages] ), 'https://t3.org/fileadmin', function( string $mime, string $name, string $path ) use ( &$calls ) {
            $calls[] = $path;
            return 'id';
        }, fn( string $path ) => 'url:' . $path );

        $file = fn( int $storage ) => (object) ['sys_file' => (object) ['uid' => $storage, 'identifier' => '/a.png', 'name' => 'a.png', 'extension' => 'png', 'storage' => $storage]];

        // relative base paths containing ".." could be outside of the TYPO3 installation like identifiers containing ".."
        $this->assertNull( $files->reference( $file( 2 ) ) );
        $this->assertNull( $files->source( $file( 2 ) ) );
        $this->assertNull( $files->publicPath( $file( 3 ) ) );
        $this->assertNull( $files->online( $file( 3 ) ) );
        $this->assertSame( '/a..b/a.png', $files->publicPath( $file( 4 ) ) );
        $this->assertSame( 'id', $files->reference( $file( 1 ) ) );
        $this->assertSame( ['https://t3.org/fileadmin/a.png'], $calls );
    }


    public function testFilesOfLegacyStorageAreInPublicDirectory(): void
    {
        $calls = [];
        $files = new Typo3\Files( $this->reader( ['storageConfigs' => fn() => [1 => 'fileadmin']] ), 'https://t3.org/fileadmin', function( string $mime, string $name, string $path ) use ( &$calls ) {
            $calls[] = $path;
            return 'id';
        }, fn( string $path ) => 'url:' . $path, function( string $path ) use ( &$calls ) {
            return in_array( $path, $calls, true ) ? 'id' : null;
        } );

        $legacy = (object) ['uid' => 1, 'identifier' => '/uploads/pics/a.jpg', 'name' => 'a.jpg', 'extension' => 'jpg', 'storage' => 0];
        $other = (object) ['uid' => 2, 'identifier' => '/a.jpg', 'name' => 'a.jpg', 'extension' => 'jpg', 'storage' => 1];

        // the identifiers of the storage 0 are relative to the public directory like the "uploads/" URLs
        $this->assertSame( '/uploads/pics/a.jpg', $files->publicPath( (object) ['sys_file' => $legacy] ) );
        $this->assertSame( '/fileadmin/a.jpg', $files->publicPath( (object) ['sys_file' => $other] ) );
        $this->assertSame( 'https://t3.org/uploads/pics/a.jpg', $files->source( (object) ['sys_file' => $legacy] ) );
        $this->assertSame( ['id' => 'id', 'url' => 'url:https://t3.org/uploads/pics/a.jpg'], $files->file( $legacy ) );
        $this->assertSame( ['id' => 'id', 'url' => 'url:https://t3.org/uploads/pics/a.jpg'], $files->html( '/uploads/pics/a.jpg' ) );
        $this->assertSame( ['https://t3.org/uploads/pics/a.jpg'], $calls );
    }


    public function testFilesLimitsCachedIdentifiers(): void
    {
        $lookups = [];
        $files = new class( $this->reader( ['filesByIdentifier' => function( array $identifiers ) use ( &$lookups ) {
            $lookups[] = $identifiers;
            return Collection::make();
        }] ), 'https://t3.org', fn() => 'id', fn( string $path ) => 'url:' . $path ) extends Typo3\Files {
            protected const CACHE_SIZE = 2;
        };

        foreach( ['a', 'b', 'c', 'c', 'b', 'a', 'a%20b', 'b'] as $name ) {
            $files->html( "/fileadmin/{$name}.png" );
        }

        // only the last identifiers are kept but the ones just looked up are always kept
        $this->assertSame( [['/a.png'], ['/b.png'], ['/c.png'], ['/b.png'], ['/a.png'], ['/a%20b.png', '/a b.png'], ['/b.png']], $lookups );
    }


    public function testFilesKeepsFetchedRecordsOfStoragesInCache(): void
    {
        $lookups = [];
        $pdf = (object) ['uid' => 1, 'identifier' => '/a.pdf', 'name' => 'a.pdf', 'extension' => 'pdf', 'mime_type' => 'application/pdf', 'storage' => 1];
        $files = new class( $this->reader( ['filesByIdentifier' => function( array $identifiers ) use ( $pdf, &$lookups ) {
            $lookups[] = $identifiers;
            return $this->rows( ['1:/a.pdf' => $pdf, '/a.pdf' => $pdf] )->only( [...$identifiers, ...array_map( fn( $id ) => '1:' . $id, $identifiers )] );
        }] ), 'https://t3.org', fn() => 'id', fn( string $path ) => 'url:' . $path ) extends Typo3\Files {
            protected const CACHE_SIZE = 2;
        };

        $files->html( '/fileadmin/b.png' );
        $this->assertSame( $pdf, $files->byIdentifier( 1, '/a.pdf' ) );
        $this->assertSame( ['id' => 'id', 'url' => 'url:https://t3.org/a.pdf'], $files->html( '/fileadmin/a.pdf' ) );

        // the record by identifier isn't evicted by the one by "<storage>:<identifier>" fetched together
        $this->assertSame( [['/b.png'], ['/a.pdf']], $lookups );
    }


    public function testFilesUsesKnownFilesAndReturnsPaths(): void
    {
        $lookups = $calls = [];
        $known = ['https://t3.org/a.png' => 'known-a', 'https://t3.org/b.png' => 'known-b'];
        $files = new Typo3\Files( $this->reader( ['filesByIdentifier' => function( array $identifiers ) use ( &$lookups ) {
            $lookups[] = $identifiers;
            return Collection::make();
        }] ), 'https://t3.org', function( string $mime, string $name, string $path ) use ( &$calls ) {
            $calls[] = $path;
            return 'new';
        }, fn( string $path ) => $path === 'https://t3.org/b.png' ? null : 'url:' . $path, fn( string $path ) => $known[$path] ?? null );

        // known files are neither looked up nor created again if their URL is available
        $this->assertSame( ['id' => 'known-a', 'url' => 'url:https://t3.org/a.png'], $files->html( '/fileadmin/a.png' ) );
        $this->assertNull( $files->html( '/fileadmin/b.png' ) );
        $this->assertSame( ['id' => 'new', 'url' => 'url:https://t3.org/c.png'], $files->html( '/fileadmin/c.png' ) );
        $this->assertSame( [['/b.png'], ['/c.png']], $lookups );
        $this->assertSame( ['https://t3.org/b.png', 'https://t3.org/c.png'], $calls );

        $refs = [
            (object) ['sys_file' => (object) ['identifier' => '/user_upload/a.png']],
            (object) ['sys_file' => null],
            (object) ['sys_file' => (object) ['identifier' => '/user_upload/a.png']],
        ];
        $texts = [
            '<img src="/fileadmin/x.png" srcset="/fileadmin/y.png 2x, /fileadmin/z.png 3x"><a href=https://old.org/fileadmin/doc.pdf?v=1>Doc</a>',
            null,
            '<a href="/other/x.png">Other</a><a href="javascript:fileadmin/a.pdf">Script</a>',
            // commas only separate the srcset candidates after the URLs like in browsers and Links
            '<img srcset="/fileadmin/v.png,, /fileadmin/w.png 2x,/fileadmin/s,1.png 3x"><img src="/fileadmin/a,b.png">',
        ];

        $this->assertSame( [
            'https://t3.org/user_upload/a.png', 'https://t3.org/x.png', 'https://t3.org/y.png', 'https://t3.org/z.png', 'https://t3.org/doc.pdf',
            'https://t3.org/v.png', 'https://t3.org/w.png', 'https://t3.org/s,1.png', 'https://t3.org/a,b.png',
        ], $files->paths( $refs, $texts ) );

        // without base URL, the URLs of other hosts are used without query string
        $files = new Typo3\Files( $this->reader(), '', fn() => '', fn() => null );
        $this->assertSame( ['user_upload/a.png', 'x.png', 'y.png', 'z.png', 'https://old.org/fileadmin/doc.pdf'], $files->paths( $refs, [$texts[0], '<img src="fileadmin/x.png">'] ) );
    }


    public function testFilesOnlineMediaRejectsParentPaths(): void
    {
        $path = sys_get_temp_dir() . '/t3online-' . uniqid();
        @mkdir( $path . '/inst/public/fileadmin', 0777, true );
        file_put_contents( $path . '/inst/public/fileadmin/a.youtube', 'abc123' );
        file_put_contents( $path . '/secret.youtube', 'leak42' );

        $create = fn( string $mime, string $name, string $path ) => 'id';
        $video = fn( int $uid, string $identifier ) => (object) ['sys_file' => (object) [
            'uid' => $uid, 'identifier' => $identifier, 'name' => 'a.youtube', 'extension' => 'youtube', 'mime_type' => 'video/youtube'
        ]];

        // the source path of the base directory and the local files of the TYPO3 installation
        $source = new Typo3\Files( $this->reader(), $path . '/inst/public/fileadmin', $create, fn( string $path ) => $path );
        $local = new Typo3\Files( $this->reader(), '', $create, fn( string $path ) => $path, null, $path . '/inst' );

        try
        {
            $this->assertSame( 'https://www.youtube.com/watch?v=abc123', $source->online( $video( 1, '/a.youtube' ) ) );
            $this->assertSame( 'https://www.youtube.com/watch?v=abc123', $local->online( $video( 1, '/a.youtube' ) ) );
            // files outside of the TYPO3 installation aren't read
            $this->assertNull( $source->online( $video( 2, '/../../../secret.youtube' ) ) );
            $this->assertNull( $local->online( $video( 2, '/../../../secret.youtube' ) ) );
            $this->assertNull( $local->online( $video( 3, '..\\..\\..\\secret.youtube' ) ) );
        }
        finally
        {
            unlink( $path . '/secret.youtube' );
            unlink( $path . '/inst/public/fileadmin/a.youtube' );
            rmdir( $path . '/inst/public/fileadmin' );
            rmdir( $path . '/inst/public' );
            rmdir( $path . '/inst' );
            rmdir( $path );
        }
    }


    public function testFilesStoredReturnsPortableUrls(): void
    {
        $name = config( 'cms.disks.public.name' );
        $file = ( new File )->forceFill( ['disk' => 'public', 'path' => 'cms/a.pdf'] );

        config( ['filesystems.disks.cms-test' => ['driver' => 'local', 'root' => sys_get_temp_dir(), 'url' => 'http://localhost:8000/storage']] );
        config( ['filesystems.disks.cms-remote' => ['driver' => 'cms-remote', 'url' => 'https://cdn.example.com']] );
        Storage::extend( 'cms-remote', fn( $app, array $config ) => new FilesystemAdapter(
            new Filesystem( $adapter = new LocalFilesystemAdapter( sys_get_temp_dir() ) ), $adapter, $config
        ) );

        try
        {
            config( ['cms.disks.public.name' => 'cms-test'] );
            $this->assertSame( '/storage/cms/a.pdf', Files::stored( $file ) );

            config( ['cms.disks.public.name' => 'cms-remote'] );
            $this->assertSame( 'https://cdn.example.com/cms/a.pdf', Files::stored( $file ) );
        }
        finally
        {
            config( ['cms.disks.public.name' => $name, 'filesystems.disks.cms-test' => null, 'filesystems.disks.cms-remote' => null] );
        }
    }
}
