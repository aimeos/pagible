<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import;


/**
 * Reads the attributes, image sources and HTML entities of HTML tags.
 */
class Tags
{
    /** Regular expression fragment matching an image tag, a ">" in quoted attribute values doesn't end it, usable with "/" and "#" as delimiters */
    public const IMAGE_TAG = '<img\b' . Markdown::ATTRS . '>';
    /** Regular expression fragment matching an opening link tag like IMAGE_TAG, usable with "/" and "#" as delimiters */
    public const LINK_TAG = '<a\b' . Markdown::ATTRS . '>';
    /** Attributes of image tags containing the source URL, the ones of lazy loaded images first because "src" is a placeholder then, "src" must be last, see source() */
    protected const SOURCE_ATTRIBUTES = ['data-src', 'data-lazy-src', 'data-original', 'src'];


    /**
     * Returns the raw value of the attribute of the HTML tag.
     *
     * Only whole attribute names are matched, e.g. "src" doesn't match "data-src", and not inside the values of other
     * attributes. Unquoted values are allowed like in HTML and end at the first whitespace or ">", a "/" before ">" closes
     * the tag like in <img width=20/> and isn't part of the value.
     *
     * @param string $tag HTML tag like <img src="a.jpg" alt="Image"> or <img src=a.jpg>
     * @param string $name Name of the attribute like "alt"
     * @return string Value of the attribute with its HTML entities or an empty string if there's none
     */
    public static function attribute( string $tag, string $name ): string
    {
        // the attributes are tokenized, so quoted values containing "name=value" are skipped as a whole
        preg_match_all( '/([^\s"\'<>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|((?:[^\s>\/]++|\/(?!>))++)))?/', $tag, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL );

        foreach( $matches as $match )
        {
            if( strcasecmp( (string) $match[1], $name ) === 0 && ( $value = $match[2] ?? $match[3] ?? $match[4] ) !== null ) {
                return $value;
            }
        }

        return '';
    }


    /**
     * Removes the attributes from the HTML tag.
     *
     * The attributes are tokenized like in attribute(), so only whole attribute names are matched and not the
     * names inside the values of other attributes.
     *
     * @param string $tag HTML tag like <img src="a.jpg" srcset="a-2x.jpg 2x" alt="Image">
     * @param string[] $names Names of the attributes like ["src", "srcset"]
     * @return string HTML tag without the attributes like <img alt="Image"> or the unchanged tag on failure
     */
    public static function remove( string $tag, array $names ): string
    {
        $names = array_map( 'strtolower', $names );
        $first = true;

        // the first token is the tag name
        return preg_replace_callback( '/\s*([^\s"\'<>\/=]+)(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|(?:[^\s>\/]++|\/(?!>))++))?/', function( $m ) use ( $names, &$first ) {
            $keep = $first || !in_array( strtolower( $m[1] ), $names, true );
            $first = false;

            return $keep ? $m[0] : '';
        }, $tag ) ?? $tag;
    }


    /**
     * Returns the value of the attribute of the HTML tag with its HTML entities decoded.
     *
     * @param string $tag HTML tag like <img src="a.jpg" alt="A &amp; B">
     * @param string $name Name of the attribute like "alt"
     * @return string Decoded value of the attribute like "A & B" or an empty string if there's none
     */
    public static function decodedAttribute( string $tag, string $name ): string
    {
        return self::decode( self::attribute( $tag, $name ) );
    }


    /**
     * Decodes the HTML entities of a text like the value of an attribute.
     *
     * @param string $text Text with HTML entities like "A &amp; B"
     * @return string Decoded text like "A & B"
     */
    public static function decode( string $text ): string
    {
        return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }


    /**
     * Encodes the special characters of a text for HTML like the value of an attribute.
     *
     * @param string $text Text like "A & B"
     * @return string Encoded text like "A &amp; B"
     */
    public static function encode( string $text ): string
    {
        return htmlspecialchars( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }


    /**
     * Collapses all whitespace of a text into single spaces and trims it.
     *
     * @param string $text Text like " A\n  B "
     * @return string Collapsed text like "A B"
     */
    public static function collapse( string $text ): string
    {
        return trim( (string) preg_replace( '/\s+/', ' ', $text ) );
    }


    /**
     * Returns the raw source URL and alternative text of the HTML image tag.
     *
     * Lazy loaded images contain the real source in the "data-src", "data-lazy-src" or "data-original" attribute
     * and a placeholder or nothing in "src", so these attributes are preferred if they aren't empty. Placeholders
     * can be in the lazy load attributes too, so values with "data:" URIs are skipped unless "src" contains one
     * as well. Then, the "data:" URI of "src" is returned, so the importers can report the inline image.
     *
     * The image closures get the image with the link, figure or block around it, so only the attributes of the first
     * image tag are used. Otherwise, lazy load attributes of the link (e.g. data-src="#gallery" of lightboxes) or of
     * tags in the caption would be preferred over the source of the image.
     *
     * @param string $tag HTML image tag, e.g. "<img src="photo.jpg" alt="Photo">" or "<img data-src="photo.jpg" src="placeholder.gif">",
     *  or HTML containing it like "<a href="big.jpg" data-src="#gallery"><img src="photo.jpg"></a>"
     * @return array{src: string, alt: string}|null Source and alternative text with their HTML entities or NULL if the tag has no source
     */
    public static function source( string $tag ): ?array
    {
        $src = '';
        $tag = preg_match( '/' . self::IMAGE_TAG . '/i', $tag, $match ) ? $match[0] : $tag;

        foreach( self::SOURCE_ATTRIBUTES as $name )
        {
            $src = self::attribute( $tag, $name );

            if( ltrim( $src ) !== '' && !self::inline( $src ) ) {
                return ['src' => $src, 'alt' => self::attribute( $tag, 'alt' )];
            }
        }

        // "src" is the last attribute, so its "data:" URI is left as fallback for reporting the inline image
        return trim( $src ) !== '' ? ['src' => $src, 'alt' => self::attribute( $tag, 'alt' )] : null;
    }


    /**
     * Tests if the image source is a data URI containing the image instead of an URL.
     *
     * @param string $src Source of the image, leading whitespace is ignored
     */
    public static function inline( string $src ): bool
    {
        return strncasecmp( ltrim( $src ), 'data:', 5 ) === 0;
    }


    /**
     * Returns the source URL and alternative text of the HTML image tag with their HTML entities decoded.
     *
     * @param string $tag HTML image tag, e.g. "<img src="photo.jpg?w=1&amp;h=2" alt="Photo">"
     * @return array{src: string, alt: string}|null Decoded source and alternative text or NULL if the tag has no source
     */
    public static function decodedSource( string $tag ): ?array
    {
        if( !( $source = self::source( $tag ) ) ) {
            return null;
        }

        return ['src' => self::decode( $source['src'] ), 'alt' => self::decode( $source['alt'] )];
    }
}
