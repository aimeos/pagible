<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\WordPress;

use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Tags;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Utils;


/**
 * Creates the article element and the shared content of WordPress posts imported as blog articles.
 */
class Article
{
    /** Blocks used for excerpts like excerpt_remove_blocks() of WordPress including the wrapper and list item blocks */
    protected const EXCERPT_BLOCKS = 'column|columns|freeform|group|heading|html|list-item|list|media-text|paragraph|preformatted|pullquote|quote|table|verse';

    /** Maximum number of characters of the introduction including the ellipsis of shortened texts */
    protected const INTRO_LENGTH = 300;

    /**
     * Returns the article element with the introduction and the cover image of the post.
     *
     * @param string $intro Introduction text of the post
     * @param string|null $coverFileId ID of the featured image shown in the article element
     * @param string|null $previewFileId ID of the image used as preview if there's no featured image
     * @return array<string, mixed> Article element
     */
    public static function element( string $intro, ?string $coverFileId, ?string $previewFileId = null ): array
    {
        $data = ['text' => $intro];
        $files = $previewFileId ? [$previewFileId] : [];

        if( $coverFileId ) {
            $data['file'] = Elements::file( $coverFileId );
            $files = [$coverFileId];
        }

        return ['id' => Utils::uid(), 'type' => 'article', 'group' => 'main', 'files' => $files, 'data' => $data];
    }


    /**
     * Returns the shared footer references of the parent blog page of the posts.
     *
     * @param PageView $page Parent blog page of the posts
     * @return array{elements: array<int, array<string, mixed>>, elementIds: array<string>}
     */
    public static function footer( PageView $page ): array
    {
        $elements = collect( (array) $page->content )
            ->filter( fn( $item ) => ( $item->type ?? null ) === 'reference'
                && ( $item->group ?? null ) === 'footer'
                && is_string( $item->refid ?? null )
                && $item->refid !== '' )
            ->map( fn( $item ) => (array) $item )
            ->values()
            ->all();

        return [
            'elements' => $elements,
            'elementIds' => array_values( array_unique( array_column( $elements, 'refid' ) ) ),
        ];
    }


    /**
     * Returns the plain text of the post content before the "more" tag as introduction, shortened to INTRO_LENGTH characters.
     *
     * The "more" tag can contain the text of the link like "<!--more Read on-->", see get_extended() of WordPress.
     * Like wp_trim_excerpt(), blocks which aren't text like images, embeds or code and footnote references are removed
     * and longer texts are shortened after the last complete word, see wp_trim_words().
     */
    public static function intro( string $html ): string
    {
        $html = ( $parts = preg_split( '/<!--more(.*?)?-->/', $html, 2 ) ) !== false ? $parts[0] : $html;
        $html = preg_replace( '/<!--\s+wp:(?!(?:' . static::EXCERPT_BLOCKS . ')[\s\/])(' . Blocks::NAME . ')\s'
            . '(?:[^>]*?\/-->|.*?<!--\s+\/wp:\1\s+-->)/s', '', $html ) ?? $html;
        $html = preg_replace( '/<sup\b[^>]*\bdata-fn=[^>]*>.*?<\/sup>/is', '', $html ) ?? $html;
        $text = static::excerpt( $html );

        if( mb_strlen( $text ) <= static::INTRO_LENGTH ) {
            return $text;
        }

        $cut = mb_substr( $text, 0, static::INTRO_LENGTH - 1 );

        // a word cut in the middle is removed, a single long word is cut
        if( !preg_match( '/^\s/u', mb_substr( $text, static::INTRO_LENGTH - 1, 1 ) ) && preg_match( '/^(.*\S)\s+\S*$/su', $cut, $m ) ) {
            $cut = $m[1];
        }

        return rtrim( $cut ) . '…';
    }


    /**
     * Returns the plain text of the HTML with single spaces, e.g. of the manual excerpt of the post.
     */
    public static function excerpt( string $html ): string
    {
        // shortcodes are removed like by the excerpts of WordPress, otherwise the captions of images would be in the text
        // words of adjacent blocks without white space in between must remain separated
        $html = preg_replace( '/<\/(?:p|li|h[1-6]|div|td|th|blockquote|figcaption|pre)>|<br\s*\/?>/i', '$0 ', $html ) ?? $html;
        $text = strip_tags( Shortcode::strip( $html ) );
        $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

        return Tags::collapse( $text );
    }
}
