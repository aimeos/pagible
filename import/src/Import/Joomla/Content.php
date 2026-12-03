<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Html as BaseHtml;


/**
 * Builds the content elements of the Joomla articles and categories like Joomla renders them.
 *
 * The content plugins prepare the texts, the module shortcodes and e-mail addresses are handled by Prepare
 * and the custom fields are rendered by Fields. The custom fields, tags and links are shown around the text
 * and the links to Joomla pages are replaced by the URL paths of the imported pages.
 *
 * @phpstan-import-type ContentElements from Elements
 */
class Content
{
    /** Tags of all languages are shown */
    protected const TAGS_ALL = 'all';
    /** Tags of the current language and for all languages are shown */
    protected const TAGS_CURRENT = 'current_language';
    /** Option of the tags component containing the languages of the shown tags */
    protected const TAGS_LANGUAGE = 'tag_list_language_filter';
    /** CSS classes of the lists of the links and the tags */
    protected const LINKS_CLASS = 'links';
    protected const TAGS_CLASS = 'tags';


    /**
     * Initializes the object.
     *
     * @param Site $site Settings of the Joomla site with the enabled plugins and the options of the tags component
     * @param BaseHtml $html Converts the HTML into content elements
     * @param Links $links Replaces the links to Joomla pages by the URL paths of the imported pages
     * @param Extras $extras Fetches the public tags of the articles and categories
     * @param Fields $fields Selects and renders the custom fields of the articles and categories
     * @param Prepare $preparer Replaces the module shortcodes and cloaks the e-mail addresses
     */
    public function __construct(
        protected Site $site,
        protected BaseHtml $html,
        protected Links $links,
        protected Extras $extras,
        protected Fields $fields,
        protected Prepare $preparer
    ) {
    }


    /**
     * Returns the rendering of the article text with the values of the custom fields Joomla shows for the article.
     *
     * @param string $language Joomla language tag the article is shown in
     * @param int $itemId ID of the menu item Joomla shows the article in, 0 for none
     */
    public function articleRendering( \stdClass $article, string $language, int $itemId ): Rendering
    {
        return Rendering::article( $this->fields->articleValues( $article, $language ), $language, $itemId, 'article ' . Row::label( $article ) );
    }


    /**
     * Returns the rendering of the category page with the values of the custom fields Joomla shows for the category.
     *
     * @param int $itemId ID of the menu item Joomla shows the category in, 0 for none
     */
    public function categoryRendering( \stdClass $category, int $itemId ): Rendering
    {
        return Rendering::category( $this->fields->categoryValues( $category ), Row::language( $category ), $itemId, 'category ' . Row::label( $category ) );
    }


    /**
     * Returns the rendering of the category description with the values of the custom fields of its field shortcodes.
     *
     * Joomla replaces the field shortcodes of the description without checking the categories of the fields.
     *
     * @param int $itemId ID of the menu item Joomla shows the category in, 0 for none
     */
    public function descriptionRendering( \stdClass $category, int $itemId ): Rendering
    {
        return Rendering::category( $this->fields->descriptionValues( $category ), Row::language( $category ), $itemId, 'category ' . Row::label( $category ) );
    }


    /**
     * Returns the list of the public tags of the article.
     *
     * @param string $language Joomla language tag the article is shown in
     * @return ContentElements|null Content or NULL if there are no public tags
     */
    public function articleTags( \stdClass $article, string $language ): ?array
    {
        return $this->tagContent( $this->extras->articleTags( $article->id ), $language );
    }


    /**
     * Returns the list of the public tags of the category.
     *
     * @return ContentElements|null Content or NULL if there are no public tags
     */
    public function categoryTags( \stdClass $category ): ?array
    {
        return $this->tagContent( $this->extras->categoryTags( $category->id ), Row::language( $category ) );
    }


    /**
     * Returns the content elements of an article text or category description.
     *
     * The page breaks of articles are replaced by headings, the shortcodes of the content plugins by their output
     * (teasers keep their page breaks, see Rendering::teaser()),
     * the e-mail addresses are linked or unlinked like the "Content - Email Cloaking" plugin does and the links to Joomla
     * pages are replaced by the URL paths of the imported pages.
     *
     * @param Rendering $rendering Article text or category description, its field values, language and menu item
     * @return ContentElements|null Content or NULL if there's no text
     */
    public function content( string $html, Rendering $rendering ): ?array
    {
        if( trim( $html ) === '' ) {
            return null;
        }

        return $this->elements( $this->prepare( $html, $rendering ), $rendering->language );
    }


    /**
     * Returns the custom fields Joomla shows at the position of the article or category page.
     *
     * The content plugins replace the shortcodes in editor and text area fields, but not the ones of the fields.
     *
     * @param int $position Position of the fields, one of the Fields constants
     * @param Rendering $rendering Article or category page with the values of the custom fields shown for it, its language and menu item
     * @return ContentElements|null Content or NULL if there are no fields
     */
    public function fieldContent( int $position, Rendering $rendering ): ?array
    {
        $html = $this->fields->position( $position, $rendering );

        return $html !== '' ? $this->elements( $html, $rendering->language ) : null;
    }


    /**
     * Returns the list of the links of the article, which are entered in the "Images and Links" tab.
     *
     * Links to Joomla pages are replaced by the URL paths of the imported pages, see LinkPositions::links() for
     * the links themselves. Like Joomla, the content plugins don't change the links. The "rel" attributes
     * are the ones the sanitized HTML keeps for links opening a new window, Joomla also adds "nofollow".
     *
     * @param array<string, mixed> $urls Decoded links of the article with the keys "urla", "urlatext", "targeta", "urlb", etc.
     * @param array<string, mixed> $options Options of the article page with the default targets "targeta", "targetb" and "targetc"
     * @param string $language Joomla language tag of the article or Languages::ALL
     * @return ContentElements|null Content or NULL if there are no links
     */
    public function linkContent( array $urls, array $options, string $language ): ?array
    {
        $items = array_map( fn( $link ) => Markup::link( $link['url'], $link['label'], $link['newWindow'] ), LinkPositions::links( $urls, $options ) );

        return $items ? $this->elements( Markup::list( $items, self::LINKS_CLASS ), $language ) : null;
    }


    /**
     * Prepares the HTML of an article text or category description by the content plugins like Joomla.
     *
     * The shortcodes are replaced, the page breaks of articles become headings and the e-mail addresses are cloaked.
     * Joomla prepares category descriptions twice, so the shortcodes in the output of the first run are replaced too.
     *
     * @param Rendering $rendering Article text or category description, its field values, language and menu item
     * @return string Prepared HTML
     */
    protected function prepare( string $html, Rendering $rendering ): string
    {
        $html = $this->prepareOnce( $html, $rendering );
        return $rendering->preparedTwice() ? $this->prepareOnce( $html, $rendering ) : $html;
    }


    /**
     * Prepares the HTML once by the content plugins, see Prepare::prepare().
     *
     * @param Rendering $rendering Article text or category description, its field values, language and menu item
     * @return string Prepared HTML
     */
    protected function prepareOnce( string $html, Rendering $rendering ): string
    {
        // only the page breaks of articles are shown as pages
        $fields = fn( Shortcode $shortcode ) => $this->fields->shortcode( $shortcode, $rendering );
        return $this->preparer->prepare( $html, $rendering, $fields, $rendering->pageBreaks() );
    }


    /**
     * Returns the content elements of the HTML whose links to Joomla pages are replaced.
     *
     * @param string $language Joomla language tag of the content the links are resolved in
     * @return ContentElements Content elements and IDs of the used files
     */
    protected function elements( string $html, string $language ): array
    {
        return $this->html->elements( $this->links->replace( $html, $language ) );
    }


    /**
     * Returns the list of the public tags of the article or category.
     *
     * The tags component can show only the tags of the current language or of a configured one and the ones for all languages.
     *
     * @param list<\stdClass> $tags Public Joomla tags with title, access level and language
     * @param string $language Joomla language tag of the article or category
     * @return ContentElements|null Content or NULL if there are no shown tags
     */
    protected function tagContent( array $tags, string $language ): ?array
    {
        $items = [];
        $filter = $this->tagFilter();

        foreach( $tags as $tag )
        {
            $tagLanguage = Row::language( $tag );

            $shown = match( $filter ) {
                self::TAGS_ALL => true,
                self::TAGS_CURRENT => $this->site->inPageLanguage( $tagLanguage, $language ),
                default => in_array( $tagLanguage, [Languages::ALL, $filter], true ),
            };

            if( $shown ) {
                $items[] = e( Row::title( $tag ) );
            }
        }

        return $items ? $this->elements( Markup::list( $items, self::TAGS_CLASS ), $language ) : null;
    }


    /**
     * Returns the languages of the tags the tags component shows.
     *
     * @return string One of the TAGS_* constants or a Joomla language tag
     */
    protected function tagFilter(): string
    {
        $params = $this->site->extensions->componentParams( Extensions::COMPONENT_TAGS );
        return Value::string( $params[self::TAGS_LANGUAGE] ?? null ) ?: self::TAGS_ALL;
    }
}
