<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;


/**
 * Classifies the Joomla menu items by what they show.
 *
 * Objects of the class are what a Joomla menu item shows, parsed once from its type and link. The parsed links are
 * cached per menu item and parsed again if the type or link of the menu item changes, see of().
 */
class MenuItem
{
    /** Kinds of the menu items */
    public const KIND_FOLDER = 'folder';
    public const KIND_LINK = 'link';
    public const KIND_ARTICLE = 'article';
    public const KIND_CATEGORY = 'category';
    public const KIND_CATEGORIES = 'categories';
    /** Kind of the menu items of other views, components and types */
    public const KIND_OTHER = '';

    /** Kinds of the menu items showing a category or listing its subcategories */
    public const CATEGORY_KINDS = [self::KIND_CATEGORY, self::KIND_CATEGORIES];

    /** Kinds of the menu items of the views of the articles component with ID by view */
    public const VIEW_KINDS = [
        self::VIEW_ARTICLE => self::KIND_ARTICLE,
        self::VIEW_CATEGORY => self::KIND_CATEGORY,
        self::VIEW_CATEGORIES => self::KIND_CATEGORIES,
    ];

    /** Types of the menu items of the components, URLs and aliases of other menu items */
    public const TYPE_COMPONENT = 'component';
    public const TYPE_URL = 'url';
    public const TYPE_ALIAS = 'alias';

    /** Views of the articles component */
    public const VIEW_ARTICLE = 'article';
    public const VIEW_CATEGORY = 'category';
    public const VIEW_CATEGORIES = 'categories';
    public const VIEW_FEATURED = 'featured';
    public const VIEW_ARCHIVE = 'archive';

    /** Views showing a category or listing its subcategories */
    public const CATEGORY_VIEWS = [self::VIEW_CATEGORY, self::VIEW_CATEGORIES];

    /** Views without ID showing the articles of all categories */
    public const VIEWS_WITHOUT_ID = [self::VIEW_FEATURED, self::VIEW_ARCHIVE];

    /** Layout of the menu items without explicit layout */
    public const LAYOUT_DEFAULT = 'default';
    /** Blog layout of the category menu items */
    public const LAYOUT_BLOG = 'blog';

    /** Query parameter of the Joomla links containing the ID of the menu item */
    public const ITEM_ID = 'Itemid';

    /** Menu item types imported as pages without content */
    protected const FOLDER_TYPES = ['heading', 'separator'];

    /** Menu item types imported as link pages */
    public const LINK_TYPES = [self::TYPE_URL, self::TYPE_ALIAS];

    /** Links of URL menu items which are used as parents of their children */
    protected const EMPTY_LINKS = ['', '#'];

    /** @var \WeakMap<\stdClass, array{0: mixed, 1: mixed, 2: self}>|null Parsed links with the type and link they were parsed from by menu item */
    private static ?\WeakMap $parsed = null;


    /**
     * Initializes the object.
     *
     * @param string $kind Kind of the menu item, one of the KIND_* constants
     * @param int|null $id ID of the article or category or NULL if there's none
     * @param string|null $view View of the articles component like "article" or "featured" or NULL if the menu item shows none
     * @param string $layout Layout of the view like "blog" or an empty string for the default layout
     */
    public function __construct(
        public readonly string $kind,
        public readonly ?int $id = null,
        public readonly ?string $view = null,
        public readonly string $layout = ''
    ) {
    }


    /**
     * Parses what the menu item shows.
     *
     * Headings, separators and URL menu items without URL are folders, the other URL and alias menu items are links.
     * Menu items of the article, category and categories views of the articles component get the ID of the article
     * or category. Lists of the root category have no ID because it's 1 in the database but 0 or missing in the links
     * of most menu items. Other views like the featured articles are of kind KIND_OTHER.
     *
     * The parsed link is cached for the menu item as long as its type and link don't change.
     */
    public static function of( \stdClass $menuItem ): self
    {
        $cache = self::$parsed ??= new \WeakMap();

        $type = $menuItem->type ?? null;
        $link = $menuItem->link ?? null;

        if( isset( $cache[$menuItem] ) && $cache[$menuItem][0] === $type && $cache[$menuItem][1] === $link ) {
            return $cache[$menuItem][2];
        }

        $parsed = self::parse( $menuItem );
        $cache[$menuItem] = [$type, $link, $parsed];

        return $parsed;
    }


    /**
     * Forgets the parsed links of all menu items, e.g. of a previous run of the command.
     */
    public static function reset(): void
    {
        self::$parsed = null;
    }


    /**
     * Parses what the menu item shows from its type and link.
     */
    protected static function parse( \stdClass $menuItem ): self
    {
        $type = self::type( $menuItem );

        if( self::folderType( $menuItem ) ) {
            return new self( self::KIND_FOLDER );
        }

        if( in_array( $type, self::LINK_TYPES, true ) ) {
            return new self( self::KIND_LINK );
        }

        // the query is parsed once, it contains the view, the ID and the layout, other types than components show no view
        $query = self::query( $menuItem );
        $view = $type === self::TYPE_COMPONENT ? self::queryView( $query ) : null;
        $layout = is_string( $value = $query['layout'] ?? null ) ? self::normalLayout( $value ) : '';

        if( ( $kind = self::VIEW_KINDS[(string) $view] ?? null ) === null ) {
            return new self( self::KIND_OTHER, null, $view, $layout );
        }

        $id = Uri::id( $query['id'] ?? null );
        // the list of the subcategories of the root category lists all categories
        $valid = $id > 0 && ( $kind !== self::KIND_CATEGORIES || $id !== Row::ROOT_ID );

        return new self( $kind, $valid ? $id : null, $view, $layout );
    }


    /**
     * Returns the ID of the article the parsed menu item shows.
     *
     * @return int|null Article ID or NULL if the menu item shows no article
     */
    public function articleId(): ?int
    {
        return $this->kind === self::KIND_ARTICLE ? $this->id : null;
    }


    /**
     * Returns the ID of the category the parsed menu item shows or lists the subcategories of.
     *
     * @return int|null Category ID or NULL if the menu item shows no category or lists the root category
     */
    public function categoryId(): ?int
    {
        return in_array( $this->kind, self::CATEGORY_KINDS, true ) ? $this->id : null;
    }


    /**
     * Returns the query parameters of the link of the menu item.
     *
     * @param \stdClass|null $menuItem Menu item or NULL if there's none
     * @return array<int|string, mixed> Query parameters like "option", "view", "id" and "layout"
     */
    public static function query( ?\stdClass $menuItem ): array
    {
        return Uri::query( (string) parse_url( (string) ( $menuItem->link ?? '' ), PHP_URL_QUERY ) );
    }


    /**
     * Returns the view of the articles component the menu item shows.
     *
     * Menu items of other types like URLs aren't views of the articles component even if their links are.
     *
     * @param \stdClass|null $menuItem Menu item or NULL if there's none
     * @return string|null View like "article" or "category" or NULL if the menu item doesn't show a view of the articles component
     */
    public static function view( ?\stdClass $menuItem ): ?string
    {
        return $menuItem ? self::of( $menuItem )->view : null;
    }


    /**
     * Tests if Joomla builds the URLs of the articles, categories and views without ID from the menu item.
     *
     * These are the menu items showing categories, the featured articles or the archive and the home menu items.
     */
    public static function routing( \stdClass $menuItem ): bool
    {
        return in_array( self::view( $menuItem ), [...self::CATEGORY_VIEWS, ...self::VIEWS_WITHOUT_ID], true ) || self::home( $menuItem );
    }


    /**
     * Returns the type of the menu item, menu items without type are components like in Joomla.
     *
     * @return string Type like "component", "url", "alias", "heading" or "separator"
     */
    public static function type( \stdClass $menuItem ): string
    {
        return (string) ( $menuItem->type ?? self::TYPE_COMPONENT );
    }


    /**
     * Returns the layout of the view the menu item shows.
     *
     * @param \stdClass|null $menuItem Menu item or NULL if there's none
     * @return string Layout like "blog" or an empty string if the menu item uses the default layout or shows no view
     */
    public static function layout( ?\stdClass $menuItem ): string
    {
        return $menuItem ? self::of( $menuItem )->layout : '';
    }


    /**
     * Returns the layout like Joomla compares it, the default layout is the same as none.
     *
     * @param string $layout Layout like "blog" or "default"
     * @return string Layout or an empty string for the default layout
     */
    public static function normalLayout( string $layout ): string
    {
        return $layout === self::LAYOUT_DEFAULT ? '' : $layout;
    }


    /**
     * Returns the ID of the article a menu item shows.
     *
     * @return int|null Article ID or NULL if the menu item shows no article
     */
    public static function article( \stdClass $menuItem ): ?int
    {
        return self::of( $menuItem )->articleId();
    }


    /**
     * Returns the ID of the category a menu item shows or lists the subcategories of.
     *
     * @return int|null Category ID or NULL if the menu item shows no category or lists the root category
     */
    public static function category( \stdClass $menuItem ): ?int
    {
        return self::of( $menuItem )->categoryId();
    }


    /**
     * Tests if the menu item is a home menu item, there's one for each language.
     */
    public static function home( \stdClass $menuItem ): bool
    {
        return !empty( $menuItem->home );
    }


    /**
     * Returns the menu item unless it's a home menu item, whose page is the home page.
     *
     * @return \stdClass|null Menu item or NULL if there's none or it's a home menu item
     */
    public static function withoutHome( ?\stdClass $menuItem ): ?\stdClass
    {
        return $menuItem && !self::home( $menuItem ) ? $menuItem : null;
    }


    /**
     * Returns the URL path Joomla routes the menu item to, the home menu item has none.
     *
     * Menu items without path use their alias or the slug of their title. The routes of the articles and categories
     * start with this path, so they have no prefix for the home menu item. The URL paths of the pages of the menu items
     * are returned by Paths::itemPath(), which uses the alias for home menu items instead.
     */
    public static function path( \stdClass $menuItem ): string
    {
        if( self::home( $menuItem ) ) {
            return '';
        }

        return trim( (string) ( $menuItem->path ?? '' ), '/' ) ?: Row::aliasOrSlug( $menuItem );
    }


    /**
     * Tests if the query parameters of a menu item link are the ones of the articles component.
     *
     * @param array<int|string, mixed> $query Query parameters like "option" and "view"
     */
    public static function contentComponent( array $query ): bool
    {
        return ( $query['option'] ?? null ) === Extensions::COMPONENT_CONTENT;
    }


    /**
     * Returns the view of the articles component from the query parameters of a menu item link.
     *
     * @param array<int|string, mixed> $query Query parameters like "option" and "view"
     * @return string|null View like "article" or NULL if the link isn't one of the articles component
     */
    public static function queryView( array $query ): ?string
    {
        $view = $query['view'] ?? null;
        return self::contentComponent( $query ) && is_string( $view ) ? $view : null;
    }


    /**
     * Tests if the menu item is imported as folder page.
     *
     * Besides headings and separators, URL menu items without URL or with "#" are used as parents of their children.
     */
    public static function folderType( \stdClass $menuItem ): bool
    {
        $type = self::type( $menuItem );
        $link = trim( (string) ( $menuItem->link ?? '' ) );
        return in_array( $type, self::FOLDER_TYPES, true ) || ( $type === self::TYPE_URL && in_array( $link, self::EMPTY_LINKS, true ) );
    }
}
