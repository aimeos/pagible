<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Aimeos\Cms\Tenancy;
use Aimeos\Cms\Translation\Texts;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;
use Aimeos\Nestedset\NestedSet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;


class ModelTest extends CoreTestAbstract
{
    // settings are read from the database
    use CmsWithMigrations;
    use RefreshDatabase;

    public function testPageChangedDefaultsToNull(): void
    {
        $this->assertNull( ( new PageView() )->changed );
    }


    public function testPageSearchIndexKeepsPagesName(): void
    {
        $prefix = config( 'scout.prefix' );
        config( ['scout.prefix' => 'app_'] );

        try {
            $this->assertSame( 'app_cms_pages', ( new PageView() )->searchableAs() );
        } finally {
            config( ['scout.prefix' => $prefix] );
        }
    }


    public function testPageSaveVariantRequiresVariantId(): void
    {
        $page = ( new PageView() )->newFromBuilder( ['id' => 'page-1', 'name' => 'Test'] );

        $this->expectException( \LogicException::class );
        \Aimeos\Cms\Resource\Support\PageRows::save( $page, ['name' => 'Changed'] );
    }


    public function testPageToString(): void
    {
        $page = new PageView( ['name' => 'Home', 'title' => 'Home | Laravel CMS'] );
        $page->content = [(object) ['type' => 'heading', 'data' => (object) ['title' => 'Welcome to Laravel CMS']]];
        $page->setRelation( 'elements', collect( [] ) );

        $this->assertStringContainsString( 'Home', (string) $page );
        $this->assertStringContainsString( 'Home | Laravel CMS', (string) $page );
        $this->assertStringContainsString( 'Welcome to Laravel CMS', (string) $page );
    }


    public function testPageToStringEmpty(): void
    {
        $page = new PageView( ['name' => 'Disabled'] );
        $page->setRelation( 'elements', collect( [] ) );

        $this->assertStringContainsString( 'Disabled', (string) $page );
        $this->assertStringNotContainsString( 'Welcome', (string) $page );
    }


    public function testScoutTextIncludesOnlySearchableTextFields(): void
    {
        $items = [(object) [
            'type' => 'heading',
            'data' => (object) ['title' => 'Heading', 'level' => '2'],
        ]];

        $this->assertSame( ['Heading'], Texts::searchable( $items ) );
    }


    public function testPageSearchableArrayIncludesPublishedRouteChanges(): void
    {
        foreach( ['domain' => 'other.example', 'lang' => 'de'] as $attribute => $value )
        {
            $page = new PageView();
            $page->setRawAttributes( ['domain' => 'example.com', 'lang' => 'en'], true );
            $page->setRelation( 'latest', null );
            $page->setRelation( 'elements', collect() );
            $page->setRelation( 'access', collect() );
            $page->{$attribute} = $value;
            $page->syncChanges();

            $this->assertSame( $value, $page->toSearchableArray()[$attribute] ?? null );
        }
    }


    public function testPageAcceptsCanonicalStructuredAttributes(): void
    {
        $page = new PageView();
        $page->meta = ['meta-tags' => [
            'type' => 'meta-tags',
            'data' => ['description' => 'Test'], 'files' => [],
        ]];
        $page->config = ['logo' => [
            'type' => 'logo',
            'data' => ['file' => ['type' => 'file', 'id' => 'file-1']], 'files' => ['file-1'],
        ]];

        $this->assertEquals( 'Test', $page->meta->{'meta-tags'}->data->description );
        $this->assertObjectNotHasProperty( 'id', $page->meta->{'meta-tags'} );
        $this->assertEquals( ['file-1'], $page->config->logo->files );
    }


    public function testJsonKeyOrderDoesNotMarkModelDirty(): void
    {
        $page = new PageView();
        $page->setRawAttributes( [
            'meta' => '{"meta-tags":{"data":{"keywords":"cms","description":"Test"},"type":"meta-tags","files":[]}}',
            'content' => '[{"type":"heading"},{"type":"text"}]',
        ], true );

        $page->meta = ['meta-tags' => [
            'type' => 'meta-tags',
            'data' => ['description' => 'Test', 'keywords' => 'cms'],
            'files' => [],
        ]];
        $page->content = [['type' => 'heading'], ['type' => 'text']];

        $this->assertFalse( $page->isDirty( 'meta' ) );
        $this->assertFalse( $page->isDirty( 'content' ) );

        $page->content = [['type' => 'text'], ['type' => 'heading']];

        $this->assertTrue( $page->isDirty( 'content' ) );
    }


    public function testPageRejectsLegacyStructuredAttributes(): void
    {
        $this->expectException( \Aimeos\Cms\Exception::class );

        $page = new PageView();
        $page->meta = [['type' => 'meta-tags', 'data' => ['description' => 'Test']]];
    }


    public function testPageHasDescendantCount(): void
    {
        $page = new PageView();

        // leaf: rgt = lft + 1, no descendants
        $page->setAttribute( NestedSet::LFT, 2 );
        $page->setAttribute( NestedSet::RGT, 3 );
        $this->assertSame( 0, $page->has );

        // subtree spanning 3 descendants: (9 - 2 - 1) / 2
        $page->setAttribute( NestedSet::RGT, 9 );
        $this->assertSame( 3, $page->has );
    }


    public function testSqlServerUppercasesUuids(): void
    {
        $model = new class extends PageView {
            public function getConnection()
            {
                return new class {
                    public function getDriverName() : string
                    {
                        return 'sqlsrv';
                    }
                };
            }
        };
        $version = new class extends Version {
            public function getConnection()
            {
                return new class {
                    public function getDriverName() : string
                    {
                        return 'sqlsrv';
                    }
                };
            }
        };
        $id = '019f8abc-def0-7abc-8abc-abcdef123456';
        $modelId = $model->newUniqueId();
        $versionId = $version->newUniqueId();

        $this->assertSame( strtoupper( $id ), $model->getIdAttribute( $id ) );
        $this->assertSame( strtoupper( $id ), $version->getIdAttribute( $id ) );
        $this->assertSame( strtoupper( $modelId ), $modelId );
        $this->assertSame( strtoupper( $versionId ), $versionId );
    }


    public function testUnsavedModelsHaveNullIds(): void
    {
        $this->assertNull( ( new PageView() )->id );
    }


    public function testDefaultTenantUsesNormalizedStoragePath(): void
    {
        app()->instance( Tenancy::class, new Tenancy( '' ) );
        config( ['cms.disks.public.name' => 'default-path'] );
        Storage::fake( 'default-path' );

        $file = ( new File() )->addFile(
            UploadedFile::fake()->create( 'document.txt', 1, 'text/plain' ),
        );

        $this->assertStringStartsWith( 'cms/' . $file->id . '/', $file->path );
        $this->assertStringNotContainsString( 'cms//', $file->path );
        Storage::disk( 'default-path' )->assertExists( $file->path );
    }


    public function testUnknownContentDoesNotKeepSvgExtension(): void
    {
        Storage::fake( 'public' );

        // detected as text/x-c++ which has no known extension and isn't sanitized as SVG
        $svg = "<!--\ntemplate <class T>\n-->\n<svg xmlns=\"http://www.w3.org/2000/svg\"><script>alert(1)</script></svg>";
        $path = tempnam( sys_get_temp_dir(), 'cms' );
        file_put_contents( $path, $svg );

        try {
            $file = ( new File() )->addFile( new UploadedFile( $path, 'evil.svg', null, null, true ) );
        } finally {
            unlink( $path );
        }

        $this->assertStringEndsWith( '.bin', $file->path );
        Storage::disk( 'public' )->assertExists( $file->path );
    }


    public function testRemotePreviewHonorsUploadLimit(): void
    {
        config( ['cms.allow-internal' => true, 'cms.upload.filesize' => 0.001] );
        Http::fake( ['*' => Http::response( str_repeat( 'x', 4097 ), 200 )] );

        $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
        $this->expectExceptionMessage( 'Remote file exceeds the maximum size of 0.001 MB' );

        ( new File( ['name' => 'remote.png'] ) )->addPreviews( 'http://127.0.0.1/remote.png' );
    }


    public function testPrivateRemoteFileHonorsContentLengthLimit(): void
    {
        config( ['cms.allow-internal' => true, 'cms.upload.filesize' => 0.001] );
        Http::fake( ['*' => Http::response( 'x', 200, ['Content-Length' => '4097'] )] );

        $file = new File( ['name' => 'remote.txt'] );
        $file->disk = 'private';

        $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
        $this->expectExceptionMessage( 'Remote file exceeds the maximum upload size' );

        $file->ingest( 'http://127.0.0.1/remote.txt' );
    }


    public function testPrivateRemoteFileHonorsStreamedUploadLimit(): void
    {
        config( ['cms.allow-internal' => true, 'cms.upload.filesize' => 0.001] );
        Http::fake( ['*' => Http::response( str_repeat( 'x', 4097 ), 200 )] );

        $file = new File( ['name' => 'remote.txt'] );
        $file->disk = 'private';

        $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
        $this->expectExceptionMessage( 'Remote file exceeds the maximum upload size' );

        $file->ingest( 'http://127.0.0.1/remote.txt' );
    }


    public function testPreviewRejectsConfiguredPixelLimit(): void
    {
        $header = pack( 'NNCCCCC', 5000, 4000, 8, 2, 0, 0, 0 );
        $chunk = 'IHDR' . $header;
        $png = "\x89PNG\r\n\x1a\n" . pack( 'N', strlen( $header ) ) . $chunk . pack( 'N', crc32( $chunk ) );
        $upload = UploadedFile::fake()->createWithContent( 'large.png', $png );

        $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
        $this->expectExceptionMessage( 'Image exceeds the maximum size of 16777216 pixels' );

        ( new File( ['name' => 'large.png'] ) )->addPreviews( $upload );
    }


    public function testRemotePreviewRejectsConfiguredPixelLimit(): void
    {
        config( ['cms.allow-internal' => true, 'cms.upload.maxpixels' => 10_000_000] );
        $header = pack( 'NNCCCCC', 5000, 4000, 8, 2, 0, 0, 0 );
        $chunk = 'IHDR' . $header;
        $png = "\x89PNG\r\n\x1a\n" . pack( 'N', strlen( $header ) ) . $chunk . pack( 'N', crc32( $chunk ) );
        Http::fake( ['*' => Http::response( $png, 200, ['Content-Type' => 'image/png'] )] );

        $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
        $this->expectExceptionMessage( 'Image exceeds the maximum size of 10000000 pixels' );

        ( new File( ['name' => 'remote.png'] ) )->addPreviews( 'http://127.0.0.1/remote.png' );
    }


    public function testPreviewRejectsCanvasPixelLimit(): void
    {
        $max = config( 'cms.upload.maxpixels' );
        config( ['cms.upload.maxpixels' => 99] );
        Storage::fake( 'public' );

        try
        {
            $upload = UploadedFile::fake()->createWithContent( 'anim.gif', UploadsTest::gif( 1 ) );

            $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
            $this->expectExceptionMessage( 'Image exceeds the maximum size of 99 pixels' );

            ( new File( ['name' => 'anim.gif'] ) )->addPreviews( $upload );
        }
        finally
        {
            config( ['cms.upload.maxpixels' => $max] );
        }
    }


    public function testPreviewDecodesFirstFrameOverPixelLimit(): void
    {
        // 10x10 pixels are decoded for each of the 6 frames
        $this->assertEquals( 1, $this->previewFrames( 6 ) );
    }


    public function testPreviewAllowsAnimationWithinPixelLimit(): void
    {
        $this->assertEquals( 5, $this->previewFrames( 5 ) );
    }


    /**
     * Creates the previews of an animated 10x10 GIF image and returns the number of frames of the largest preview.
     */
    protected function previewFrames( int $frames ) : int
    {
        $driver = config( 'cms.image.driver' );
        $max = config( 'cms.upload.maxpixels' );
        Storage::fake( 'public' );

        try
        {
            config( ['cms.upload.maxpixels' => 500] );

            $upload = UploadedFile::fake()->createWithContent( 'anim.gif', UploadsTest::gif( $frames ) );
            $file = ( new File( ['name' => 'anim.gif'] ) )->addPreviews( $upload );

            $this->assertNotEmpty( $file->previews );

            if( !extension_loaded( 'imagick' ) ) {
                $this->markTestSkipped( 'Imagick extension is required to count the frames of the previews' );
            }

            // only Imagick stores animated previews
            config( ['cms.image.driver' => 'imagick'] );

            $file = ( new File( ['name' => 'anim.gif'] ) )->addPreviews( $upload );
            $previews = (array) $file->previews;
            krsort( $previews );

            $imagick = new \Imagick();
            $imagick->readImageBlob( (string) Storage::disk( 'public' )->get( (string) reset( $previews ) ) );

            return $imagick->getNumberImages();
        }
        finally
        {
            config( ['cms.image.driver' => $driver, 'cms.upload.maxpixels' => $max] );
        }
    }


    public function testRemoteSvgzHonorsDecompressedUploadLimit(): void
    {
        config( ['cms.allow-internal' => true, 'cms.upload.filesize' => 0.001] );
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><!--'
            . str_repeat( 'x', 4096 ) . '--><rect width="1" height="1"/></svg>';
        Http::fake( ['*' => Http::response( gzencode( $svg ), 200 )] );

        $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
        $this->expectExceptionMessage( 'Decompressed SVG exceeds the maximum upload size' );

        ( new File( ['name' => 'remote.svgz'] ) )->addPreviews( 'http://127.0.0.1/remote.svgz' );
    }


    public function testElementToString(): void
    {
        $element = new Element();
        $element->type = 'heading';
        $element->name = 'Test';
        $element->data = ['type' => 'heading', 'data' => ['title' => 'Test heading']];

        $this->assertStringContainsString( 'Test', (string) $element );
        $this->assertStringContainsString( 'Test heading', (string) $element );
    }


    public function testElementToStringEmpty(): void
    {
        $element = new Element();
        $element->type = 'unknown';
        $element->data = ['type' => 'unknown', 'data' => ['text' => 'test']];

        $this->assertEmpty( (string) $element );
    }


    public function testFileToString(): void
    {
        $file = new File( ['name' => 'Test image', 'description' => (object) ['en' => 'Test file description']] );

        $this->assertStringContainsString( 'Test image', (string) $file );
        $this->assertStringContainsString( "en:\nTest file description", (string) $file );
    }


    public function testFileToStringEmpty(): void
    {
        $file = new File();
        $this->assertEmpty( (string) $file );
    }


    public function testFileAddSavesFirstDraftVersion(): void
    {
        $file = new File();
        $file->setUniqueIds();
        $file->forceFill( [
            'disk' => 'public',
            'lang' => 'en',
            'mime' => 'image/png',
            'name' => 'test.png',
            'path' => 'https://example.com/test.png',
            'description' => ['en' => 'Test description'],
        ] );

        $this->assertSame( $file, $file->add( 'editor-a' ) );
        $this->assertTrue( $file->exists );
        $this->assertSame( 'editor-a', $file->editor );

        $saved = File::with( 'latest' )->findOrFail( $file->id );
        $version = $saved->latest;

        $this->assertNotNull( $version );
        $this->assertSame( $saved->latest_id, $version->id );
        $this->assertEquals( 1, $saved->versions()->count() );
        $this->assertSame( 'en', $version->lang );
        $this->assertSame( 'editor-a', $version->editor );
        $this->assertSame( 'test.png', $version->data->name );
        $this->assertSame( 'https://example.com/test.png', $version->data->path );
        $this->assertObjectNotHasProperty( 'disk', $version->data );
        $this->assertObjectNotHasProperty( 'description', $version->data );
        $this->assertEquals( 'Test description', $version->aux->description->en );
        $this->assertEquals( 0, $version->files()->count() );
    }


    public function testVersionToStringPage(): void
    {
        $version = new Version( [
            'data' => (object) ['name' => 'Home', 'type' => 'heading', 'data' => (object) ['title' => 'Welcome to Laravel CMS']],
            'aux' => (object) ['content' => []],
        ] );
        $version->setRelation( 'elements', collect( [] ) );

        $this->assertStringContainsString( 'Home', (string) $version );
        $this->assertStringContainsString( 'Welcome to Laravel CMS', (string) $version );
    }


    public function testVersionToStringElement(): void
    {
        $version = new Version( ['data' => (object) []] );

        $this->assertNotNull( $version );
    }


    public function testVersionAcceptsCanonicalStructuredAux(): void
    {
        $version = new Version( [
            'data' => (object) ['type' => 'page'],
            'aux' => [
                'meta' => ['meta-tags' => [
                    'type' => 'meta-tags',
                    'data' => ['description' => 'Test'], 'files' => [],
                ]],
                'config' => ['logo' => [
                    'type' => 'logo',
                    'data' => ['file' => ['type' => 'file', 'id' => 'file-1']], 'files' => ['file-1'],
                ]],
            ],
        ] );

        $this->assertEquals( 'Test', $version->aux->meta->{'meta-tags'}->data->description );
        $this->assertObjectNotHasProperty( 'id', $version->aux->meta->{'meta-tags'} );
        $this->assertEquals( ['file-1'], $version->aux->config->logo->files );
    }


    public function testVersionToStringFile(): void
    {
        $version = new Version( [
            'data' => (object) ['name' => 'Test image'],
            'aux' => (object) ['description' => (object) ['en' => 'Test file description']],
        ] );
        $version->setRelation( 'elements', collect( [] ) );

        $this->assertStringContainsString( 'Test image', (string) $version );
        $this->assertStringContainsString( "en:\nTest file description", (string) $version );
    }
}
