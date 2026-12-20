<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import;

use Aimeos\Cms\Exception;
use Aimeos\Cms\Uploads;
use Intervention\Image\ImageManager;


/**
 * Prepares the downloaded images before they are stored.
 */
class Images
{
    /**
     * Crops the raster image to the area relative to the image size and returns the temporary file of the cropped image.
     *
     * Other files, images which can't be read and images exceeding the configured number of pixels are returned unchanged.
     * Only the first frame of animations exceeding the configured number of pixels is cropped.
     *
     * @param resource $resource Temporary file of the image, closed if a cropped image is returned
     * @param string $mime MIME type of the image
     * @param array{x: float, y: float, width: float, height: float} $crop Area of the image relative to its size
     * @return resource Temporary file of the cropped image which is removed when it's closed
     */
    public static function crop( $resource, string $mime, array $crop )
    {
        $tmp = stream_get_meta_data( $resource )['uri'] ?? null;

        if( !str_starts_with( $mime, 'image/' ) || $mime === 'image/svg+xml' || !is_string( $tmp ) ) {
            return $resource;
        }

        // invalid areas would crop the image to a single pixel
        foreach( ['x', 'y', 'width', 'height'] as $key )
        {
            if( !is_finite( (float) $crop[$key] ) ) {
                return $resource;
            }
        }

        try
        {
            // decoding small files declaring huge dimensions would exhaust the memory outside of the PHP limit
            $driver = '\\Intervention\\Image\\Drivers\\' . ucfirst( (string) config( 'cms.image.driver', 'gd' ) ) . '\\Driver';
            $image = Uploads::image( ImageManager::withDriver( $driver ), $resource );
            $width = $image->width();
            $height = $image->height();

            // offsets outside of the image would add empty areas and huge sizes would overflow the integer cast
            $x = min( $width - 1, (int) round( $width * max( 0, min( 1, $crop['x'] ) ) ) );
            $y = min( $height - 1, (int) round( $height * max( 0, min( 1, $crop['y'] ) ) ) );
            $w = max( 1, min( $width - $x, (int) round( $width * max( 0, min( 1, $crop['width'] ) ) ) ) );
            $h = max( 1, min( $height - $y, (int) round( $height * max( 0, min( 1, $crop['height'] ) ) ) ) );

            // re-encoding the whole image would only lose quality, metadata and animations
            if( $x === 0 && $y === 0 && $w === $width && $h === $height ) {
                return $resource;
            }

            $data = (string) $image->crop( $w, $h, $x, $y )->encodeByMediaType( $mime );
        }
        catch( \Throwable )
        {
            // images whose format isn't supported or which are too large are stored uncropped
            return $resource;
        }

        if( !( $cropped = tmpfile() ) ) {
            return $resource;
        }

        // partially written images would be stored broken
        if( fwrite( $cropped, $data ) !== strlen( $data ) )
        {
            fclose( $cropped );
            return $resource;
        }

        rewind( $cropped );
        fclose( $resource );

        return $cropped;
    }


    /**
     * Adds the XML declaration needed by fileinfo to recognize plain SVG markup.
     *
     * Also replaces the undeclared Adobe Illustrator namespace entities and converts UTF-16 files to UTF-8.
     *
     * @param resource $resource SVG file stream
     */
    public static function svg( $resource ) : void
    {
        rewind( $resource );
        $content = stream_get_contents( $resource );

        if( !is_string( $content ) ) {
            throw new Exception( __( 'Unable to read SVG file' ) );
        }

        $normalized = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $content );

        // UTF-16 files are converted because the added declaration and the replaced entities are UTF-8
        // files without BOM are detected by their first markup character, which may follow whitespace
        if( preg_match( '/^(?:\xFF\xFE|(?:[\t\n\r ]\x00)*<\x00)|^(\xFE\xFF|(?:\x00[\t\n\r ])*\x00<)/', $normalized, $m ) === 1 )
        {
            $normalized = (string) mb_convert_encoding( (string) preg_replace( '/^(?:\xFF\xFE|\xFE\xFF)/', '', $normalized ), 'UTF-8', isset( $m[1] ) ? 'UTF-16BE' : 'UTF-16LE' );
            $normalized = (string) preg_replace( '/^(\s*<\?xml\b[^>]*?\bencoding\s*=\s*)(["\'])[^"\']*\2/i', '$1"UTF-8"', $normalized );
        }

        $normalized = strtr( $normalized, [
            '&ns_extend;' => 'http://ns.adobe.com/Extensibility/1.0/',
            '&ns_ai;' => 'http://ns.adobe.com/AdobeIllustrator/10.0/',
            '&ns_graphs;' => 'http://ns.adobe.com/Graphs/1.0/',
            '&ns_vars;' => 'http://ns.adobe.com/Variables/1.0/',
            '&ns_imrep;' => 'http://ns.adobe.com/ImageReplacement/1.0/',
            '&ns_sfw;' => 'http://ns.adobe.com/SaveForWeb/1.0/',
            '&ns_custom;' => 'http://ns.adobe.com/GenericCustomNamespace/1.0/',
            '&ns_adobe_xpath;' => 'http://ns.adobe.com/AdobeXPath/1.0/',
        ] );

        if( preg_match( '/^\s*<\?xml\b/i', $normalized ) !== 1 ) {
            $normalized = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $normalized;
        }

        if( $normalized !== $content )
        {
            rewind( $resource );

            if( !ftruncate( $resource, 0 ) || fwrite( $resource, $normalized ) !== strlen( $normalized ) ) {
                throw new Exception( __( 'Unable to normalize SVG file' ) );
            }
        }

        rewind( $resource );
    }
}
