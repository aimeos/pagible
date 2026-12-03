<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\FileStorage;
use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Date;
use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Embeds;
use Aimeos\Cms\Import\Files;
use Aimeos\Cms\Import\Images;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\SharedElements;
use Aimeos\Cms\Import\Typo3\Urls as Typo3Urls;
use Aimeos\Cms\Import\Variants;
use Aimeos\Cms\Import\WordPress\Html as WordPressHtml;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Translation\Hashes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;


/**
 * Tests for the shared page, variant, file and element helpers of the importers.
 */
class ImportUtilsTest extends ImportTestAbstract
{
    public function testStableIdKeepsTheIdsOfTheImporters(): void
    {
        // the IDs of the importers before they shared Elements::stableId() must not change
        $this->assertSame( 'HubwDA', Typo3Urls::anchor( 1 ) );
        $this->assertSame( 'UNgnz6', Typo3Urls::anchor( 123 ) );
        $this->assertSame( 'EzbgZr', Typo3Urls::anchor( 99999 ) );
        $this->assertSame( 'XKhj5i', WordPressHtml::anchorId( 1, 'intro' ) );
        $this->assertSame( 'yMxKnf', WordPressHtml::anchorId( '42', 'über uns' ) );
        $this->assertSame( 'CA32uR', WordPressHtml::anchorId( 7, '' ) );

        $this->assertSame( 'HubwDA', Elements::stableId( hash( 'sha256', 'typo3-content:1', true ) ) );
        $this->assertSame( 'XKhj5i', Elements::stableId( md5( '1#intro', true ) ) );
        $this->assertSame( 'vBA_A-', Elements::stableId( "\xFF\x01\x00\xFF\x00\xBE" ) );
    }


    public function testUnchangedComparesStableElementIdsOnly(): void
    {
        $stable = Elements::stableId( md5( '7#unchanged-anchor', true ) );
        $element = fn( string $id ) => ['id' => $id, 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'A']];
        $page = ( new PageView() )->forceFill( ['content' => [$element( 'Random' )]] );

        // random IDs are created each run and ignored
        $this->assertTrue( Pages::unchanged( $page, [], ['content' => [$element( 'Other1' )]] ) );
        // pages imported before get the stable ID once
        $this->assertFalse( Pages::unchanged( $page, [], ['content' => [$element( $stable )]] ) );
        $this->assertTrue( Pages::unchanged( $page->forceFill( ['content' => [$element( $stable )]] ), [], ['content' => [$element( $stable )]] ) );
        $this->assertFalse( Pages::unchanged( $page, [], ['content' => [$element( 'Other2' )]] ) );
    }


    public function testUnchangedComparesEmptyValuesAlike(): void
    {
        $element = fn( mixed $text ) => ['id' => 'Random', 'type' => 'text', 'group' => 'main', 'data' => ['text' => $text]];
        $page = ( new PageView() )->forceFill( ['domain' => null, 'content' => [$element( null )]] );

        // NULL, FALSE and empty strings are empty values like after reading them from columns or JSON data
        $this->assertTrue( Pages::unchanged( $page, ['domain' => ''], ['content' => [$element( '' )]] ) );
        $this->assertTrue( Pages::unchanged( $page, ['domain' => false], ['content' => [$element( false )]] ) );
        $this->assertFalse( Pages::unchanged( $page, ['domain' => 'example.com'], ['content' => [$element( '' )]] ) );
        $this->assertFalse( Pages::unchanged( $page, ['domain' => ''], ['content' => [$element( 'A' )]] ) );
    }


    public function testSharedElementOnlyUpdatesChangedOwnElements(): void
    {
        $used = Files::reference( 'image/png', 'Used', 'https://old.example/used.png', 'importer' )->id ?? '';
        $unused = Files::reference( 'image/png', 'Unused', 'https://old.example/unused.png', 'importer' )->id ?? '';
        $element = fn( string $text ) => Elements::create( 'image-text', ['text' => $text, 'file' => Elements::file( $used )] );

        $id = SharedElements::save( 'Block', 'en', $element( 'A' ), [$used, $unused], 'importer' );
        $shared = Element::findOrFail( $id );

        $this->assertSame( ['Block', 'en', 'image-text', 'importer'], [$shared->name, $shared->lang, $shared->type, $shared->editor] );
        $this->assertSame( 1, $shared->versions()->count() );
        $this->assertSame( [$used], $shared->versions()->firstOrFail()->files()->pluck( 'id' )->all() );

        $this->assertSame( $id, SharedElements::save( 'Block', 'en', $element( 'A' ), [$used], 'importer' ) );
        $this->assertSame( 1, $shared->versions()->count() );

        $shared->delete();
        $this->assertSame( $id, SharedElements::save( 'Block', 'en', $element( 'B' ), [$used], 'importer' ) );
        $this->assertFalse( Element::findOrFail( $id )->trashed() );
        $this->assertSame( 'B', Element::findOrFail( $id )->data->text ?? null );
        $this->assertSame( 2, $shared->versions()->count() );

        $this->assertSame( $id, SharedElements::save( 'Block', 'en', ['type' => 'text'] + $element( 'B' ), [$used], 'importer' ) );
        $this->assertSame( 'text', Element::findOrFail( $id )->type );
        $this->assertSame( 3, $shared->versions()->count() );

        Element::whereKey( $id )->update( ['editor' => 'someone'] );
        $this->assertSame( $id, SharedElements::save( 'Block', 'en', $element( 'C' ), [$used], 'importer' ) );
        $this->assertSame( 'B', Element::findOrFail( $id )->data->text ?? null );
        $this->assertSame( 3, $shared->versions()->count() );

        // elements trashed by other editors aren't restored, a new element is created and used by the next imports
        Element::whereKey( $id )->update( ['deleted_at' => now()] );
        $this->assertNotSame( $id, $newId = SharedElements::save( 'Block', 'en', $element( 'C' ), [$used], 'importer' ) );
        $this->assertTrue( Element::withTrashed()->findOrFail( $id )->trashed() );
        $this->assertSame( 'C', Element::findOrFail( $newId )->data->text ?? null );
        $this->assertSame( $newId, SharedElements::save( 'Block', 'en', $element( 'C' ), [$used], 'importer' ) );

        $this->assertNotSame( $id, SharedElements::save( 'Block', 'de', $element( 'A' ), [], 'importer' ) );
    }


    public function testSharedElementRestoresLastOwnTrashedElement(): void
    {
        $element = fn( string $text, string $editor, string $deleted ) => Element::forceCreate( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Trashed', 'data' => ['type' => 'text', 'text' => $text], 'editor' => $editor, 'deleted_at' => $deleted,
        ] )->id;

        $element( 'Old', 'importer', '2026-01-01 00:00:00' );
        $last = $element( 'Last', 'importer', '2026-02-01 00:00:00' );
        $element( 'Other', 'editor@example.com', '2026-03-01 00:00:00' );

        // trashing an element sets the editor who trashed it, so only the elements trashed by the importer are restored
        $this->assertSame( $last, SharedElements::save( 'Trashed', 'en', Elements::create( 'text', ['text' => 'Last'] ), [], 'importer' ) );
        $this->assertFalse( Element::findOrFail( $last )->trashed() );

        $id = SharedElements::save( 'Other', 'en', Elements::create( 'text', ['text' => 'A'] ), [], 'importer' );
        Element::trashMany( Element::whereKey( $id )->get(), 'editor@example.com' );

        $this->assertSame( 'editor@example.com', Element::withTrashed()->findOrFail( $id )->editor );
        $this->assertNotSame( $id, SharedElements::save( 'Other', 'en', Elements::create( 'text', ['text' => 'A'] ), [], 'importer' ) );
    }



    public function testSaveVariantChecksOnlyChangedUrls(): void
    {
        $data = ['name' => 'About', 'title' => 'About', 'path' => 'about', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $content = [['id' => 'content-1', 'type' => 'text', 'group' => 'main', 'data' => ['type' => 'text', 'text' => 'Body']]];
        $page = Pages::create( $data, $content );
        Pages::publish( $page, $data, ['content' => $content], [], [], 'en', 'importer' );
        $other = Pages::create( ['name' => 'Team', 'title' => 'Team', 'path' => 'team'] + $data, $content );

        $elements = ['elements' => [['type' => 'text', 'group' => 'main', 'data' => ['type' => 'text', 'text' => 'Text']]]];
        $translation = ['name' => 'Über', 'title' => 'Über'] + $data;
        $checks = 0;
        DB::listen( function( $query ) use ( &$checks ) {
            $checks += (int) str_contains( $this->sql( $query->sql ), 'from "cms_page_variants" where "domain" = ? and "path" = ?' );
        } );

        $variant = fn() => PageView::withTrashed()->language( 'de', true )->whereKey( $page->id )->first();

        $this->assertInstanceOf( PageView::class, Variants::save( $other, ['lang' => 'de', 'domain' => ''], 'team-de', $translation, $elements, 'importer', null, Variants::source( $other ) ) );
        $this->assertInstanceOf( PageView::class, Variants::save( $page, ['lang' => 'de', 'domain' => ''], 'ueber', $translation, $elements, 'importer', null, Variants::source( $page ) ) );
        $this->assertSame( 2, $checks );

        // the URL of an existing translation isn't checked again if it's unchanged
        $this->assertInstanceOf( PageView::class, Variants::save( $page, ['lang' => 'de', 'domain' => ''], 'ueber', $translation, $elements, 'importer', $variant(), Variants::source( $page ) ) );
        $this->assertSame( 2, $checks );

        // changed URLs used by other pages are still skipped
        $this->assertNull( Variants::save( $page, ['lang' => 'de', 'domain' => ''], 'team-de', $translation, $elements, 'importer', $variant(), Variants::source( $page ) ) );
        $this->assertSame( 3, $checks );
        $this->assertSame( 'ueber', PageView::language( 'de' )->findOrFail( $page->id )->path );
    }



    public function testSaveVariantLoadsSourceOfTranslation(): void
    {
        $data = ['name' => 'About', 'title' => 'About', 'path' => 'about', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $content = [['id' => 'content-1', 'type' => 'text', 'group' => 'main', 'data' => ['type' => 'text', 'text' => 'Body']]];
        $page = Pages::create( $data, $content );
        Pages::publish( $page, $data, ['content' => $content], [], [], 'en', 'importer' );

        $elements = ['elements' => [['type' => 'text', 'group' => 'main', 'data' => ['type' => 'text', 'text' => 'Text']]]];
        $de = Variants::save( $page, ['lang' => 'de', 'domain' => ''], 'ueber', ['name' => 'Über', 'title' => 'Über'] + $data, $elements, 'importer', null, Variants::source( $page ) );

        $this->assertInstanceOf( PageView::class, $de );

        // the translation is passed instead of the source page
        $fr = Variants::save( $de, ['lang' => 'fr', 'domain' => ''], 'a-propos', ['name' => 'À propos', 'title' => 'À propos'] + $data, $elements, 'importer', null, Variants::source( $de ) );

        $this->assertInstanceOf( PageView::class, $fr );
        $this->assertSame( 'content-1', $fr->content[0]->id ?? null );
        $this->assertEquals( Hashes::published( PageView::findOrFail( $page->id ) ), $fr->hashes );
    }



    public function testDownloadNormalizesSvgFilesByDetectedMimeType(): void
    {
        $this->configure( ['cms.allow-internal' => true, 'cms.disks.public.name' => 'import-svg', 'cms.image.preview-sizes' => []] );
        Storage::fake( 'import-svg' );

        // Adobe Illustrator files use undeclared namespace entities which are replaced before the file is sanitized
        $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:i="&ns_ai;" width="10" height="10"><rect width="10" height="10"/></svg>';
        Http::fake( fn() => Http::response( $svg, 200, ['Content-Length' => (string) strlen( $svg ), 'Content-Type' => 'application/octet-stream'] ) );

        $file = Files::download( 'application/octet-stream', 'Logo', 'http://127.0.0.1/logo.svg', 'importer' );

        $this->assertSame( 'image/svg+xml', $file->mime );
        $content = (string) Storage::disk( 'import-svg' )->get( (string) $file->path );
        $this->assertStringContainsString( 'http://ns.adobe.com/AdobeIllustrator/10.0/', $content );
        $this->assertStringNotContainsString( '&ns_ai;', $content );
    }


    public function testDownloadNeutralizesXmlFiles(): void
    {
        $this->configure( ['cms.allow-internal' => true, 'cms.disks.public.name' => 'import-xml', 'cms.image.preview-sizes' => []] );
        Storage::fake( 'import-xml' );

        // XML documents run scripts in the XHTML namespace, SVG files with a long leading comment aren't detected as SVG
        $contents = [
            'xhtml.png' => '<?xml version="1.0"?><html xmlns="http://www.w3.org/1999/xhtml"><script>alert(document.domain)</script></html>',
            'svg.png' => '<?xml version="1.0"?><!-- ' . str_repeat( 'a', 5000 ) . ' --><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
        ];

        Http::fake( function( $request ) use ( $contents ) {
            $content = $contents[basename( (string) parse_url( $request->url(), PHP_URL_PATH ) )];
            return Http::response( $content, 200, ['Content-Length' => (string) strlen( $content ), 'Content-Type' => 'image/png'] );
        } );

        foreach( $contents as $name => $content )
        {
            $file = Files::download( 'image/png', 'Pic', 'http://127.0.0.1/wp-content/uploads/' . $name, 'importer' );

            $this->assertSame( 'text/xml', $file->mime );
            $this->assertStringEndsWith( '.bin', (string) $file->path );
            $this->assertSame( $content, Storage::disk( 'import-xml' )->get( (string) $file->path ) );
        }
    }


    public function testImagesSvgConvertsUtf16FilesToUtf8(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:i="&ns_ai;"><text>Ä</text></svg>';
        $cases = [
            "\xFF\xFE" . mb_convert_encoding( '<?xml version="1.0" encoding="UTF-16"?>' . $svg, 'UTF-16LE', 'UTF-8' ),
            "\xFE\xFF" . mb_convert_encoding( $svg, 'UTF-16BE', 'UTF-8' ),
            mb_convert_encoding( "<?xml version='1.0' encoding='utf-16'?>" . $svg, 'UTF-16LE', 'UTF-8' ),
        ];

        // the XML declaration and the replaced entities are UTF-8, so UTF-16 files would be broken by adding them
        foreach( $cases as $content )
        {
            $resource = tmpfile();
            $this->assertNotFalse( $resource );
            fwrite( $resource, $content );

            Images::svg( $resource );
            $result = (string) stream_get_contents( $resource );
            fclose( $resource );

            $this->assertMatchesRegularExpression( '/^<\?xml version=(["\'])1\.0\1 encoding="UTF-8"\?>\n?<svg /', $result );
            $this->assertStringEndsWith( 'xmlns:i="http://ns.adobe.com/AdobeIllustrator/10.0/"><text>Ä</text></svg>', $result );
            $this->assertNotFalse( simplexml_load_string( $result ) );
        }
    }


    public function testImagesSvgConvertsUtf16FilesWithLeadingWhitespaceToUtf8(): void
    {
        $svg = "\r\n \t<svg xmlns=\"http://www.w3.org/2000/svg\" xmlns:i=\"&ns_ai;\"><text>Ä</text></svg>";

        // files without BOM are recognized even if the markup starts after whitespace
        foreach( ['UTF-16LE', 'UTF-16BE'] as $encoding )
        {
            $resource = tmpfile();
            $this->assertNotFalse( $resource );
            fwrite( $resource, (string) mb_convert_encoding( $svg, $encoding, 'UTF-8' ) );

            Images::svg( $resource );
            $result = (string) stream_get_contents( $resource );
            fclose( $resource );

            $this->assertMatchesRegularExpression( '/^<\?xml version="1\.0" encoding="UTF-8"\?>\n\s*<svg /', $result, $encoding );
            $this->assertStringEndsWith( 'xmlns:i="http://ns.adobe.com/AdobeIllustrator/10.0/"><text>Ä</text></svg>', $result );
            $this->assertNotFalse( simplexml_load_string( $result ) );
        }
    }


    public function testImagesCropAreasOutsideOfTheImage(): void
    {
        $gd = imagecreatetruecolor( 4, 4 );
        imagefill( $gd, 0, 0, (int) imagecolorallocate( $gd, 255, 0, 0 ) );
        $png = tmpfile();
        $this->assertNotFalse( $png );
        imagepng( $gd, $png );

        // the offsets are within the image, so the cropped image has no empty areas
        $cropped = Images::crop( $png, 'image/png', ['x' => -0.5, 'y' => 1.5, 'width' => 0.5, 'height' => 0.5] );
        $image = imagecreatefromstring( (string) stream_get_contents( $cropped ) );
        fclose( $cropped );

        $this->assertNotFalse( $image );
        $this->assertSame( [2, 1], [imagesx( $image ), imagesy( $image )] );
        $this->assertSame( 0xFF0000, imagecolorat( $image, 0, 0 ) & 0xFFFFFF );
        $this->assertSame( 0, imagecolorat( $image, 0, 0 ) >> 24 );
    }


    public function testImagesCropHugeSizesToTheImageEdges(): void
    {
        $gd = imagecreatetruecolor( 4, 4 );
        imagefill( $gd, 0, 0, (int) imagecolorallocate( $gd, 255, 0, 0 ) );
        $png = tmpfile();
        $this->assertNotFalse( $png );
        imagepng( $gd, $png );

        // sizes beyond the integer range are cut at the image edges instead of cropping a single pixel
        $cropped = Images::crop( $png, 'image/png', ['x' => 0.5, 'y' => 0.25, 'width' => 1e300, 'height' => 1e300] );
        $image = imagecreatefromstring( (string) stream_get_contents( $cropped ) );
        fclose( $cropped );

        $this->assertNotFalse( $image );
        $this->assertSame( [2, 3], [imagesx( $image ), imagesy( $image )] );
    }


    public function testImagesAreKeptForWholeOrInvalidCropAreas(): void
    {
        $gd = imagecreatetruecolor( 4, 4 );
        imagefill( $gd, 0, 0, (int) imagecolorallocate( $gd, 255, 0, 0 ) );

        foreach( [
            ['x' => 0, 'y' => 0, 'width' => 1, 'height' => 1],
            ['x' => -0.5, 'y' => 0, 'width' => 2, 'height' => 1.5],
            ['x' => 0, 'y' => 0, 'width' => NAN, 'height' => 1],
            ['x' => INF, 'y' => 0, 'width' => 1, 'height' => 1],
        ] as $crop )
        {
            $png = tmpfile();
            $this->assertNotFalse( $png );
            imagepng( $gd, $png );
            fwrite( $png, 'trailer' );
            rewind( $png );

            // the image isn't re-encoded, so the data after the image is still there
            $result = Images::crop( $png, 'image/png', $crop );
            $this->assertSame( $png, $result );
            $this->assertStringEndsWith( 'trailer', (string) stream_get_contents( $result ) );
            fclose( $result );
        }
    }


    public function testImagesExceedingTheMaximumPixelsAreKept(): void
    {
        $this->configure( ['cms.upload.maxpixels' => 15] );

        $gd = imagecreatetruecolor( 4, 4 );
        imagefill( $gd, 0, 0, (int) imagecolorallocate( $gd, 255, 0, 0 ) );
        $png = tmpfile();
        $this->assertNotFalse( $png );
        imagepng( $gd, $png );
        fwrite( $png, 'trailer' );
        rewind( $png );

        // the image isn't decoded, so the data after the image is still there
        $result = Images::crop( $png, 'image/png', ['x' => 0.5, 'y' => 0.5, 'width' => 0.5, 'height' => 0.5] );
        $this->assertSame( $png, $result );
        $this->assertStringEndsWith( 'trailer', (string) stream_get_contents( $result ) );
        fclose( $result );
    }


    public function testAnimationsExceedingTheMaximumPixelsCropFirstFrame(): void
    {
        // 10x10 pixels are decoded for each of the 6 frames, so only the first one is decoded
        $this->configure( ['cms.upload.maxpixels' => 500] );

        $gif = tmpfile();
        $this->assertNotFalse( $gif );
        fwrite( $gif, \Tests\UploadsTest::gif( 6 ) );
        rewind( $gif );

        $cropped = Images::crop( $gif, 'image/gif', ['x' => 0, 'y' => 0, 'width' => 0.5, 'height' => 0.5] );
        $this->assertNotSame( $gif, $cropped );

        $image = \Intervention\Image\ImageManager::gd()->read( (string) stream_get_contents( $cropped ) );
        fclose( $cropped );

        $this->assertSame( [5, 5, 1], [$image->width(), $image->height(), count( $image )] );
    }


    public function testAnimationsWithinTheMaximumPixelsAreCropped(): void
    {
        $this->configure( ['cms.upload.maxpixels' => 500] );

        $gif = tmpfile();
        $this->assertNotFalse( $gif );
        fwrite( $gif, \Tests\UploadsTest::gif( 5 ) );
        rewind( $gif );

        $cropped = Images::crop( $gif, 'image/gif', ['x' => 0, 'y' => 0, 'width' => 0.5, 'height' => 0.5] );
        $image = \Intervention\Image\ImageManager::gd()->read( (string) stream_get_contents( $cropped ) );
        fclose( $cropped );

        $this->assertSame( [5, 5, 5], [$image->width(), $image->height(), count( $image )] );
    }


    public function testCreatedFilesAreRemovedOnRollback(): void
    {
        $this->configure( ['cms.allow-internal' => true, 'cms.disks.public.name' => 'import-rollback', 'cms.image.preview-sizes' => []] );
        Storage::fake( 'import-rollback' );

        $png = (string) base64_decode( self::PNG );
        Http::fake( fn() => Http::response( $png, 200, ['Content-Length' => (string) strlen( $png ), 'Content-Type' => 'image/png'] ) );

        $kept = Files::download( 'image/png', 'Kept', 'http://127.0.0.1/kept.png', 'importer' );
        $file = null;

        try {
            DB::connection( config( 'cms.db', 'sqlite' ) )->transaction( function() use ( &$file ) {
                $file = Files::download( 'image/png', 'Removed', 'http://127.0.0.1/removed.png', 'importer' );
                Storage::disk( FileStorage::diskName( (string) $file->disk ) )->assertExists( (string) $file->path );
                throw new \RuntimeException( 'failed' );
            } );
        } catch( \RuntimeException ) {
        }

        $this->assertInstanceOf( File::class, $file );
        Storage::disk( 'import-rollback' )->assertMissing( (string) $file->getOriginal( 'path' ) );
        Storage::disk( 'import-rollback' )->assertExists( (string) $kept->path );
        $this->assertNull( File::find( $file->id ) );

        // referenced files aren't stored by the import, so they are kept if the transaction fails
        // even if they are in the managed storage, which would be removed by deleting the file paths
        $managed = FileStorage::prefix( 'test' ) . '0198b6c2-8a1e-7000-8000-000000000001/referenced.png';
        Storage::disk( 'import-rollback' )->put( 'user_upload/referenced.png', $png );
        Storage::disk( 'import-rollback' )->put( $managed, $png );

        try {
            DB::connection( config( 'cms.db', 'sqlite' ) )->transaction( function() use ( $managed ) {
                Files::reference( 'image/png', 'Referenced', 'user_upload/referenced.png', 'importer' );
                Files::reference( 'image/png', 'Managed', $managed, 'importer' );
                throw new \RuntimeException( 'failed' );
            } );
        } catch( \RuntimeException ) {
        }

        Storage::disk( 'import-rollback' )->assertExists( 'user_upload/referenced.png' );
        Storage::disk( 'import-rollback' )->assertExists( $managed );

        // also if the file can't be created
        Event::listen( 'eloquent.creating: ' . File::class, fn( File $file ) => $file->name === 'Broken' ? throw new \RuntimeException( 'broken' ) : null );

        try {
            Files::reference( 'image/png', 'Broken', $managed, 'importer' );
            $this->fail( 'Exception expected' );
        } catch( \RuntimeException $e ) {
            $this->assertSame( 'broken', $e->getMessage() );
        }

        Storage::disk( 'import-rollback' )->assertExists( $managed );
    }



    public function testFindRestoresTrashedPage(): void
    {
        $page = \Aimeos\Cms\Import\Pages::create( ['name' => 'Old', 'path' => 'old', 'domain' => 'example.com'], [] );
        $page->page->delete();

        $found = \Aimeos\Cms\Import\Pages::find( ['domain' => 'example.com', 'path' => 'old'] );

        $this->assertSame( $page->id, $found?->id );
        $this->assertFalse( $found->trashed() );
        $this->assertNotNull( PageView::find( $page->id ) );
    }



    public function testFindAllReturnsPagesByColumnValue(): void
    {
        $numeric = Pages::create( ['name' => 'Year', 'path' => '2026', 'domain' => 'example.com'], [] );
        $trashed = Pages::create( ['name' => 'Old', 'path' => 'old', 'domain' => 'example.com'], [] );
        $trashed->page->delete();
        Pages::create( ['name' => 'Other', 'path' => 'other', 'domain' => 'other.example'], [] );

        $found = Pages::findAll( ['domain' => 'example.com'], 'path', ['2026', 'old', 'other', 'missing'] );

        $this->assertSame( ['2026', 'old', 'other', 'missing'], array_map( strval( ... ), array_keys( $found ) ) );
        [$year, $old, $other, $missing] = array_values( $found );

        $this->assertSame( $numeric->id, $year?->id );
        $this->assertInstanceOf( PageView::class, $old );
        $this->assertSame( $trashed->id, $old->id );
        // trashed pages are returned but not restored
        $this->assertTrue( $old->trashed() );
        $this->assertNull( $other );
        $this->assertNull( $missing );
        $this->assertSame( [], Pages::findAll( ['domain' => 'example.com'], 'path', [] ) );
    }



    public function testFindAllMatchesCaseInsensitiveDatabaseValues(): void
    {
        $about = Pages::create( ['name' => 'About', 'path' => 'about', 'domain' => 'example.com'], [] );
        $news = Pages::create( ['name' => 'News', 'path' => '/News', 'domain' => 'example.com'], [] );

        // compares the paths case insensitively like the default collation of MySQL
        $this->withPathCollation( 'NOCASE', function() use ( $about, $news ) {
            $this->assertSame( 1, PageView::where( 'path', 'ABOUT' )->count() );

            $found = Pages::findAll( ['domain' => 'example.com'], 'path', ['About', 'missing'] );
            $this->assertSame( ['About' => $about->id, 'missing' => null], array_map( fn( $page ) => $page?->id, $found ) );

            // the page is also used for other values only differing in case if its own value is requested too
            $found = Pages::findAll( ['domain' => 'example.com'], 'path', ['About', 'about', 'ABOUT'] );
            $this->assertSame( ['About' => $about->id, 'about' => $about->id, 'ABOUT' => $about->id], array_map( fn( $page ) => $page?->id, $found ) );

            $found = Pages::byPaths( 'example.com', ['ABOUT', 'news', 'other'] );
            $this->assertSame( ['ABOUT' => $about->id, 'news' => $news->id, 'other' => null], array_map( fn( $page ) => $page?->id, $found ) );
        } );
    }



    public function testFindAllMatchesAccentInsensitiveDatabaseValues(): void
    {
        if( !class_exists( \Normalizer::class ) ) {
            $this->markTestSkipped( 'The "intl" extension is required' );
        }

        // pages whose paths only differ in case can't be created in case-insensitive databases
        if( DB::connection( ( new PageView() )->getConnectionName() )->getDriverName() !== 'sqlite' ) {
            $this->markTestSkipped( 'The collations of other databases are emulated using SQLite' );
        }

        $cafe = Pages::create( ['name' => 'Café', 'path' => 'café', 'domain' => 'example.com'], [] );
        $about = Pages::create( ['name' => 'About', 'path' => 'about', 'domain' => 'example.com'], [] );
        $upper = Pages::create( ['name' => 'About', 'path' => 'About', 'domain' => 'example.com'], [] );

        // compares the paths case and accent insensitively like the default collations of MySQL
        $fold = fn( string $value ) => (string) preg_replace( '/\p{Mn}+/u', '', (string) \Normalizer::normalize( mb_strtolower( $value ), \Normalizer::FORM_D ) );

        $this->withPathCollation( 'TEST_AI_CI', function() use ( $cafe, $about, $upper ) {
            $this->assertSame( 1, PageView::where( 'path', 'CAFE' )->count() );

            $found = Pages::findAll( ['domain' => 'example.com'], 'path', ['cafe', 'Café', 'missing'] );
            $this->assertSame( ['cafe' => $cafe->id, 'Café' => $cafe->id, 'missing' => null], array_map( fn( $page ) => $page?->id, $found ) );

            // exact matches are preferred over pages whose values only differ in case
            $found = Pages::findAll( ['domain' => 'example.com'], 'path', ['About', 'about'] );
            $this->assertSame( ['About' => $upper->id, 'about' => $about->id], array_map( fn( $page ) => $page?->id, $found ) );

            $found = Pages::byPaths( 'example.com', ['/CAFE', 'cafe', 'other'] );
            $this->assertSame( ['CAFE' => $cafe->id, 'cafe' => $cafe->id, 'other' => null], array_map( fn( $page ) => $page?->id, $found ) );
        }, fn( $a, $b ) => strcmp( $fold( $a ), $fold( $b ) ) );
    }



    public function testFindAllIgnoresOtherValuesInCaseSensitiveDatabases(): void
    {
        $about = Pages::create( ['name' => 'About', 'path' => 'about', 'domain' => 'example.com'], [] );

        if( PageView::where( 'path', 'ABOUT' )->exists() ) {
            $this->markTestSkipped( 'Paths differing in case are the same URL with case-insensitive collations' );
        }

        $found = Pages::findAll( ['domain' => 'example.com'], 'path', ['About', 'about', 'ABOUT'] );
        $this->assertSame( ['About' => null, 'about' => $about->id, 'ABOUT' => null], array_map( fn( $page ) => $page?->id, $found ) );
    }



    /**
     * Executes the callback while the paths of the page view are compared using the collation.
     *
     * @param string $collation Name of the collation
     * @param \Closure $test Test executed with the collation
     * @param \Closure|null $compare Comparison function of a custom collation
     */
    protected function withPathCollation( string $collation, \Closure $test, ?\Closure $compare = null ): void
    {
        $db = DB::connection( ( new PageView() )->getConnectionName() );

        if( $db->getDriverName() !== 'sqlite' ) {
            $this->markTestSkipped( 'The collations of other databases are emulated using SQLite' );
        }

        if( $compare )
        {
            $pdo = $db->getPdo();
            $pdo instanceof \Pdo\Sqlite ? $pdo->createCollation( $collation, $compare ) : $pdo->sqliteCreateCollation( $collation, $compare );
        }

        $sql = (string) $db->table( 'sqlite_master' )->where( 'type', 'view' )->where( 'name', 'cms_page_view' )->value( 'sql' );
        $columns = array_map( fn( $col ) => $col->name === 'path' ? '"path" COLLATE ' . $collation . ' AS "path"' : '"' . $col->name . '"', $db->select( 'PRAGMA table_info("cms_page_view")' ) );

        $db->statement( 'DROP VIEW "cms_page_view"' );
        $db->statement( (string) preg_replace( '/^CREATE VIEW "?cms_page_view"?/i', 'CREATE VIEW "cms_page_view_cs"', $sql ) );
        $db->statement( 'CREATE VIEW "cms_page_view" AS SELECT ' . implode( ', ', $columns ) . ' FROM "cms_page_view_cs"' );

        try
        {
            $test();
        }
        finally
        {
            $db->statement( 'DROP VIEW "cms_page_view"' );
            $db->statement( 'DROP VIEW "cms_page_view_cs"' );
            $db->statement( $sql );
        }
    }



    public function testRootReturnsRootPageOfDomain(): void
    {
        Pages::create( ['name' => 'Page', 'path' => 'page', 'tag' => 'page', 'domain' => 'example.com'], [] );
        $com = Pages::create( ['name' => 'Home', 'path' => '', 'tag' => 'root', 'domain' => 'example.com'], [] );
        $org = Pages::create( ['name' => 'Home', 'path' => '', 'tag' => 'root', 'domain' => 'example.org'], [] );

        $this->assertSame( $com->id, Pages::root( 'example.com' )?->id );
        $this->assertSame( $org->id, Pages::root( 'example.org' )?->id );
        $this->assertContains( Pages::root()?->id, [$com->id, $org->id] );
        $this->assertNull( Pages::root( 'example.net' ) );
    }



    public function testPublishWritesLatestVersionWithPublishedValues(): void
    {
        $queries = $this->writeQueries( function() {
            $page = Pages::create( ['name' => 'New', 'path' => 'new', 'domain' => 'example.com'], [], null, '2025-04-05 06:07:08' );
            Pages::publish( $page, ['name' => 'New', 'path' => 'new', 'domain' => 'example.com'], ['content' => []], [], [], 'en', 'test' );
        } );

        $page = PageView::where( 'path', 'new' )->firstOrFail();
        $variant = \Aimeos\Cms\Models\PageVariant::whereKey( $page->variant_id )->firstOrFail();
        $version = $page->versions()->firstOrFail();

        // the creation date and the latest version are part of the insert, the version is inserted as published
        $this->assertSame( '2025-04-05 06:07:08', $variant->created_at?->format( 'Y-m-d H:i:s' ) );
        $this->assertSame( [], array_filter( $queries, fn( $sql ) => str_contains( $sql, 'set "created_at"' ) ) );
        $this->assertCount( 0, array_filter( $queries, fn( $sql ) => stripos( $sql, 'update "cms_page_variants"' ) === 0 && str_contains( $sql, '"latest_id"' ) ) );
        $this->assertCount( 0, array_filter( $queries, fn( $sql ) => stripos( $sql, 'update "cms_versions"' ) === 0 ) );
        $this->assertSame( $version->id, $variant->latest_id );
        $this->assertTrue( (bool) $version->published );
    }



    public function testCreateLoadsParentNodeOnce(): void
    {
        $parent = Pages::create( ['name' => 'Blog', 'path' => 'blog', 'domain' => 'example.com'], [] );
        $parents = 0;

        DB::connection( config( 'cms.db', 'sqlite' ) )->listen( function( $query ) use ( &$parents ) {
            $parents += (int) str_starts_with( $this->sql( $query->sql ), 'select * from "cms_pages"' );
        } );

        $first = Pages::create( ['name' => 'First', 'path' => 'first', 'domain' => 'example.com'], [], $parent );
        $second = Pages::create( ['name' => 'Second', 'path' => 'second', 'domain' => 'example.com'], [], $parent );

        // the parent page created before contains its node, so it isn't loaded at all
        $this->assertSame( 0, $parents );

        $node = Page::findOrFail( $parent->id );

        $this->assertSame( $parent->id, $first->parent_id );
        $this->assertSame( $parent->id, $second->parent_id );
        // the bounds of the reused parent node are still correct
        $one = Page::findOrFail( $first->id );
        $two = Page::findOrFail( $second->id );

        $this->assertSame( [$node->getLft() + 1, $node->getLft() + 2], [$one->getLft(), $one->getRgt()] );
        $this->assertSame( [$one->getRgt() + 1, $one->getRgt() + 2], [$two->getLft(), $two->getRgt()] );
        $this->assertSame( $two->getRgt() + 1, $node->getRgt() );
    }



    public function testCreateRefusesTrashedParent(): void
    {
        $parent = Pages::create( ['name' => 'Blog', 'path' => 'blog', 'domain' => 'example.com'], [] );
        $parent->page?->delete();

        $this->expectException( \Illuminate\Database\Eloquent\ModelNotFoundException::class );
        Pages::create( ['name' => 'Post', 'path' => 'post', 'domain' => 'example.com'], [], $parent );
    }



    public function testCreateUsesCurrentDateWithoutCreationDate(): void
    {
        $page = Pages::create( ['name' => 'New', 'path' => 'new', 'domain' => 'example.com'], [] );

        $this->assertNotNull( $page->created_at );
        $this->assertLessThan( 60, abs( now()->diffInSeconds( $page->created_at ) ) );
    }



    public function testScheduledVersionSavesLatestVersion(): void
    {
        $page = Pages::create( ['name' => 'Page', 'path' => 'page', 'domain' => 'example.com'], [] );
        Pages::publish( $page, ['name' => 'Page', 'path' => 'page', 'domain' => 'example.com'], ['content' => []], [], [], 'en', 'test' );

        $version = Pages::version( $page, ['name' => 'Later', 'path' => 'page', 'domain' => 'example.com'], ['content' => []], [], [], 'en', 'test', '2099-01-01 00:00:00' );
        $variant = \Aimeos\Cms\Models\PageVariant::whereKey( $page->variant_id )->firstOrFail();

        // the scheduled version isn't published yet but it's the latest one
        $this->assertSame( $version->id, $variant->latest_id );
        $this->assertSame( $version->id, $page->latest_id );
        $this->assertSame( 'Page', $variant->name );
        $this->assertFalse( (bool) $version->published );
    }



    public function testFilesAndElementsWriteLatestVersionWithPublishedValues(): void
    {
        $queries = $this->writeQueries( function() use ( &$file, &$renamed, &$element ) {
            $file = Files::reference( 'image/png', 'Image', 'https://example.com/image.png', 'test' );
            $renamed = Files::rename( $file, 'Renamed', 'test' );
            $element = SharedElements::save( 'footer', 'en', ['type' => 'text', 'data' => ['text' => 'Footer']], [], 'test' );
        } );

        $file = File::findOrFail( $file?->id );
        $element = Element::findOrFail( $element );

        // the file is published twice and the element once, the new file is inserted in its final state
        $this->assertCount( 1, array_filter( $queries, fn( $sql ) => stripos( $sql, 'update "cms_files"' ) === 0 ) );
        $this->assertCount( 1, array_filter( $queries, fn( $sql ) => stripos( $sql, 'update "cms_elements"' ) === 0 ) );
        $this->assertSame( 'Renamed', $file->name );
        $this->assertSame( $file->versions()->value( 'id' ), $file->latest_id );
        $this->assertSame( 2, $file->versions()->where( 'published', true )->count() );
        $this->assertSame( $element->versions()->value( 'id' ), $element->latest_id );
        $this->assertSame( 'Footer', $element->data->text ?? null );
    }



    public function testDatabaseFirstDateReturnsFirstNonEmptyDate(): void
    {
        $this->assertSame( '2020-01-02 03:04:05', Date::first( [null, '', 1, '0000-00-00 00:00:00.000', '2020-01-02 03:04:05', '2021-01-01 00:00:00'] ) );
        // "0" isn't empty
        $this->assertSame( '0', Date::first( ['0', '2020-01-02 03:04:05'] ) );
        $this->assertNull( Date::first( [null, '0000-00-00 00:00:00'] ) );
        $this->assertNull( Date::first( [] ) );
        $this->assertSame( '0000-00-00 00:00:00', Date::first( ['1970-01-01 00:00:00', '0000-00-00 00:00:00'], ['1970-01-01 00:00:00'] ) );
        // the empty dates without time are skipped too, e.g. of date only columns
        $this->assertSame( '2020-01-02', Date::first( ['0000-00-00', '2020-01-02'] ) );
        // the empty dates of Joomla 3 on PostgreSQL and SQL Server are only empty for Joomla
        $this->assertSame( '1970-01-01 00:00:00', Date::first( ['1970-01-01 00:00:00'] ) );
    }


    public function testDatabaseUnserializeReadsStreamsAgain(): void
    {
        // binary columns of PostgreSQL are streams which are unserialized again if the rows are cached
        $stream = fopen( 'php://memory', 'r+' ) ?: throw new \RuntimeException( 'No memory stream' );
        fwrite( $stream, serialize( ['a' => 1] ) );
        rewind( $stream );

        $this->assertSame( ['a' => 1], Database::unserialize( $stream ) );
        $this->assertSame( ['a' => 1], Database::unserialize( $stream ) );
    }



    public function testFilesUrlPrefixesRelativePaths(): void
    {
        $this->assertSame( 'https://x.org/a.png', Files::url( 'https://x.org/a.png', 'https://cdn.org' ) );
        $this->assertSame( 'https://cdn.org/a/b.png', Files::url( '/a/b.png', 'https://cdn.org' ) );
        $this->assertSame( 'a.png', Files::url( '/a.png', '' ) );
        // URLs with any scheme or with spaces and other characters are absolute, also with other cases
        $this->assertSame( 'HTTP://x.org/a b/ä.png', Files::url( 'HTTP://x.org/a b/ä.png', 'https://cdn.org' ) );
        $this->assertSame( 'ftp://x.org/a.png', Files::url( 'ftp://x.org/a.png', '' ) );
        // URLs without scheme use the one of the base or HTTPS
        $this->assertSame( 'http://x.org/a.png', Files::url( '//x.org/a.png', 'http://cdn.org' ) );
        $this->assertSame( 'https://x.org/a.png', Files::url( '//x.org/a.png', 'https://cdn.org' ) );
        $this->assertSame( 'https://x.org/a.png', Files::url( '//x.org/a.png', '' ) );
        $this->assertSame( 'https://x.org/a.png', Files::url( '//x.org/a.png', 'storage/files' ) );
        // relative paths containing "://" later on aren't absolute
        $this->assertSame( 'https://cdn.org/a/b://c.png', Files::url( 'a/b://c.png', 'https://cdn.org' ) );
        // URIs with scheme but without authority are absolute too
        $this->assertSame( 'mailto:a@x.org', Files::url( 'mailto:a@x.org', 'https://cdn.org' ) );
        $this->assertSame( 'tel:+49123', Files::url( 'tel:+49123', 'https://cdn.org' ) );
        $this->assertSame( 'data:image/png;base64,AAAA', Files::url( 'data:image/png;base64,AAAA', 'https://cdn.org' ) );
        $this->assertSame( 'https://x.org/x', Files::url( '//x.org/x', 'https://cdn.org' ) );
        // colons after the first character which isn't a scheme are part of relative paths
        $this->assertSame( 'https://cdn.org/1:a.png', Files::url( '1:a.png', 'https://cdn.org' ) );
    }



    public function testFilesContentsReadsStoredTextFiles(): void
    {
        Storage::fake( 'public' );
        $files = [];

        foreach( ['utf8.csv' => "\xEF\xBB\xBFa,b\nc,d", 'latin.csv' => "\xE4,b", 'big.csv' => 'abcdef'] as $name => $content )
        {
            Storage::disk( 'public' )->put( 'cms/' . $name, $content );
            $files[$name] = File::forceCreate( ['name' => $name, 'mime' => 'text/csv', 'path' => 'cms/' . $name, 'disk' => 'public', 'editor' => 'importer'] );
        }

        $remote = File::forceCreate( ['name' => 'remote.csv', 'mime' => 'text/csv', 'path' => 'https://example.com/remote.csv', 'editor' => 'importer'] );

        // the BOM is removed and non-UTF-8 content is converted
        $this->assertSame( "a,b\nc,d", Files::contents( $files['utf8.csv']->id ) );
        $this->assertSame( 'ä,b', Files::contents( $files['latin.csv']->id ) );
        // too large, remote and unknown files aren't read
        $this->assertNull( Files::contents( $files['big.csv']->id, 5 ) );
        $this->assertNull( Files::contents( $remote->id ) );
        $this->assertNull( Files::contents( 'unknown' ) );
    }



    public function testMetaTagsNeedDescriptionAndAreShortened(): void
    {
        $this->assertNull( Elements::metaTags( " \n\t ", 'keyword' ) );
        $this->assertSame( ['type' => 'meta-tags', 'data' => ['description' => 'A b c'], 'files' => []], Elements::metaTags( "  A\n b \t c ", '  ' ) );

        $meta = Elements::metaTags( str_repeat( 'word ', 40 ), ' ' . str_repeat( 'key, ', 60 ) );
        $this->assertSame( str_repeat( 'word ', 31 ) . 'word…', $meta['data']['description'] ?? null );
        $this->assertSame( rtrim( str_repeat( 'key, ', 51 ) ) . '…', $meta['data']['keywords'] ?? null );
    }



    public function testCanonicalUrlsAreAbsoluteHttpUrlsOrPaths(): void
    {
        $this->assertTrue( Elements::isCanonical( 'https://example.com/a?b=1' ) );
        $this->assertTrue( Elements::isCanonical( 'http://example.com' ) );
        $this->assertTrue( Elements::isCanonical( '/path' ) );
        $this->assertFalse( Elements::isCanonical( '/path', false ) );
        $this->assertTrue( Elements::isCanonical( 'https://example.com/a', false ) );

        foreach( ['', 'javascript://alert(1)', 'ftp://example.com/a', '//example.com/a', 'path', '/a b', '/a/../b', 'https:///a'] as $url ) {
            $this->assertFalse( Elements::isCanonical( $url ), $url );
        }
    }



    public function testVimeoPlayersKeepTheHashOfPrivateVideos(): void
    {
        $this->assertSame( 'https://player.vimeo.com/video/123456?h=abcdef12&dnt=1', Embeds::player( 'https://player.vimeo.com/video/123456?h=abcdef12' ) );
        $this->assertSame( 'https://player.vimeo.com/video/123456?h=abcdef12&dnt=1', Embeds::player( 'https://vimeo.com/123456?h=abcdef12' ) );
        $this->assertSame( 'https://player.vimeo.com/video/123456?h=abcdef12&dnt=1#t=30s', Embeds::player( 'https://vimeo.com/123456/abcdef12?t=30' ) );
        // other path segments aren't hashes and other IDs aren't videos
        $this->assertSame( 'https://player.vimeo.com/video/123456?dnt=1', Embeds::player( 'https://vimeo.com/123456/edit' ) );
        $this->assertSame( 'https://player.vimeo.com/video/123456?dnt=1', Embeds::player( 'https://vimeo.com/123456?h=<x>' ) );
        $this->assertSame( '', Embeds::player( 'https://vimeo.com/123456abc' ) );
    }


    public function testIframesOfVimeoPagesUseThePlayer(): void
    {
        $src = fn( string $url ) => preg_match( '/src="([^"]*)"/', Embeds::iframeContent( $url )['elements'][0]['data']['text'] ?? '', $m ) ? $m[1] : '';

        // Vimeo pages containing "/video/" can't be framed, player URLs and other embedded pages are kept
        $this->assertSame( 'https://player.vimeo.com/video/123?dnt=1', $src( 'https://vimeo.com/video/123' ) );
        $this->assertSame( 'https://player.vimeo.com/video/456?dnt=1', $src( 'https://www.vimeo.com/showcase/123/video/456' ) );
        $this->assertSame( 'https://player.vimeo.com/video/123?h=ab&amp;autoplay=1', $src( 'https://player.vimeo.com/video/123?h=ab&autoplay=1' ) );
        $this->assertSame( 'https://www.youtube.com/embed/abcdefg?list=x', $src( 'https://www.youtube.com/embed/abcdefg?list=x' ) );
        $this->assertSame( 'https://example.com/video/123', $src( 'https://example.com/video/123' ) );
    }


    public function testRobotsAreReadFromCommaSeparatedValues(): void
    {
        $this->assertNull( Elements::robots( '' ) );
        $this->assertNull( Elements::robots( 'noarchive' ) );
        $this->assertSame( ['type' => 'robots', 'data' => ['index' => 'noindex', 'follow' => 'follow'], 'files' => []], Elements::robots( 'NoIndex , Follow' ) );
        $this->assertSame( ['type' => 'robots', 'data' => ['index' => 'index', 'follow' => 'nofollow'], 'files' => []], Elements::robots( 'index,nofollow' ) );
        $this->assertSame( ['type' => 'robots', 'data' => ['index' => 'noindex', 'follow' => 'nofollow'], 'files' => []], Elements::robots( 'None' ) );
        $this->assertSame( ['type' => 'robots', 'data' => ['index' => 'index', 'follow' => 'follow'], 'files' => []], Elements::robots( 'all' ) );
        $this->assertSame( ['type' => 'robots', 'data' => ['index' => 'noindex', 'follow' => 'follow'], 'files' => []], Elements::robots( 'all, noindex' ) );
        $this->assertSame( ['index' => 'noindex'], Elements::robots( 'noindex, index' )['data'] ?? null );
        $this->assertSame( ['follow' => 'nofollow'], Elements::robots( 'follow, nofollow' )['data'] ?? null );
    }



    /**
     * Returns the write statements executed by the function.
     *
     * @return array<int, string> SQL statements without selects
     */
    protected function writeQueries( \Closure $fn ): array
    {
        $queries = [];
        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $db->listen( function( $query ) use ( &$queries ) {
            if( !str_starts_with( $query->sql, 'select' ) ) {
                $queries[] = $this->sql( $query->sql );
            }
        } );

        $fn();

        return $queries;
    }
}
