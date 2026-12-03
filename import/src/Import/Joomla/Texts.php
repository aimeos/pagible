<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

use Aimeos\Cms\Import\Tags;


/**
 * Keeps the texts of the Joomla articles imported next per chunk by ChunkCache and returns the images used by them.
 *
 * Also converts the image values of the Joomla articles, categories and media fields, see images(), imagePath() and source().
 *
 * The texts of other articles are fetched on first use and kept until the next chunk is prefetched. Extras
 * keeps the tags and custom field values the same way.
 */
class Texts
{
    /** Image field of the articles shown in the lists of the articles */
    public const INTRO_IMAGE = 'image_intro';
    /** Image field of the articles shown on the article pages */
    public const ARTICLE_IMAGE = 'image_fulltext';
    /** Option of the categories with their image */
    public const CATEGORY_IMAGE = 'image';
    /** Suffix of the keys of the alternative text of the article and category images, e.g. "image_intro_alt" */
    public const IMAGE_ALT_SUFFIX = '_alt';
    /** Option of the categories with the alternative text of their image */
    public const CATEGORY_IMAGE_ALT = self::CATEGORY_IMAGE . self::IMAGE_ALT_SUFFIX;

    /** Start of the suffix of the Joomla 4+ media field values */
    protected const IMAGE_SUFFIX = '#joomlaImage://';

    /** Message shown if the text of an article which wasn't prefetched is fetched on its own */
    protected const UNFETCHED = '  Fetched the text of article "%s" on its own because it wasn\'t prefetched';

    /** @var ChunkCache<\stdClass> Text rows of the articles of the current chunk and of the ones fetched on their own */
    protected ChunkCache $texts;


    /**
     * Initializes the object.
     *
     * @param Reader $reader Reader for the Joomla database
     * @param Origin $origin Removes the directory of Joomla sites in subdirectories from the image sources like the import of the images
     * @param \Closure(string): void|null $debug Shows a debug message, e.g. if a text is fetched on its own, or NULL to ignore them
     */
    public function __construct( Reader $reader, protected Origin $origin, ?\Closure $debug = null )
    {
        $this->texts = new ChunkCache( fn( array $ids ) => $reader->texts( $ids ), self::UNFETCHED, $debug );
    }


    /**
     * Fetches the texts of the Joomla articles imported next at once.
     *
     * The texts of the former chunk are discarded, the ones of these articles fetched before are kept.
     *
     * @param array<int|string> $ids IDs of the articles
     */
    public function prefetch( array $ids ): void
    {
        $this->texts->prefetch( $ids );
    }


    /**
     * Returns the paths of the images used by the texts of the articles which are kept.
     *
     * All texts of the articles passed to prefetch() are kept until the next chunk is prefetched, so their images are complete.
     *
     * @param array<int|string> $ids IDs of the articles
     * @return array<int, string> Unique paths of the full text images and the images in the texts, the intro images
     *  are only shown on the pages of teasers, which are rare, so they are fetched when used
     */
    public function imagePaths( array $ids ): array
    {
        $paths = [];

        foreach( $ids as $id )
        {
            if( !( $row = $this->texts->kept( $id ) ) ) {
                continue;
            }

            $html = Value::text( $row->introtext ?? null ) . Value::text( $row->fulltext ?? null );
            array_push( $paths, ...$this->paths( Value::decode( $row->images ?? null )[self::ARTICLE_IMAGE] ?? null, $html ) );
        }

        return array_values( array_unique( array_filter( $paths, fn( $path ) => $path !== '' ) ) );
    }


    /**
     * Returns the paths of the image and the images in the description of the categories.
     *
     * @param iterable<\stdClass> $categories Joomla categories
     * @return array<int, string> Unique paths of the images like the ones returned by imagePaths()
     */
    public function categoryImagePaths( iterable $categories ): array
    {
        $paths = [];

        foreach( $categories as $category )
        {
            array_push( $paths, ...$this->paths( Row::params( $category )[self::CATEGORY_IMAGE] ?? null, Value::text( $category->description ?? null ) ) );
        }

        return array_values( array_unique( array_filter( $paths, fn( $path ) => $path !== '' ) ) );
    }


    /**
     * Returns the paths of the image and the images in the text of an article or category.
     *
     * The image is the raw option value because imageSource() removes the suffix of the Joomla 4+ media field
     * like images() and Pages::categoryElements().
     *
     * @param mixed $image Image option value of the article or category
     * @param string $html Text of the article or category
     * @return array<int, string> Paths of the images, empty strings for no or inline images
     */
    protected function paths( mixed $image, string $html ): array
    {
        return [is_string( $image ) ? $this->imageSource( $image ) : '', ...array_map( $this->origin->fileSource( ... ), Html::sources( $html ) )];
    }


    /**
     * Returns the source of the image of an article or category like the ones of the images in the texts.
     *
     * The suffix of the Joomla 4+ media field is removed and the source is relative to the base URL of the files
     * if it's a file of the Joomla site, see Origin::fileSource(), so the prefetched files are found again.
     *
     * @param string $value Image value like "/joomla/images/a.jpg#joomlaImage://local-images/a.jpg" or "https://example.com/joomla/images/a.jpg"
     * @return string Source like "/images/a.jpg" or an empty string if there's no image or it's an inline image
     */
    public function imageSource( string $value ): string
    {
        return ( $path = self::source( $value ) ) !== '' ? $this->origin->fileSource( $path ) : '';
    }


    /**
     * Returns the decoded images column of the Joomla article.
     *
     * The suffix of the Joomla 4+ media field, e.g. "#joomlaImage://local-images/a.jpg?width=800&height=600", is removed from the image paths.
     *
     * @param \stdClass|null $article Joomla article or NULL if there's none
     * @return array<string, mixed>
     */
    public static function images( ?\stdClass $article ): array
    {
        $images = Value::decode( $article->images ?? null );

        foreach( [self::INTRO_IMAGE, self::ARTICLE_IMAGE] as $name )
        {
            $path = $images[$name] ?? null;

            if( is_string( $path ) ) {
                $images[$name] = self::imagePath( $path );
            }
        }

        return $images;
    }


    /**
     * Returns the image path without the suffix of the Joomla 4+ media field.
     *
     * @param string $value Image value like "images/a.jpg#joomlaImage://local-images/a.jpg?width=800&height=600"
     * @return string Image path like "images/a.jpg"
     */
    public static function imagePath( string $value ): string
    {
        $pos = strpos( $value, self::IMAGE_SUFFIX );
        return $pos !== false ? substr( $value, 0, $pos ) : $value;
    }


    /**
     * Returns the normalized source of an image value or HTML image source.
     *
     * The suffix of the Joomla 4+ media field is removed and the source is trimmed. Inline images
     * aren't files and are skipped like by the other importers because they can be very large.
     *
     * @param string $value Decoded image value like " images/a.jpg#joomlaImage://local-images/a.jpg"
     * @return string Source like "images/a.jpg" or an empty string if there's no image or it's an inline image
     */
    public static function source( string $value ): string
    {
        $src = trim( self::imagePath( $value ) );
        return $src !== '' && !Tags::inline( $src ) ? $src : '';
    }


    /**
     * Returns the intro and full text, the decoded images, links and options of the Joomla article.
     *
     * The texts of articles which weren't prefetched are fetched on their own and kept until the next chunk is prefetched.
     *
     * @param int|string $id ID of the article
     * @return Text Text of the article, an empty one if there's no text row, e.g. of deleted articles
     */
    public function text( int|string $id ): Text
    {
        return ( $row = $this->texts->get( $id ) ) ? Text::of( $row ) : new Text();
    }
}
