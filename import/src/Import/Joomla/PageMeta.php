<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

use Aimeos\Cms\Import\Elements;


/**
 * Builds the browser titles, the meta data and the headings of the pages of the Joomla articles, categories and menu items.
 *
 * The headings are the ones Joomla shows above the articles and categories, the page heading of the menu item and the title.
 *
 * @phpstan-import-type ContentElements from Elements
 */
final readonly class PageMeta
{
    /** Option of the menu item with the browser page title */
    public const PAGE_TITLE = 'page_title';
    /** Option of the article with its browser page title */
    protected const ARTICLE_PAGE_TITLE = 'article_page_title';
    /** Options of the menu item with the meta description and keywords */
    protected const META_DESCRIPTION = 'menu-meta_description';
    protected const META_KEYWORDS = 'menu-meta_keywords';
    /** Option of the menu item and meta data key of the articles and categories with the robots instructions */
    protected const ROBOTS = 'robots';
    /** Option showing the title of articles and home pages */
    protected const ARTICLE_TITLE = 'show_title';
    /** Option showing the title of categories */
    protected const CATEGORY_TITLE = 'show_category_title';
    /** Option of the menu item with the page heading */
    protected const PAGE_HEADING = 'page_heading';


    /**
     * Initializes the object.
     *
     * @param Site $site Settings of the Joomla site with the meta descriptions of the content languages
     */
    public function __construct( protected Site $site )
    {
    }


    /**
     * Returns the browser title of the article page.
     *
     * Only the options of the menu item linking to the article are used, not the ones of the category menu item.
     *
     * @param string $articleTitle Title of the article
     * @param array<string, mixed> $attribs Options of the article
     * @param Display $display Menu item linking to the article if there's one
     * @return string Browser title
     */
    public function articleTitle( string $articleTitle, array $attribs, Display $display ): string
    {
        $item = $display->item;
        // Joomla 3 and 4 use the title of the menu item linking to the article instead of the browser title of the article
        $menuTitle = $item && $this->site->version->upTo( Version::JOOMLA_4 ) ? Row::menuTitle( $item ) : '';
        $browserTitle = Value::string( $attribs[self::ARTICLE_PAGE_TITLE] ?? null );

        return $this->title( $display->params, $menuTitle, $browserTitle, $articleTitle );
    }


    /**
     * Returns the meta data of the article or category page.
     *
     * The meta data of the article or category is used before the one of the menu item and the meta
     * description of the content language if there's none. Joomla 4+ doesn't show the meta keywords anymore.
     *
     * @param \stdClass|null $row Article, category or NULL for menu headings
     * @param array<string, mixed> $params Options of the menu item
     * @param string $language Joomla language tag the page is shown in
     * @return array<string, mixed> Meta data keyed by type
     */
    public function data( ?\stdClass $row, array $params, string $language ): array
    {
        $description = Value::firstFilled( Value::string( $row->metadesc ?? null ), Value::string( $params[self::META_DESCRIPTION] ?? null ),
            $this->site->description( $language ) );
        // Joomla 4+ doesn't show the meta keywords anymore
        $keywords = $this->site->version->upTo( Version::JOOMLA_3 )
            ? Value::firstFilled( Value::string( $row->metakey ?? null ), Value::string( $params[self::META_KEYWORDS] ?? null ) )
            : '';
        $metadata = Value::decode( $row->metadata ?? null );
        $robots = Value::firstFilled( Value::string( $metadata[self::ROBOTS] ?? null ), Value::string( $params[self::ROBOTS] ?? null ) );

        return array_filter( [
            'meta-tags' => Elements::metaTags( $description, $keywords ),
            'robots' => Elements::robots( $robots ),
        ] );
    }


    /**
     * Returns the browser title of the page.
     *
     * @param array<string, mixed> $params Options of the menu item whose page title is used first, empty if there's none
     * @param string ...$titles Titles used in this order if the menu item has no page title
     * @return string First title which isn't empty
     */
    public function title( array $params, string ...$titles ): string
    {
        return Value::firstFilled( Value::string( $params[self::PAGE_TITLE] ?? null ), ...$titles );
    }


    /**
     * Returns the headings Joomla shows above the article, the page heading of the menu item and the title.
     *
     * Articles without own menu item show the page heading of the menu item of their category. The page heading
     * of the menu item is used then, otherwise its browser title or its title.
     *
     * @param string $title Title of the article
     * @param array<string, mixed> $options Options of the page
     * @param Display $display Menu item linking to the article or the one of its category Joomla uses otherwise
     * @return list<ContentElements> Heading contents
     */
    public function articleHeadings( string $title, array $options, Display $display ): array
    {
        $menuItem = $display->menuItem();
        $pageHeading = $menuItem ? $this->pageHeading( $options, $this->menuTitle( $options, $menuItem ) ) : '';

        return $this->headings( $pageHeading, Value::enabled( $options, self::ARTICLE_TITLE ) ? $title : '' );
    }


    /**
     * Returns the page heading Joomla shows above the content of a home menu item which shows no article or category.
     *
     * The page heading of the menu item is used, otherwise its browser title or its title.
     *
     * @param array<string, mixed> $options Options of the page
     * @param \stdClass $menuItem Home menu item, e.g. showing the featured articles
     * @return list<ContentElements> Heading contents
     */
    public function homeHeadings( array $options, \stdClass $menuItem ): array
    {
        return $this->headings( $this->pageHeading( $options, $this->menuTitle( $options, $menuItem ) ), '' );
    }


    /**
     * Returns the headings Joomla shows above the category, the page heading of the menu item and the title.
     *
     * Categories without own menu item show the page heading of the menu item of their parent category. The page heading
     * of the menu item is used then, otherwise the title of the category. The subheading of the menu item is shown
     * before the category title, which is only shown if enabled, but the subheading is shown in any case.
     *
     * @param string $title Title of the category
     * @param string $subheading Subheading of the menu item or an empty string for none
     * @param array<string, mixed> $options Options of the page
     * @param Display $display Menu item linking to the category or the one of its parent category Joomla uses otherwise
     * @return list<ContentElements> Heading contents
     */
    public function categoryHeadings( string $title, string $subheading, array $options, Display $display ): array
    {
        $menuItem = $display->menuItem();
        // categories shown in the menu item of their parent category use their own title
        $default = $display->item ? $this->menuTitle( $options, $display->item ) : $title;
        $pageHeading = $menuItem ? $this->pageHeading( $options, $default ) : '';

        $shown = Value::enabled( $options, self::CATEGORY_TITLE );
        $titleHeading = match( true ) {
            $subheading === '' => $shown ? $title : '',
            $shown => $subheading . ' ' . $title,
            default => $subheading,
        };

        return $this->headings( $pageHeading, $titleHeading );
    }


    /**
     * Returns the contents of the page heading and the title heading.
     *
     * @param string $pageHeading Page heading of the menu item or an empty string if it's not shown
     * @param string $title Title of the article or category or an empty string if it's not shown
     * @return list<ContentElements> Heading contents, the title is a second level heading below the page heading
     */
    protected function headings( string $pageHeading, string $title ): array
    {
        $headings = [];

        if( $pageHeading !== '' ) {
            $headings[] = $this->heading( $pageHeading, 1 );
        }

        if( $title !== '' ) {
            $headings[] = $this->heading( $title, $headings ? 2 : 1 );
        }

        return $headings;
    }


    /**
     * Returns the content of a heading.
     *
     * @param string $title Text of the heading
     * @param int $level Level of the heading, 1 for the top level
     * @return ContentElements Heading content without files
     */
    protected function heading( string $title, int $level ): array
    {
        return Elements::content( Elements::create( 'heading', ['level' => $level, 'title' => $title] ) );
    }


    /**
     * Returns the page heading of the menu item if it's shown.
     *
     * @param array<string, mixed> $options Options of the page
     * @param string $default Page heading used if the menu item has none
     * @return string Page heading or an empty string if it's not shown
     */
    protected function pageHeading( array $options, string $default ): string
    {
        if( !Value::enabled( $options, Options::PAGE_HEADING_SHOWN, false ) ) {
            return '';
        }

        return Value::string( $options[self::PAGE_HEADING] ?? null ) ?: $default;
    }


    /**
     * Returns the browser title of the menu item or its title if it has none.
     *
     * @param array<string, mixed> $options Options of the page
     * @param \stdClass $menuItem Menu item Joomla shows the article or category in
     * @return string Browser title or title of the menu item
     */
    protected function menuTitle( array $options, \stdClass $menuItem ): string
    {
        return Value::string( $options[self::PAGE_TITLE] ?? null ) ?: Row::menuTitle( $menuItem );
    }
}
