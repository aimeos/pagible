<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Exceptions\InvalidInputException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Symfony\Component\Mime\MimeTypes;


/**
 * Validation and handling of uploaded files, their MIME types and contents.
 */
class Uploads
{
    /**
     * Maximum number of animation frames decoded, larger animations decode only their first frame.
     */
    public const MAX_FRAMES = 1000;

    /**
     * MIME types of file extensions which are mapped to other types by default.
     */
    private const MIMETYPES = ['3gp' => 'video/3gpp', 'mp4' => 'video/mp4'];


    /**
     * Determines the MIME type of a file located at the given path or URL.
     *
     * @param string $path The file path or URL
     * @param string $disk Logical CMS disk ("public" or "private") of a stored file
     * @return string The MIME type of the file
     * @throws Exception If the file cannot be accessed or read
     */
    public static function mimetype( string $path, string $disk = 'public' ) : string
    {
        if( str_starts_with( $path, 'http') )
        {
            $response = SafeHttp::request( $path, ['stream' => true], ['Range' => 'bytes=0-299'] );

            if( !$response->successful() ) {
                throw new InvalidInputException( __( 'URL not accessible' ) );
            }

            $body = $response->toPsrResponse()->getBody();
            $buffer = $body->read( 300 );
            $body->close();
        }
        else
        {
            if( ( $path = FileStorage::normalizePath( $path ) ) === null ) {
                throw new Exception( __( 'Invalid file path' ) );
            }

            $stream = FileStorage::disk( $disk )->readStream( $path );

            if( !$stream ) {
                throw new Exception( __( 'File not accessible' ) );
            }

            $buffer = fread( $stream, 300 );
            fclose( $stream );

            if( $buffer === false ) {
                throw new Exception( __( 'File not readable' ) );
            }
        }

        $finfo = new \finfo( FILEINFO_MIME_TYPE );

        if( ( $mime = $finfo->buffer( $buffer ) ) === false ) {
            throw new Exception( __( 'Failed to get mime type' ) );
        }

        return $mime;
    }


    /**
     * Returns the MIME type of a file by its extension.
     *
     * Used for files the client stored directly, whose content isn't read by the server.
     *
     * @param string $path File path or name
     * @return string MIME type or "application/octet-stream" if the extension is unknown
     */
    public static function mimetypeOf( string $path ) : string
    {
        $ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

        return self::MIMETYPES[$ext] ?? MimeTypes::getDefault()->getMimeTypes( $ext )[0] ?? 'application/octet-stream';
    }


    /**
     * Returns the safe file extension of a MIME type.
     *
     * @param string $mime MIME type, e.g. "image/jpeg"
     * @return string File extension like "jpg" or "bin" if the type is unknown or unsafe
     */
    public static function extensionOf( string $mime ) : string
    {
        return self::extension( MimeTypes::getDefault()->getExtensions( strtolower( $mime ) )[0] ?? null );
    }


    /**
     * Returns a file extension that is safe to serve from the storage disk.
     *
     * Neutralizes dangerous uploads/restores (e.g. .php, .html, .phar) by replacing
     * extensions the web server may execute or serve as active content with "bin",
     * so user-supplied files cannot run as code or script. This includes XML formats
     * (e.g. .xml, .xsl, .rdf) because browsers render them as documents which run
     * scripts in the XHTML namespace or XSL stylesheets. Uploaded SVG files are sanitized
     * instead but compressed SVGZ files can't be, so they are neutralized too. CSS files could
     * change the whole page because its CSP allows stylesheets from the own origin.
     *
     * @param string|null $ext File extension (without leading dot)
     * @return string Safe file extension
     */
    public static function extension( ?string $ext ) : string
    {
        $ext = strtolower( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $ext ) ) ?: 'bin';

        return match( true ) {
            in_array( $ext, ['htaccess', 'cgi', 'pht', 'phtml', 'phar', 'pl'], true ),
            $ext === 'css',
            in_array( $ext, ['xml', 'xsl', 'xslt', 'xht', 'xbl', 'xul', 'rdf', 'svgz'], true ),
            str_starts_with( $ext, 'php' ),
            str_starts_with( $ext, 'asp' ),
            str_starts_with( $ext, 'jsp' ),
            str_contains( $ext, 'htm' ) => 'bin',
            default => $ext,
        };
    }


    /**
     * Rejects MIME types which aren't allowed for uploads.
     *
     * @param string $mime MIME type to check
     * @param string $label Name of the checked item used in the error message
     * @param string $prefix Additionally required MIME type prefix, e.g. "image/"
     * @throws InvalidInputException If the MIME type isn't allowed
     */
    public static function checkMimetype( string $mime, string $label = 'File', string $prefix = '' ) : void
    {
        $allowed = config( 'cms.upload.mimetypes', [] );

        if( !str_starts_with( $mime, $prefix ) || $allowed && !Str::startsWith( $mime, $allowed ) ) {
            throw new InvalidInputException( __( ':label type ":mime" not allowed, permitted types: :types',
                ['label' => $label, 'mime' => $mime, 'types' => implode( ', ', $allowed )] ) );
        }
    }


    /**
     * Returns the configured maximum upload size in MB.
     *
     * @return float Maximum size in MB, zero or more
     */
    public static function maxMegabytes() : float
    {
        return max( 0, (float) config( 'cms.upload.filesize', 50 ) );
    }


    /**
     * Returns the configured maximum number of image pixels.
     *
     * @return int Maximum pixels, one or more
     */
    public static function maxPixels() : int
    {
        return max( 1, (int) config( 'cms.upload.maxpixels', 4096 * 4096 ) );
    }


    /**
     * Returns the configured maximum upload size in bytes.
     *
     * @return int Maximum size in bytes, zero or more
     */
    public static function maxSize() : int
    {
        return (int) ( self::maxMegabytes() * 1024 * 1024 );
    }


    /**
     * Writes binary content into a temporary upload and passes it to the callback.
     *
     * The temporary file is removed again after the callback returns.
     *
     * @param string $binary File content
     * @param string $filename Client file name of the upload
     * @param string|null $mime Client MIME type or NULL to guess it from the content
     * @param \Closure(UploadedFile): mixed $fn Receives the temporary upload
     * @return mixed Return value of the callback
     * @throws Exception If the temporary file can't be written
     */
    public static function upload( string $binary, string $filename, ?string $mime, \Closure $fn ) : mixed
    {
        if( ( $path = tempnam( sys_get_temp_dir(), 'cms' ) ) === false || file_put_contents( $path, $binary ) === false )
        {
            if( $path !== false ) {
                @unlink( $path );
            }

            throw new Exception( __( 'Unable to create temporary file' ) );
        }

        try {
            return $fn( new UploadedFile( $path, $filename, $mime, null, true ) );
        } finally {
            @unlink( $path );
        }
    }


    /**
     * Decompresses gzip content up to the maximum upload size, other content is returned unchanged.
     *
     * @param string $content Raw or gzip-compressed content
     * @return string Decompressed content
     * @throws InvalidInputException If the decompressed content exceeds the maximum upload size
     */
    public static function gunzip( string $content ) : string
    {
        if( !str_starts_with( $content, "\x1f\x8b" ) ) {
            return $content;
        }

        $max = self::maxSize();
        $result = @gzdecode( $content, $max + 1 );

        if( $result === false || strlen( $result ) > $max ) {
            throw new InvalidInputException( __( 'Decompressed SVG exceeds the maximum upload size' ) );
        }

        return $result;
    }


    /**
     * Sanitizes SVG/SVGZ content, returns NULL for non-SVG or invalid input.
     *
     * @param mixed $content Raw SVG or gzip-compressed SVGZ content
     * @return string|null Sanitized content (re-compressed if input was SVGZ), or NULL on failure
     */
    public static function cleanSvg( mixed $content ) : string|null
    {
        if( !$content || !is_string( $content ) ) {
            return null;
        }

        $isZip = str_starts_with( $content, "\x1f\x8b" );
        $sanitizer = new \enshrined\svgSanitize\Sanitizer();

        if( !( $content = self::gunzip( $content ) ) || !( $clean = $sanitizer->sanitize( $content ) ) ) {
            return null;
        }

        return ( $isZip ? gzencode( $clean ) : $clean ) ?: null;
    }


    /**
     * Validates a primary or preview upload before storage or image decoding.
     */
    public static function checkUpload( UploadedFile $upload, bool $preview = false ) : void
    {
        $label = $preview ? __( 'Preview' ) : __( 'File' );

        if( !$upload->isValid() ) {
            throw new InvalidInputException( __( 'Invalid :label upload', ['label' => strtolower( $label )] ) );
        }

        if( $upload->getSize() > self::maxSize() ) {
            throw new InvalidInputException( __( ':label size of :size MB exceeds the maximum of :max MB',
                ['label' => $label, 'size' => round( $upload->getSize() / 1024 / 1024, 3 ), 'max' => self::maxMegabytes()] ) );
        }

        $mime = (string) $upload->getMimeType();

        self::checkMimetype( $mime, $label, $preview ? 'image/' : '' );
    }


    /**
     * Rejects raster images whose decoded dimensions exceed the configured limit.
     *
     * @param mixed $resource Uploaded image or stream resource of a downloaded temporary file
     */
    public static function checkPixels( mixed $resource ) : void
    {
        $info = self::info( self::path( $resource ) );
        $max = self::maxPixels();

        if( $info[1] < 1 || $info[0] < 1 || $info[0] > intdiv( $max, $info[1] ) ) {
            throw new InvalidInputException( __( 'Image exceeds the maximum size of :max pixels', ['max' => $max] ) );
        }
    }


    /**
     * Tests if all frames of the image can be decoded within the configured number of pixels.
     *
     * Animations are decoded into one image of the full size per frame and each frame
     * adds a fixed overhead, so the number of frames is limited separately.
     *
     * @param mixed $resource Uploaded image or stream resource of a downloaded temporary file
     * @return bool TRUE if all frames can be decoded, FALSE if only the first frame should be
     */
    public static function decodeFrames( mixed $resource ) : bool
    {
        $info = self::info( $path = self::path( $resource ) );
        $frames = self::frames( $path, $info[2] );

        return $frames <= self::MAX_FRAMES && $info[0] * $info[1] <= intdiv( self::maxPixels(), $frames );
    }


    /**
     * Reads the image after checking its size and decodes only the first frame of too large animations.
     *
     * @param ImageManager $manager Image manager whose driver decodes the image
     * @param mixed $resource Uploaded image or stream resource of a downloaded temporary file
     * @return ImageInterface Image with all frames or only the first one
     * @throws InvalidInputException If the image is invalid or too large
     */
    public static function image( ImageManager $manager, mixed $resource ) : ImageInterface
    {
        self::checkPixels( $resource );

        $path = self::path( $resource );

        if( self::decodeFrames( $resource ) ) {
            return $manager->read( $path );
        }

        if( !( $manager->driver() instanceof ImagickDriver ) ) {
            // GD decodes only the first frame of GIF images and can't decode animated WebP images at all
            return ImageManager::withDriver( $manager->driver()::class, decodeAnimation: false )->read( $path );
        }

        // ImageMagick decodes all frames of animated WebP images even if only the first one is requested
        if( self::info( $path )[2] !== IMAGETYPE_GIF ) {
            throw new InvalidInputException( __( 'Animation exceeds the maximum size of :max pixels', ['max' => self::maxPixels()] ) );
        }

        $imagick = new \Imagick();
        $imagick->readImage( $path . '[0]' );

        return $manager->read( $imagick );
    }


    /**
     * Returns the size of the upright image as shown by browsers without decoding it.
     *
     * @param mixed $resource Uploaded file or stream resource of a downloaded temporary file
     * @return array{int, int}|null Width and height in pixels or NULL if the file is no pixel image
     */
    public static function size( mixed $resource ) : ?array
    {
        $info = @getimagesize( $path = self::path( $resource ) );

        // SVG images are only supported by newer PHP versions and their size can use other units
        if( !$info || $info[0] < 1 || $info[1] < 1 || $info['mime'] === 'image/svg+xml' ) {
            return null;
        }

        $exif = $info[2] === IMAGETYPE_JPEG && function_exists( 'exif_read_data' ) ? @exif_read_data( $path ) : [];
        // the orientations from 5 to 8 are rotated by 90 degrees
        $rotated = in_array( $exif['Orientation'] ?? 1, [5, 6, 7, 8] );

        return $rotated ? [$info[1], $info[0]] : [$info[0], $info[1]];
    }


    /**
     * Returns the width, height and type of the image without decoding it.
     *
     * @param string $path Path to the image file
     * @return array{0: int, 1: int, 2: int} Width, height and image type constant
     * @throws InvalidInputException If the file is no valid image
     */
    protected static function info( string $path ) : array
    {
        if( !( $info = @getimagesize( $path ) ) ) {
            throw new InvalidInputException( __( 'Invalid image' ) );
        }

        return [(int) $info[0], (int) $info[1], (int) $info[2]];
    }


    /**
     * Returns the local path of the uploaded image or temporary file.
     *
     * @param mixed $resource Uploaded image or stream resource of a downloaded temporary file
     * @return string Path to the image file
     * @throws InvalidInputException If the resource has no local path
     */
    protected static function path( mixed $resource ) : string
    {
        $path = $resource instanceof UploadedFile ? $resource->getRealPath() : null;

        if( is_resource( $resource ) ) {
            $path = stream_get_meta_data( $resource )['uri'] ?? null;
        }

        if( !is_string( $path ) || $path === '' ) {
            throw new InvalidInputException( __( 'Invalid image' ) );
        }

        return $path;
    }


    /**
     * Returns the number of frames of animated GIF and WebP images without decoding them.
     *
     * @param string $path Path to the image file
     * @param int $type Image type constant returned by getimagesize()
     * @return int Number of frames, at least one
     */
    protected static function frames( string $path, int $type ) : int
    {
        if( !in_array( $type, [IMAGETYPE_GIF, IMAGETYPE_WEBP], true ) || !( $fh = @fopen( $path, 'rb' ) ) ) {
            return 1;
        }

        try {
            return max( 1, $type === IMAGETYPE_GIF ? self::gifFrames( $fh ) : self::webpFrames( $fh ) );
        } finally {
            fclose( $fh );
        }
    }


    /**
     * Counts the image descriptors of a GIF image by skipping over its blocks.
     *
     * @param resource $fh File handle of the GIF image
     * @return int Number of frames found until the end or the first invalid block
     */
    protected static function gifFrames( $fh ) : int
    {
        // header and logical screen descriptor
        if( strlen( $head = (string) fread( $fh, 13 ) ) !== 13 || !str_starts_with( $head, 'GIF' ) ) {
            return 0;
        }

        $count = 0;
        $flags = ord( $head[10] );

        // global color table
        if( ( $flags & 0x80 ) && fseek( $fh, 3 << ( ( $flags & 0x07 ) + 1 ), SEEK_CUR ) !== 0 ) {
            return 0;
        }

        while( ( $byte = fread( $fh, 1 ) ) !== false && strlen( $byte ) === 1 )
        {
            if( $byte === "\x21" ) // extension: label followed by sub-blocks
            {
                if( fseek( $fh, 1, SEEK_CUR ) !== 0 ) {
                    break;
                }
            }
            elseif( $byte === "\x2C" ) // image descriptor, local color table and LZW code size followed by sub-blocks
            {
                if( strlen( $desc = (string) fread( $fh, 9 ) ) !== 9 ) {
                    break;
                }

                $flags = ord( $desc[8] );
                $skip = ( $flags & 0x80 ? 3 << ( ( $flags & 0x07 ) + 1 ) : 0 ) + 1;

                if( fseek( $fh, $skip, SEEK_CUR ) !== 0 ) {
                    break;
                }

                $count++;
            }
            else // trailer or invalid data
            {
                break;
            }

            // sub-blocks until the zero length terminator
            while( ( $len = fread( $fh, 1 ) ) !== false && strlen( $len ) === 1 && $len !== "\x00" )
            {
                if( fseek( $fh, ord( $len ), SEEK_CUR ) !== 0 ) {
                    break 2;
                }
            }
        }

        return $count;
    }


    /**
     * Counts the animation frame chunks of a WebP image.
     *
     * @param resource $fh File handle of the WebP image
     * @return int Number of ANMF chunks
     */
    protected static function webpFrames( $fh ) : int
    {
        if( strlen( $head = (string) fread( $fh, 12 ) ) !== 12 || !str_starts_with( $head, 'RIFF' ) || substr( $head, 8 ) !== 'WEBP' ) {
            return 0;
        }

        $count = 0;

        while( strlen( $chunk = (string) fread( $fh, 8 ) ) === 8 )
        {
            if( substr( $chunk, 0, 4 ) === 'ANMF' ) {
                $count++;
            }

            // chunk data is padded to an even size
            $size = (int) ( unpack( 'V', $chunk, 4 ) ?: [1 => 0] )[1];

            if( fseek( $fh, $size + ( $size & 1 ), SEEK_CUR ) !== 0 ) {
                break;
            }
        }

        return $count;
    }
}
