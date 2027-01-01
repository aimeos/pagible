<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;


class UploadsTest extends CoreTestAbstract
{
    public function testExtensionAllowed()
    {
        $this->assertSame( 'jpg', Uploads::extension( 'jpg' ) );
        $this->assertSame( 'pdf', Uploads::extension( 'PDF' ) );
        $this->assertSame( 'tar', Uploads::extension( '.tar' ) );
    }


    public function testExtensionEmpty()
    {
        $this->assertSame( 'bin', Uploads::extension( null ) );
        $this->assertSame( 'bin', Uploads::extension( '' ) );
        $this->assertSame( 'bin', Uploads::extension( '..' ) );
    }


    public function testExtensionOf()
    {
        $this->assertSame( 'jpg', Uploads::extensionOf( 'image/jpeg' ) );
        $this->assertSame( 'mp4', Uploads::extensionOf( 'video/mp4' ) );
        $this->assertSame( 'mov', Uploads::extensionOf( 'video/quicktime' ) );
        $this->assertSame( 'bin', Uploads::extensionOf( 'text/html' ) );
        $this->assertSame( 'bin', Uploads::extensionOf( 'x/unknown' ) );
    }


    public function testMimetypeOf()
    {
        $this->assertSame( 'video/mp4', Uploads::mimetypeOf( 'a/b.mp4' ) );
        $this->assertSame( 'video/3gpp', Uploads::mimetypeOf( 'b.3GP' ) );
        $this->assertSame( 'video/quicktime', Uploads::mimetypeOf( 'b.mov' ) );
        $this->assertSame( 'image/webp', Uploads::mimetypeOf( 'b.webp' ) );
        $this->assertSame( 'application/octet-stream', Uploads::mimetypeOf( 'b' ) );
    }


    public function testExtensionNeutralized()
    {
        $this->assertSame( 'bin', Uploads::extension( 'php' ) );
        $this->assertSame( 'bin', Uploads::extension( 'PHP5' ) );
        $this->assertSame( 'bin', Uploads::extension( 'phtml' ) );
        $this->assertSame( 'bin', Uploads::extension( 'phar' ) );
        $this->assertSame( 'bin', Uploads::extension( 'asp' ) );
        $this->assertSame( 'bin', Uploads::extension( 'aspx' ) );
        $this->assertSame( 'bin', Uploads::extension( 'jsp' ) );
        $this->assertSame( 'bin', Uploads::extension( 'html' ) );
        $this->assertSame( 'bin', Uploads::extension( 'xhtml' ) );
        $this->assertSame( 'bin', Uploads::extension( 'htaccess' ) );
        $this->assertSame( 'bin', Uploads::extension( 'cgi' ) );
        $this->assertSame( 'bin', Uploads::extension( 'pl' ) );
    }


    public function testExtensionNeutralizedCss()
    {
        $this->assertSame( 'bin', Uploads::extension( 'css' ) );
        $this->assertSame( 'bin', Uploads::extension( 'CSS' ) );
        $this->assertSame( 'scss', Uploads::extension( 'scss' ) );
    }


    public function testExtensionNeutralizedXml()
    {
        $this->assertSame( 'bin', Uploads::extension( 'xml' ) );
        $this->assertSame( 'bin', Uploads::extension( 'XML' ) );
        $this->assertSame( 'bin', Uploads::extension( 'xsl' ) );
        $this->assertSame( 'bin', Uploads::extension( 'xslt' ) );
        $this->assertSame( 'bin', Uploads::extension( 'xht' ) );
        $this->assertSame( 'bin', Uploads::extension( 'xbl' ) );
        $this->assertSame( 'bin', Uploads::extension( 'xul' ) );
        $this->assertSame( 'bin', Uploads::extension( 'rdf' ) );
        $this->assertSame( 'bin', Uploads::extension( 'svgz' ) );
        $this->assertSame( 'svg', Uploads::extension( 'svg' ) );
    }


    public function testCheckUploadAllowed()
    {
        $upload = UploadedFile::fake()->image( 'test.jpg', 100, 100 );

        $this->expectNotToPerformAssertions();
        Uploads::checkUpload( $upload );
    }


    public function testCheckUploadSizeExceeded()
    {
        config()->set( 'cms.upload.filesize', 0.001 ); // ~1 KB

        $upload = UploadedFile::fake()->create( 'test.pdf', 100, 'application/pdf' );

        $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
        Uploads::checkUpload( $upload );
    }


    public function testCheckMimetypeAllowed()
    {
        $this->expectNotToPerformAssertions();

        Uploads::checkMimetype( 'image/png' );
        Uploads::checkMimetype( 'audio/mpeg' );
        Uploads::checkMimetype( 'video/mp4' );
        Uploads::checkMimetype( 'text/plain' );
        Uploads::checkMimetype( 'application/pdf' );
        Uploads::checkMimetype( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' );
        Uploads::checkMimetype( 'application/zip' );
        Uploads::checkMimetype( 'application/gzip' );
    }


    public function testCheckMimetypeRejected()
    {
        $this->assertThrows( fn() => Uploads::checkMimetype( 'application/x-httpd-php' ), \Aimeos\Cms\Exceptions\InvalidInputException::class );
        $this->assertThrows( fn() => Uploads::checkMimetype( 'application/x-executable' ), \Aimeos\Cms\Exceptions\InvalidInputException::class );
        $this->assertThrows( fn() => Uploads::checkMimetype( 'application/x-sharedlib' ), \Aimeos\Cms\Exceptions\InvalidInputException::class );
    }


    public function testMimetypeRejectsPathTraversal()
    {
        // A crafted path must be rejected before any disk read so its mime type
        // (and existence) can't be probed outside the intended directory.
        foreach( ['cms/test/../other/secret.jpg', 'cms/test/..\\x.jpg', "cms/test/x.jpg\0"] as $path )
        {
            try {
                Uploads::mimetype( $path );
                $this->fail( sprintf( 'Expected exception for path "%s"', $path ) );
            } catch( \Aimeos\Cms\Exception $e ) {
                $this->assertEquals( 'Invalid file path', $e->getMessage() );
            }
        }
    }


    public function testMimetypeReadsValidPath()
    {
        Storage::fake( 'public' );
        $id = ( new \Aimeos\Cms\Models\File() )->newUniqueId();
        $path = 'cms/test/' . $id . '/hello.txt';
        Storage::disk( 'public' )->put( $path, 'hello world, plain text content' );

        $this->assertEquals( 'text/plain', Uploads::mimetype( $path ) );
    }


    public function testMimetypeRejectsAnotherTenantBeforeReading()
    {
        Storage::fake( 'public' );
        Storage::disk( 'public' )->put( 'cms/other/secret.txt', 'secret' );

        $this->expectException( \Aimeos\Cms\Exception::class );
        $this->expectExceptionMessage( 'Invalid file path' );

        Uploads::mimetype( 'cms/other/secret.txt' );
    }


    public function testCheckPixelsIgnoresFrames()
    {
        $max = config( 'cms.upload.maxpixels' );
        config( ['cms.upload.maxpixels' => 100] );

        try
        {
            // only the canvas of 10x10 pixels is checked, animations exceeding the limit decode their first frame
            Uploads::checkPixels( UploadedFile::fake()->createWithContent( 'anim.gif', self::gif( 6 ) ) );
            Uploads::checkPixels( UploadedFile::fake()->createWithContent( 'anim.webp', self::webp( 6 ) ) );

            config( ['cms.upload.maxpixels' => 99] );

            $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
            $this->expectExceptionMessage( 'Image exceeds the maximum size of 99 pixels' );

            Uploads::checkPixels( UploadedFile::fake()->createWithContent( 'anim.gif', self::gif( 1 ) ) );
        }
        finally
        {
            config( ['cms.upload.maxpixels' => $max] );
        }
    }


    public function testDecodeFramesCountsGifFrames()
    {
        $max = config( 'cms.upload.maxpixels' );
        config( ['cms.upload.maxpixels' => 500] );

        try
        {
            // 10x10 pixels with 5 frames are within the limit, 6 frames exceed it
            $this->assertTrue( Uploads::decodeFrames( UploadedFile::fake()->createWithContent( 'ok.gif', self::gif( 5 ) ) ) );
            $this->assertFalse( Uploads::decodeFrames( UploadedFile::fake()->createWithContent( 'anim.gif', self::gif( 6 ) ) ) );
        }
        finally
        {
            config( ['cms.upload.maxpixels' => $max] );
        }
    }


    public function testDecodeFramesCountsWebpFrames()
    {
        $max = config( 'cms.upload.maxpixels' );
        config( ['cms.upload.maxpixels' => 500] );

        try
        {
            $this->assertTrue( Uploads::decodeFrames( UploadedFile::fake()->createWithContent( 'ok.webp', self::webp( 5 ) ) ) );
            $this->assertFalse( Uploads::decodeFrames( UploadedFile::fake()->createWithContent( 'anim.webp', self::webp( 6 ) ) ) );
        }
        finally
        {
            config( ['cms.upload.maxpixels' => $max] );
        }
    }


    public function testDecodeFramesLimitsFrameCount()
    {
        $max = Uploads::MAX_FRAMES;

        // 10x10 pixels per frame are far below the pixel limit, only the number of frames is exceeded
        $this->assertTrue( Uploads::decodeFrames( UploadedFile::fake()->createWithContent( 'ok.gif', self::gifStructure( $max ) ) ) );
        $this->assertFalse( Uploads::decodeFrames( UploadedFile::fake()->createWithContent( 'anim.gif', self::gifStructure( $max + 1 ) ) ) );
        $this->assertTrue( Uploads::decodeFrames( UploadedFile::fake()->createWithContent( 'ok.webp', self::webp( $max ) ) ) );
        $this->assertFalse( Uploads::decodeFrames( UploadedFile::fake()->createWithContent( 'anim.webp', self::webp( $max + 1 ) ) ) );
    }


    public function testImageDecodesFirstFrameOfLargeAnimations()
    {
        $max = config( 'cms.upload.maxpixels' );
        config( ['cms.upload.maxpixels' => 500] );

        try
        {
            $managers = [\Intervention\Image\ImageManager::gd()];

            if( extension_loaded( 'imagick' ) ) {
                $managers[] = \Intervention\Image\ImageManager::imagick();
            }

            foreach( $managers as $manager )
            {
                $this->assertCount( 5, Uploads::image( $manager, UploadedFile::fake()->createWithContent( 'ok.gif', self::gif( 5 ) ) ) );

                $image = Uploads::image( $manager, UploadedFile::fake()->createWithContent( 'anim.gif', self::gif( 6 ) ) );

                $this->assertCount( 1, $image );
                $this->assertEquals( [10, 10], [$image->width(), $image->height()] );
            }
        }
        finally
        {
            config( ['cms.upload.maxpixels' => $max] );
        }
    }


    public function testImageRejectsLargeWebpAnimationsWithImagick()
    {
        if( !extension_loaded( 'imagick' ) ) {
            $this->markTestSkipped( 'Imagick extension is not available' );
        }

        $max = config( 'cms.upload.maxpixels' );
        config( ['cms.upload.maxpixels' => 500] );

        try
        {
            $anim = new \Imagick();

            for( $i = 0; $i < 6; $i++ )
            {
                $frame = new \Imagick();
                $frame->newImage( 10, 10, new \ImagickPixel( $i % 2 ? 'red' : 'blue' ) );
                $frame->setImageFormat( 'webp' );
                $anim->addImage( $frame );
            }

            $anim->setFormat( 'webp' );
            $manager = \Intervention\Image\ImageManager::imagick();

            // ImageMagick would decode all frames of animated WebP images
            $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
            $this->expectExceptionMessage( 'Animation exceeds the maximum size of 500 pixels' );

            Uploads::image( $manager, UploadedFile::fake()->createWithContent( 'anim.webp', $anim->getImagesBlob() ) );
        }
        finally
        {
            config( ['cms.upload.maxpixels' => $max] );
        }
    }


    /**
     * Returns an animated 10x10 GIF image with the given number of frames.
     */
    public static function gif( int $frames ) : string
    {
        $manager = \Intervention\Image\ImageManager::gd();
        $image = $manager->animate( function( $animation ) use ( $manager, $frames ) {
            for( $i = 0; $i < $frames; $i++ ) {
                $animation->add( $manager->create( 10, 10 )->fill( $i % 2 ? 'ff0000' : '0000ff' ), 0.1 );
            }
        } );

        return (string) $image->toGif();
    }


    /**
     * Returns an animated 10x10 GIF image structure with the given number of image descriptors.
     */
    protected static function gifStructure( int $frames ) : string
    {
        $frame = "\x2C\x00\x00\x00\x00\x0A\x00\x0A\x00\x00" . "\x02\x02\x44\x01\x00";
        return "GIF89a\x0A\x00\x0A\x00\x80\x00\x00" . "\x00\x00\x00\xFF\xFF\xFF" . str_repeat( $frame, $frames ) . "\x3B";
    }


    /**
     * Returns an animated 10x10 WebP image structure with the given number of frame chunks.
     */
    protected static function webp( int $frames ) : string
    {
        $chunk = fn( string $type, string $data ) => $type . pack( 'V', strlen( $data ) ) . $data . ( strlen( $data ) % 2 ? "\x00" : '' );
        $data = $chunk( 'VP8X', "\x02\x00\x00\x00\x09\x00\x00\x09\x00\x00" )
            . $chunk( 'ANIM', "\x00\x00\x00\x00\x00\x00" )
            . str_repeat( $chunk( 'ANMF', str_repeat( "\x00", 17 ) ), $frames );

        return 'RIFF' . pack( 'V', strlen( $data ) + 4 ) . 'WEBP' . $data;
    }
}
