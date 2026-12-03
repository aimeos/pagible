<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;


/**
 * Builds the URL paths of the Joomla articles and categories without own menu item like the Joomla router
 * and returns the menu items it uses for them.
 *
 * Articles and categories with own menu item use the URL path of that menu item, which Paths returns. The
 * ones without use the path of the menu item of their nearest parent category or of a list of the categories
 * followed by the segments of the categories below and the article. Paths builds the URL paths of the rows
 * from these routes and UrlAssignment claims them. If the "legacy" router option is on, the URL paths are
 * built like the legacy router of Joomla 3 from the menu items selected here, which adds the ID only to the
 * first category segment.
 */
class Routes
{
    /** Pseudo view the home menu items are registered for because Joomla uses them for all views */
    protected const HOME = 'home';

    /** URL path of the articles component Joomla uses for the links without menu item */
    private const COMPONENT_PATH = 'component/content';

    /** @var array<int|string, \stdClass> Menu items of category blogs and lists by category ID */
    protected array $categoryMenuItems = [];

    /** @var array<int|string, \stdClass> Menu items listing the categories by category ID, 0 for all categories */
    protected array $listItems = [];

    /** @var array<string, \stdClass> Menu items of the views without ID like the featured articles by view and layout, e.g. "featured:blog" or "featured:" */
    protected array $viewItems = [];

    /** Home menu item Joomla uses if there's no menu item for the categories */
    protected ?\stdClass $home = null;


    /**
     * Collects the menu items used for the URLs of the articles and categories without own menu item.
     *
     * The menu items are selected by the menu rules of Joomla, see MenuRules. Only categories Joomla routes are
     * passed, which are published and guests can see, so the articles and categories below others get no URL path.
     *
     * @param CategoryTree $categories Categories Joomla routes, shared by the routes of all languages
     * @param iterable<\stdClass> $items Public menu items ordered by their position in the menu
     * @param RouteOptions $options Site-wide options of the Joomla router
     * @param MenuRules $rules Menu rules of the site from Site::menuRules(), the menu items are selected by a fresh copy of them
     */
    public function __construct( protected CategoryTree $categories, iterable $items, protected RouteOptions $options,
        MenuRules $rules )
    {
        // the rules remember the selected menu items, so menu items selected for other routes must not be known
        $rules = $rules->fresh();

        foreach( $items as $item )
        {
            // URL menu items linking to articles and categories aren't used by the Joomla router
            if( MenuItem::type( $item ) === MenuItem::TYPE_COMPONENT ) {
                $this->collect( $rules, $item );
            }
        }
    }


    /**
     * Returns the URL path of an article without own menu item.
     *
     * @param \stdClass $article Article with ID, alias and category ID
     * @return string|null URL path or NULL if Joomla has no menu item for the categories of the article
     */
    public function article( \stdClass $article ): ?string
    {
        if( ( $segment = $this->segment( $article->id, Row::storedAlias( $article ) ) ) === '' ) {
            return null;
        }

        return $this->articleRoute( Row::catId( $article ), $segment );
    }


    /**
     * Returns the URL path of a category without own menu item.
     *
     * @return string|null URL path or NULL if Joomla has no menu item for the parent categories
     */
    public function category( int $catId ): ?string
    {
        if( !( $category = $this->categories->get( $catId ) ) ) {
            return null;
        }

        // categories without alias get no URL path in both routers
        if( ( $alias = Row::storedAlias( $category ) ) === '' ) {
            return null;
        }

        return $this->categoryRoute( $catId, $category, $alias );
    }


    /**
     * Returns the URL path of the article in the category.
     *
     * @param int $catId ID of the category of the article
     * @param string $segment Segment of the article
     * @return string|null URL path or NULL if Joomla has no menu item for the categories of the article
     */
    protected function articleRoute( int $catId, string $segment ): ?string
    {
        if( $this->options->legacy ) {
            // the legacy router uses the home menu item if there's no menu item for the categories
            return $this->legacyRoute( $this->item( $catId ) ?? $this->home, $catId, MenuItem::VIEW_ARTICLE, $segment );
        }

        return $this->route( $catId, $segment ) ?? $this->homeRoute( $segment );
    }


    /**
     * Returns the URL path of the category with alias.
     *
     * @param int $catId ID of the category
     * @param \stdClass $category Routed category
     * @param string $alias Stored alias of the category
     * @return string|null URL path or NULL if Joomla has no menu item for the parent categories
     */
    protected function categoryRoute( int $catId, \stdClass $category, string $alias ): ?string
    {
        if( $this->options->legacy ) {
            return $this->legacyRoute( $this->legacyCategoryItem( $catId, (int) $category->parent_id ), $catId, MenuItem::VIEW_CATEGORY );
        }

        $segment = $this->segment( $catId, $alias );

        // Joomla uses the menu item listing the subcategories of the category if there's no nearer category menu item
        if( ( $item = $this->routedItem( $catId ) ) && $this->listsSubcategories( $item, $catId ) ) {
            return MenuItem::path( $item );
        }

        return $this->route( (int) $category->parent_id, $segment );
    }


    /**
     * Tests if the menu item is the one listing the subcategories of the category.
     *
     * @param \stdClass $item Menu item Joomla uses for the category
     * @param int $catId ID of the category
     */
    protected function listsSubcategories( \stdClass $item, int $catId ): bool
    {
        return isset( $this->listItems[$catId] ) && $this->listItems[$catId]->id === $item->id;
    }


    /**
     * Returns the menu item the legacy router of Joomla 3 uses for the category without own menu item.
     *
     * Like in the modern router, the home menu item of a category isn't used, the menu items of the parent categories are
     * used instead and there's no URL path if they have none. Otherwise, the home menu item is used if no menu item links
     * to the category or its parents.
     *
     * @param int $catId ID of the category
     * @param int $parentId ID of the parent category
     * @return \stdClass|null Menu item or NULL if there's none
     */
    protected function legacyCategoryItem( int $catId, int $parentId ): ?\stdClass
    {
        if( ( $own = $this->categoryItem( $catId ) ) && MenuItem::home( $own ) ) {
            return $this->item( $parentId );
        }

        return $this->item( $catId ) ?? $this->home;
    }


    /**
     * Returns the menu item of the category blog or list.
     *
     * @return \stdClass|null Menu item or NULL if no menu item links to the category
     */
    public function categoryItem( int $catId ): ?\stdClass
    {
        return $this->categoryMenuItems[$catId] ?? null;
    }


    /**
     * Returns the own menu item of the category blog or list, the home menu item isn't the one of the category.
     *
     * @return \stdClass|null Menu item or NULL if no menu item except the home menu item links to the category
     */
    public function ownCategoryItem( int $catId ): ?\stdClass
    {
        return MenuItem::withoutHome( $this->categoryItem( $catId ) );
    }


    /**
     * Returns the menu item listing the categories.
     *
     * @param int $catId ID of the parent category of the list, 0 or 1 for the root category
     * @return \stdClass|null Menu item or NULL if no menu item lists the categories
     */
    public function listItem( int $catId ): ?\stdClass
    {
        return $this->listItems[Row::isRootId( $catId ) ? 0 : $catId] ?? null;
    }


    /**
     * Returns the menu item Joomla uses for links to a view without ID like the featured articles or the archive.
     *
     * Like Joomla, the menu items with the layout of the link are used first, otherwise the ones without layout.
     *
     * @param string $view View of the link, "featured" or "archive"
     * @param string $layout Layout of the link as it is, e.g. "blog" or "default", or an empty string if there's none
     * @return \stdClass|null Menu item or NULL if no menu item shows the view
     */
    public function viewItem( string $view, string $layout = '' ): ?\stdClass
    {
        return $this->viewItems[MenuRules::layoutTarget( $view, $layout )] ?? $this->viewItems[MenuRules::layoutTarget( $view )] ?? null;
    }


    /**
     * Returns the active menu item Joomla uses for the options and modules of the articles and categories without own menu item.
     *
     * Joomla uses the home menu item if no menu item links to the category or its parents unless strict routing is on.
     *
     * @return \stdClass|null Menu item or NULL if there's none
     */
    public function active( int $catId ): ?\stdClass
    {
        return $this->item( $catId ) ?? ( $this->options->strict ? null : $this->home );
    }


    /**
     * Stores the menu item if the menu rules select it for the home page, a category, a list of categories or a view without ID.
     *
     * @param MenuRules $rules Menu rules of the menu items collected before
     * @param \stdClass $item Menu item of a component
     */
    protected function collect( MenuRules $rules, \stdClass $item ): void
    {
        $link = MenuItem::of( $item );

        if( MenuItem::home( $item ) && $rules->take( MenuRules::target( self::HOME, 0 ), $item, $link->layout ) ) {
            $this->home = $item;
        }

        if( $link->kind === MenuItem::KIND_CATEGORY )
        {
            // lists of the root category have no ID
            if( $link->id && $rules->take( MenuRules::target( MenuItem::VIEW_CATEGORY, $link->id ), $item, $link->layout ) ) {
                $this->categoryMenuItems[$link->id] = $item;
            }
        }
        elseif( $link->kind === MenuItem::KIND_CATEGORIES )
        {
            if( $rules->take( MenuRules::target( MenuItem::VIEW_CATEGORIES, $link->id ?? 0 ), $item, $link->layout ) ) {
                $this->listItems[$link->id ?? 0] = $item;
            }
        }
        elseif( $link->view !== null && in_array( $link->view, MenuItem::VIEWS_WITHOUT_ID, true ) )
        {
            // each layout of the views without ID is a separate target, so the menu items with a layout don't replace the one without
            $target = MenuRules::layoutTarget( $link->view, $link->layout );

            if( $rules->take( $target, $item, $link->layout ) ) {
                $this->viewItems[$target] = $item;
            }
        }
    }


    /**
     * Returns the menu item Joomla uses for the articles and subcategories of the category.
     *
     * The menu item of the nearest category is used first, then the one listing the subcategories of the nearest category
     * and the one listing all categories.
     *
     * @return \stdClass|null Menu item of the nearest category or the categories list or NULL if there's none
     */
    protected function item( int $catId ): ?\stdClass
    {
        $lineage = $this->categories->rootIds( $catId );
        return self::nearest( $this->categoryMenuItems, $lineage ) ?? self::nearest( $this->listItems, [...$lineage, 0] );
    }


    /**
     * Returns the menu item of the first category which has one.
     *
     * @param array<int|string, \stdClass> $items Menu items by category ID
     * @param list<int> $ids Category IDs, the nearest category first
     * @return \stdClass|null Menu item or NULL if none of the categories has one
     */
    protected static function nearest( array $items, array $ids ): ?\stdClass
    {
        foreach( $ids as $id )
        {
            if( isset( $items[$id] ) ) {
                return $items[$id];
            }
        }

        return null;
    }


    /**
     * Returns the URL path of the article if Joomla uses the home menu item for it.
     *
     * The Joomla 4+ router uses the home menu item if there's no menu item for the categories and adds only the
     * segment of the article if the home menu item is a category blog or list or lists the categories. With strict routing, Joomla
     * doesn't use the home menu item and the URL path starts with the component instead.
     *
     * @param string $segment Segment of the article
     * @return string|null URL path or NULL if the home menu item doesn't show categories or strict routing is on
     */
    protected function homeRoute( string $segment ): ?string
    {
        if( $this->options->strict ) {
            return null;
        }

        return in_array( MenuItem::view( $this->home ), MenuItem::CATEGORY_VIEWS, true ) ? $segment : null;
    }


    /**
     * Returns the menu item Joomla uses for the category if it routes the category.
     *
     * Joomla routes the categories which are published, which guests can see and whose parents are routed too.
     *
     * @return \stdClass|null Menu item or NULL if the category isn't routed or there's no menu item for it
     */
    protected function routedItem( int $catId ): ?\stdClass
    {
        return Row::isRootId( $catId ) || $this->categories->rootIds( $catId ) !== [] ? $this->item( $catId ) : null;
    }


    /**
     * Returns the URL path of the menu item of the nearest category followed by the segments of the categories below and the given segment.
     *
     * @param int $catId ID of the category whose menu item is searched
     * @param string $segment Last segment of the URL path
     * @return string|null URL path or NULL if there's no menu item for the category or its parents
     */
    protected function route( int $catId, string $segment ): ?string
    {
        if( !( $item = $this->routedItem( $catId ) ) ) {
            return null;
        }

        // the menu item is a category blog or list or lists the subcategories, the root category has no ID in its link
        $target = MenuItem::category( $item ) ?? Row::ROOT_ID;
        $below = CategoryTree::below( $this->categories->rootIds( $catId ), fn( $id ) => $id === $target );
        $segments = array_map( fn( $id ) => $this->segment( $id, Row::storedAlias( $this->categories->get( $id ) ) ), $below );

        return RoutePath::join( [MenuItem::path( $item ), ...array_reverse( $segments ), $segment] );
    }


    /**
     * Returns the URL segment of the article or category.
     *
     * @return string Alias with or without ID or an empty string if there's no alias
     */
    protected function segment( int|string $id, string $alias ): string
    {
        if( $alias === '' ) {
            return '';
        }

        return $this->options->noIds ? $alias : $id . '-' . $alias;
    }


    /**
     * Returns the URL path like the legacy router of Joomla 3 builds it.
     *
     * The legacy router uses the given menu item followed by the aliases of the categories below its category and
     * the given segment. Only the first category segment contains an ID, which is the ID of the category of the
     * article or of the category itself.
     *
     * @param \stdClass|null $item Menu item of the nearest category, the categories list or the home menu item, NULL if there's none
     * @param int $catId ID of the category of the article or of the category without own menu item
     * @param MenuItem::VIEW_ARTICLE|MenuItem::VIEW_CATEGORY $view View of the URL, "article" or "category"
     * @param string $segment Segment of the article or an empty string for categories
     * @return string|null URL path or NULL if Joomla doesn't build a URL path
     */
    private function legacyRoute( ?\stdClass $item, int $catId, string $view, string $segment = '' ): ?string
    {
        if( !$item || !( $lineage = $this->categories->rootIds( $catId ) ) ) {
            return null;
        }

        $query = MenuItem::query( $item );

        if( MenuItem::contentComponent( $query ) )
        {
            $base = MenuItem::path( $item );
            $top = Uri::id( $query['id'] ?? null );
        }
        else
        {
            // menu items of other components aren't used, Joomla adds the component and the view instead
            $base = self::COMPONENT_PATH . '/' . $view;
            $top = 0;
        }

        return RoutePath::join( [$base, ...$this->legacySegments( $catId, $lineage, $top ), $segment] );
    }


    /**
     * Returns the aliases of the categories below the category of the menu item like the legacy router of Joomla 3.
     *
     * Categories without alias are skipped, so the ID is added to the first category segment with alias.
     *
     * @param int $catId ID of the category whose ID is added to the first segment
     * @param list<int> $lineage IDs of the category and its parents, the category first
     * @param int $top ID of the category of the menu item, 0 if there's none
     * @return list<string> Segments from the top to the category
     */
    private function legacySegments( int $catId, array $lineage, int $top ): array
    {
        // the root category isn't part of the path
        $below = CategoryTree::below( $lineage, fn( $id ) => $id === $top || Row::isRootId( $id ) );
        $aliases = array_map( fn( $id ) => Row::storedAlias( $this->categories->get( $id ) ), array_reverse( $below ) );
        $segments = array_values( array_filter( $aliases, fn( $alias ) => $alias !== '' ) );

        if( !$this->options->noIds && $segments ) {
            $segments[0] = $catId . '-' . $segments[0];
        }

        return $segments;
    }
}
