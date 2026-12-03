<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

/**
 * Builds the URL paths Joomla uses for the articles, categories and menu items.
 *
 * Like the Joomla router, the URL paths of the menu items linking to the articles and categories are used
 * before the ones built from the menu items of their parent categories. The URL paths aren't unique yet,
 * UrlAssignment claims the ones used by the imported pages, see there for the order.
 *
 * Also returns the domains and home page URLs of the Joomla languages. Languages on the domain of the imported pages
 * share its URL paths and use the language code as path of their home page. Languages on own domains have separate
 * URL paths and use the root of their domain.
 *
 * Also keeps the objects UrlAssignment and Urls build the URLs of the imported pages from, created once per import.
 * They don't depend on the imported articles, so the same ones are used for assigning the URL paths and returning the URLs.
 */
class Paths
{
    /** Normalized host of the domain of the imported pages, see Origin::host() */
    protected string $host;


    /**
     * Initializes the object.
     *
     * @param Router $router Builds the URL paths of the articles and categories like Joomla
     * @param CategoryItems $categoryItems Decides which categories get own pages and returns the menu items of other menus showing them
     * @param Menu $menu Menu items of the imported menu
     * @param Languages $languages Imported languages with their URL paths and domains
     * @param Origin $origin Domain of the imported pages
     */
    public function __construct(
        public readonly Router $router,
        public readonly CategoryItems $categoryItems,
        public readonly Menu $menu,
        public readonly Languages $languages,
        Origin $origin
    ) {
        $this->host = Origin::host( $origin->domain );
    }


    /**
     * Returns the URL path of the page of the menu item including the aliases of its parent items.
     *
     * Unlike MenuItem::path(), which is the empty path Joomla routes the home menu items to and the base of the
     * routes built from them, home menu items return their alias here. Their pages, e.g. the ones of their translations
     * or of home menu items imported like other menu items, need a non-empty URL path. Other menu items return
     * the same path as MenuItem::path().
     *
     * @return string URL path like "company/team" or the alias of home menu items like "home"
     */
    public function itemPath( \stdClass $item ): string
    {
        return MenuItem::home( $item ) ? Row::aliasOrSlug( $item ) : MenuItem::path( $item );
    }


    /**
     * Returns the URL path of the article like the Joomla router builds it.
     *
     * Joomla uses the URL path of the menu item linking to the article if there's one. Articles without own
     * menu item use the path of the menu item of their category or its parents followed by the segments of
     * the categories below and the article. The home page has no path, so its article gets the path it would
     * have without the home menu item.
     *
     * @param \stdClass|null $item Menu item Joomla uses for the article or NULL if there's none
     * @return RoutePath URL path and alias, the URL path is NULL if Joomla has no menu item for the article and its categories
     */
    public function articleRoute( \stdClass $article, ?\stdClass $item = null ): RoutePath
    {
        return $this->languageArticleRoute( $article, $item, $this->router->contentRoutes( Row::language( $article ) ) );
    }


    /**
     * Returns the URL path of the category of the imported language like the Joomla router builds it.
     *
     * The home menu item of a category isn't used, the path is built from the menu items of the parent categories instead.
     * The menu items of the imported menu aren't used because the category page has their URL path, the path of a menu
     * item of the category in another menu is returned then.
     *
     * @return RoutePath URL path and alias, the URL path is NULL if Joomla has no menu item for the category and its parents
     */
    public function categoryRoute( \stdClass $category ): RoutePath
    {
        $item = $this->categoryItems->otherItem( $category );
        $routes = $this->router->contentRoutes( Row::language( $category ) );

        return RoutePath::of( $item ? $this->itemPath( $item ) : $routes->category( (int) $category->id ), $category );
    }


    /**
     * Returns the URL path of the translated article like the Joomla router builds it for the language of the translation.
     *
     * Joomla uses the menu items in the language of the translation and the ones for all languages.
     *
     * @param \stdClass $row Translated article
     * @param \stdClass|null $item Menu item Joomla uses for the translated article or NULL if there's none
     */
    public function articleTranslationRoute( \stdClass $row, ?\stdClass $item = null ): RoutePath
    {
        return $this->languageArticleRoute( $row, $item, $this->router->languageRoutes( Row::language( $row ) ) );
    }


    /**
     * Returns the URL path of the translated category like the Joomla router builds it for the language of the translation.
     *
     * Translated categories use the own menu item of their language, the home menu item isn't used.
     *
     * @param \stdClass $row Translated category
     */
    public function categoryTranslationRoute( \stdClass $row ): RoutePath
    {
        $routes = $this->router->languageRoutes( Row::language( $row ) );
        $catId = (int) $row->id;
        $item = $routes->ownCategoryItem( $catId );

        return RoutePath::of( $item ? $this->itemPath( $item ) : $routes->category( $catId ), $row );
    }


    /**
     * Returns the URL path of the translated menu item, menu items have their own URL paths.
     *
     * @param \stdClass $row Translated menu item
     */
    public function menuTranslationRoute( \stdClass $row ): RoutePath
    {
        return RoutePath::of( $this->itemPath( $row ), $row );
    }


    /**
     * Returns the URL of the home page of the Joomla language.
     *
     * @return string|null URL path, absolute URL for languages with own domains or NULL for unknown languages
     */
    public function homeUrl( string $tag ): ?string
    {
        $language = $this->languages->language( $tag );
        return $language !== null ? $this->url( $this->rootPath( $language ), $this->ownDomain( $language ) ) : null;
    }


    /**
     * Returns the URL path of the root page variant of the language.
     *
     * @param array{lang: string, domain: string} $language Language code and domain of the language
     * @return string URL path without leading slash, an empty string for languages on own domains
     */
    public function rootPath( array $language ): string
    {
        return $this->ownDomain( $language ) !== '' ? '' : $language['lang'];
    }


    /**
     * Returns the URL path of the root page variant of the Joomla language.
     *
     * @return string|null URL path without leading slash, an empty string for languages on own domains or NULL for unknown languages
     */
    public function tagRootPath( string $tag ): ?string
    {
        $language = $this->languages->language( $tag );
        return $language !== null ? $this->rootPath( $language ) : null;
    }


    /**
     * Returns the domain of the Joomla language whose URL paths are separate from the ones of the imported pages.
     *
     * @return string Domain or empty string if the language uses the domain of the imported pages or is unknown
     */
    public function domain( string $tag ): string
    {
        $language = $this->languages->language( $tag );
        return $language !== null ? $this->ownDomain( $language ) : '';
    }


    /**
     * Returns the URL of the URL path, the absolute URL if the path belongs to another domain.
     *
     * @param string $path URL path without leading slash
     * @param string $domain Domain of the language from domain() or empty string for the domain of the imported pages
     */
    public function url( string $path, string $domain ): string
    {
        return ( $domain !== '' ? 'https://' . $domain : '' ) . '/' . $path;
    }


    /**
     * Returns the URL path of the article built from the routes of its language.
     *
     * @param \stdClass|null $item Menu item Joomla uses for the article or NULL if there's none
     * @param Routes $routes Routes of the language of the article
     */
    protected function languageArticleRoute( \stdClass $article, ?\stdClass $item, Routes $routes ): RoutePath
    {
        $own = MenuItem::withoutHome( $item );
        return RoutePath::of( $own ? $this->itemPath( $own ) : $routes->article( $article ), $article );
    }


    /**
     * Returns the domain of the language if it isn't the domain of the imported pages.
     *
     * Host names are case insensitive, so the domains are compared and returned normalized like Origin does: in lower
     * case and without whitespace, scheme, path and default port, e.g. " https://Example.com:443/ " is "example.com".
     * The domains of the languages are host names already, see Variants::language(), so they only become lower case.
     *
     * @param array{lang: string, domain: string} $language Language code and domain of the language
     * @return string Normalized domain or empty string if it's the domain of the imported pages
     */
    protected function ownDomain( array $language ): string
    {
        $host = Origin::host( $language['domain'] );
        return $host === $this->host ? '' : $host;
    }
}
