<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import;

use Aimeos\Cms\Utils;
use Illuminate\Support\Str;


/**
 * Builds Pagible content elements for the importers.
 *
 * ContentElements: content elements and IDs of the files they use
 *
 * @phpstan-type ContentElements array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}
 */
class Elements
{
    /** Maximum length of page titles and meta keywords */
    public const TITLE_SIZE = 254;
    /** Maximum length of meta descriptions, shown completely by search engines */
    public const DESCRIPTION_SIZE = 159;
    /** Maximum length of social media titles, shown completely by social networks */
    public const SOCIAL_TITLE_SIZE = 59;
    /** Maximum number of stable element IDs remembered by stableId() */
    protected const STABLE_SIZE = 50000;

    /** @var array<string, bool> Element IDs returned by stableId() in the order of their last use */
    protected static array $stable = [];


    /**
     * Returns the content consisting of the elements, which use no files.
     *
     * @param array<string, mixed> ...$elements Content elements
     * @return ContentElements Content elements without file IDs
     */
    public static function content( array ...$elements ): array
    {
        return ['elements' => array_values( $elements ), 'fileIds' => []];
    }


    /**
     * Returns a content element of the main group.
     *
     * @param string $type Element type
     * @param array<string, mixed> $data Element data
     * @return array<string, mixed> Content element
     */
    public static function create( string $type, array $data ): array
    {
        return [
            'id' => Utils::uid(),
            'type' => $type,
            'group' => 'main',
            'data' => $data,
        ];
    }


    /**
     * Returns a stable element ID in the format of Utils::uid() derived from the hash.
     *
     * The same hash always results in the same ID, so links to elements can be rewritten
     * independently of the order the elements are imported in. The ID is remembered, so comparing
     * the content of the imported pages takes it into account, see stable().
     *
     * @param string $hash Binary hash of at least six bytes identifying the element
     * @return string Element ID with six characters whose first one is a letter
     */
    public static function stableId( string $hash ): string
    {
        $id = self::uidFormat( $hash );

        // the ID is moved to the end, so the IDs used last are kept
        unset( self::$stable[$id] );
        self::$stable[$id] = true;
        self::$stable = Database::limit( self::$stable, static::STABLE_SIZE );

        return $id;
    }


    /**
     * Tests if the element ID has been returned by stableId() recently.
     *
     * Other element IDs are random and change with each import, so they are ignored when the content of
     * the imported pages is compared. Stable IDs are compared, so pages imported before get them once.
     * The stable IDs used longer ago are forgotten in large imports, which ignores them like random ones.
     *
     * @param mixed $id Element ID
     * @return bool TRUE if the ID is stable, FALSE if it's random or unknown
     */
    public static function stable( mixed $id ): bool
    {
        return is_string( $id ) && isset( self::$stable[$id] );
    }


    /**
     * Returns the ID in the format of Utils::uid() derived from the hash.
     *
     * @param string $hash Binary hash of at least six bytes
     * @return string ID with six characters whose first one is a letter
     */
    protected static function uidFormat( string $hash ): string
    {
        $base64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
        // the same format as the IDs of Utils::uid() whose first character is a letter
        $id = $base64[ord( $hash[0] ) % 52];

        for( $i = 1; $i < 6; $i++ ) {
            $id .= $base64[ord( $hash[$i] ) & 63];
        }

        return $id;
    }


    /**
     * Returns a reference to a file for the element data.
     *
     * @param string $id File ID
     * @return array{id: string, type: string} File reference
     */
    public static function file( string $id ): array
    {
        return ['id' => $id, 'type' => 'file'];
    }


    /**
     * Returns an image element referencing the file.
     *
     * @param string $fileId File ID
     * @return array<string, mixed> Content element
     */
    public static function image( string $fileId ): array
    {
        return self::create( 'image', ['file' => self::file( $fileId )] );
    }


    /**
     * Returns the content of a single element of the type referencing the file, e.g. an audio, file or video element.
     *
     * @param string $type Element type
     * @param string $fileId File ID
     * @return ContentElements Content with the element and the file ID
     */
    public static function fileContent( string $type, string $fileId ): array
    {
        return ['elements' => [self::create( $type, ['file' => self::file( $fileId )] )], 'fileIds' => [$fileId]];
    }


    /**
     * Returns the content of an image or image-text element for the file.
     *
     * @param string|null $fileId File ID or NULL if the image couldn't be imported
     * @param string $text Text next to the image or empty for an image element
     * @return ContentElements|null Content or NULL without file
     */
    public static function imageContent( ?string $fileId, string $text = '' ): ?array
    {
        if( !$fileId ) {
            return null;
        }

        $element = $text !== ''
            ? self::create( 'image-text', ['text' => $text, 'file' => self::file( $fileId )] )
            : self::image( $fileId );

        return ['elements' => [$element], 'fileIds' => [$fileId]];
    }


    /**
     * Returns the meta data of the page with the meta tags, social media texts and image, canonical URL and robots settings.
     *
     * @param string $description Meta description, the meta tags are left out without description
     * @param string $keywords Comma separated meta keywords
     * @param string|null $socialTitle Social media title or NULL to leave out the social media texts and image
     * @param string $socialDescription Social media description
     * @param string|null $fileId ID of the social media image
     * @param string|null $canonical Validated canonical URL or NULL to leave it out
     * @param string $robots Comma separated robots values like "noindex, follow"
     * @return array<string, array{type: string, data: array<string, mixed>, files: array<int, string>}> Meta data keyed by type
     */
    public static function meta( string $description, string $keywords = '', ?string $socialTitle = null, string $socialDescription = '',
        ?string $fileId = null, ?string $canonical = null, string $robots = '' ): array
    {
        $meta = array_filter( ['meta-tags' => self::metaTags( $description, $keywords )] );

        if( $socialTitle !== null ) {
            $meta['social-media'] = self::socialMedia( $socialTitle, $socialDescription, $fileId );
        }

        if( $canonical !== null ) {
            $meta['canonical'] = self::canonical( $canonical );
        }

        if( $robots = self::robots( $robots ) ) {
            $meta['robots'] = $robots;
        }

        return $meta;
    }


    /**
     * Returns the meta tags of the page with the description and the keywords.
     *
     * @param string $description Meta description, the whitespace is collapsed and long descriptions are shortened
     * @param string $keywords Comma separated meta keywords, long ones are shortened
     * @return array{type: string, data: array<string, string>, files: array<int, string>}|null Meta tags or NULL without description
     */
    public static function metaTags( string $description, string $keywords = '' ): ?array
    {
        $description = Tags::collapse( $description );

        // the description is required by the meta tags
        if( $description === '' ) {
            return null;
        }

        return ['type' => 'meta-tags', 'data' => array_filter( [
            'description' => Str::limit( $description, self::DESCRIPTION_SIZE, '…', true ),
            'keywords' => Str::limit( trim( $keywords ), self::TITLE_SIZE, '…', true ),
        ] ), 'files' => []];
    }


    /**
     * Returns the social media texts and image of the page.
     *
     * @param string $title Social media title, long titles are shortened
     * @param string $description Social media description, the whitespace is collapsed and long descriptions are shortened
     * @param string|null $fileId ID of the social media image
     * @return array{type: string, data: array<string, mixed>, files: array<int, string>} Social media element
     */
    public static function socialMedia( string $title, string $description, ?string $fileId = null ): array
    {
        return ['type' => 'social-media', 'data' => array_filter( [
            'title' => Str::limit( $title, self::SOCIAL_TITLE_SIZE, '…', true ),
            'description' => Str::limit( Tags::collapse( $description ), self::DESCRIPTION_SIZE, '…', true ),
            'file' => $fileId ? self::file( $fileId ) : null,
        ] ), 'files' => $fileId ? [$fileId] : []];
    }


    /**
     * Returns the canonical URL of the page.
     *
     * @param string $url Validated canonical URL
     * @return array{type: string, data: array<string, string>, files: array<int, string>} Canonical element
     */
    public static function canonical( string $url ): array
    {
        return ['type' => 'canonical', 'data' => ['url' => $url], 'files' => []];
    }


    /**
     * Tests if the URL can be used as canonical URL of the imported page.
     *
     * Like the "url" field of the canonical element, absolute HTTP(S) URLs and paths of the site are valid. Other
     * schemes like "javascript:", protocol-relative URLs and paths with whitespace or "/../" segments aren't.
     *
     * @param string $url Decoded canonical URL
     * @param bool $relative TRUE if paths starting with "/" are valid, FALSE if they point to the old site
     */
    public static function isCanonical( string $url, bool $relative = true ): bool
    {
        if( $url === '' || !Utils::isValidUrl( $url, strict: false ) ) {
            return false;
        }

        return preg_match( '#^https?://#i', $url ) || $relative && str_starts_with( $url, '/' );
    }


    /**
     * Returns the robots settings of the page.
     *
     * @param string $robots Comma separated robots values like "noindex, follow", "none" or "all"
     * @return array{type: string, data: array<string, string>, files: array<int, string>}|null Robots settings or NULL if neither indexing nor following is set
     */
    public static function robots( string $robots ): ?array
    {
        $robots = array_map( 'trim', explode( ',', strtolower( $robots ) ) );
        // "none" is short for "noindex, nofollow" and "all" for "index, follow", the negative values win like for search engines
        $robots = array_merge( $robots, in_array( 'none', $robots, true ) ? ['noindex', 'nofollow'] : [], in_array( 'all', $robots, true ) ? ['index', 'follow'] : [] );
        $data = array_filter( [
            'index' => in_array( 'noindex', $robots, true ) ? 'noindex' : ( in_array( 'index', $robots, true ) ? 'index' : null ),
            'follow' => in_array( 'nofollow', $robots, true ) ? 'nofollow' : ( in_array( 'follow', $robots, true ) ? 'follow' : null ),
        ] );

        return $data ? ['type' => 'robots', 'data' => $data, 'files' => []] : null;
    }


    /**
     * Merges content parts into one content in their order.
     *
     * @param array{elements?: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null ...$contents Content parts, NULL parts are skipped
     * @return ContentElements Merged content with unique file IDs
     */
    public static function merge( ?array ...$contents ): array
    {
        $contents = array_filter( $contents );
        $elements = array_merge( ...array_map( fn( $content ) => $content['elements'] ?? [], $contents ) );
        $fileIds = array_merge( ...array_map( fn( $content ) => $content['fileIds'] ?? [], $contents ) );

        return ['elements' => $elements, 'fileIds' => array_values( array_unique( $fileIds ) )];
    }
}
