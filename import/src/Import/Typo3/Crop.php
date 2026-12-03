<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Typo3;


/**
 * Reads the crop areas of TYPO3 file references.
 */
class Crop
{
    /**
     * Returns the area of the image shown by TYPO3 relative to the image size or NULL if the whole image is shown.
     *
     * TYPO3 8 and newer store the crop areas of the variants as JSON like
     * {"default":{"cropArea":{"x":0.1,"y":0,"width":0.8,"height":1}}}, the "default" variant is used.
     *
     * @param object $ref sys_file_reference record
     * @return array{x: float, y: float, width: float, height: float}|null Crop area or NULL if the image isn't cropped
     */
    public static function area( object $ref ): ?array
    {
        $config = json_decode( (string) ( get_object_vars( $ref )['crop'] ?? '' ), true );

        if( !is_array( $config ) ) {
            return null;
        }

        $variant = $config['default'] ?? reset( $config );
        $area = is_array( $variant ) ? $variant['cropArea'] ?? null : null;

        if( !is_array( $area ) ) {
            return null;
        }

        $values = [];

        foreach( ['x', 'y', 'width', 'height'] as $key )
        {
            if( !is_numeric( $area[$key] ?? null ) || ( $value = (float) $area[$key] ) < 0 || $value > 1 ) {
                return null;
            }

            $values[$key] = round( $value, 4 );
        }

        // areas reaching beyond the image like by rounding errors are cut at its edges like the image processing does
        $values['width'] = round( min( $values['width'], 1 - $values['x'] ), 4 );
        $values['height'] = round( min( $values['height'], 1 - $values['y'] ), 4 );

        if( $values['width'] <= 0 || $values['height'] <= 0 || $values === ['x' => 0.0, 'y' => 0.0, 'width' => 1.0, 'height' => 1.0] ) {
            return null;
        }

        return $values;
    }


    /**
     * Returns the key of the file for the path and crop area, cropped images are separate files.
     *
     * @param array{x: float, y: float, width: float, height: float}|null $crop Crop area relative to the image size
     */
    public static function key( string $path, ?array $crop ): string
    {
        return $crop ? $path . '#crop=' . implode( ',', $crop ) : $path;
    }
}
