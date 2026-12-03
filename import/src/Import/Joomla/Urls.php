<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;


/**
 * Returns the URLs of the imported Joomla articles, categories, menu items and translations.
 *
 * The URL paths are claimed at once by UrlAssignment, which describes the order the rows claim their paths in.
 * Only the URL paths which differ from the aliases or Joomla routes are kept in the assigned URLs.
 * The object is the single source of the URLs of the imported pages, so it also returns the URLs of the
 * home pages of the languages, which the import uses for the variants of the root page.
 *
 * A Key is the record key from Kind::key() or Kind::translationKey(), e.g. "a5" or "ta7", and the domain of the
 * language or an empty string for the domain of the imported pages.
 *
 * @phpstan-type Key array{0: string, 1: string}
 */
class Urls
{
    /** @var array<int|string, Key> Record keys and language domains of the imported articles and translations by ID */
    protected array $articleKeys = [];
    /** @var array<int|string, Key> Record keys and language domains of the translated menu items with page variants by ID */
    protected array $menuKeys = [];
    /** @var array<int|string, Key> Record keys and language domains of the page variants of the translated categories by ID,
     *  the ones of the translated menu items for categories shown by a menu item of the imported menu */
    protected array $categoryKeys = [];
    /** @var array<string, string> URL paths Joomla uses or aliases of the claimed rows by record key, e.g. "a5" or "ta7" */
    protected array $routePaths = [];
    /** @var array<string, array<string, string>> URL paths which differ from the aliases or Joomla routes by language domain and record key */
    protected array $slugs = [];
    /** @var array<int|string, string> URLs of the home pages used by the article imported into the root page and its translations by ID */
    protected array $homes = [];
    /** @var list<KeptRedirect> Joomla redirects whose old URL paths aren't used by the imported pages */
    protected array $redirects = [];
    /** @var array<int|string, true> IDs of all translated categories as keys, also the ones without page variant */
    protected array $translatedCategories = [];
    /** @var array<int|string, string> URLs of the home pages showing the category of the home menu item and its translations by ID */
    protected array $categoryHomes = [];
    /** @var list<KeptRedirect> Joomla redirects skipped because their targets aren't supported, without the ones whose
     *  old URL paths are used by the imported pages or kept redirects, also the paths claimed after the redirects */
    protected array $unsupportedRedirects = [];


    /**
     * Initializes the object, the URL paths are added by UrlAssignment::assign().
     *
     * @param Paths $paths URL paths Joomla uses with the domains, routes and menu items the URLs are built from
     */
    public function __construct(
        public readonly Paths $paths
    ) {
    }


    /**
     * Returns the key the URL path is compared by.
     *
     * Paths differing only in case or accents are the same path in databases with case- and accent-insensitive collation.
     * Without the "intl" extension, only the case is ignored. Also used for the domains and paths of the variants.
     */
    public static function key( string $path ): string
    {
        $key = mb_strtolower( $path );

        if( class_exists( \Normalizer::class ) && ( $decomposed = \Normalizer::normalize( $key, \Normalizer::FORM_D ) ) !== false ) {
            $key = (string) preg_replace( '/\p{Mn}+/u', '', $decomposed );
        }

        return $key;
    }


    /**
     * Returns the key the domain and URL path of a variant are compared by.
     *
     * Databases with case- and accent-insensitive collations like MySQL consider domains and paths differing only in
     * case or accents as the same, so the found rows must be assigned to the requested URLs the same way, see key().
     * With case-sensitive databases, the rows found are equal anyway.
     *
     * @param string $domain Domain of the variant
     * @param string $path URL path of the variant without slashes
     */
    public static function urlKey( string $domain, string $path ): string
    {
        return self::key( $domain . "\n" . $path );
    }


    /**
     * Sets the keys and home pages of the rows, see UrlAssignment::assign().
     *
     * @param array<int|string, Key> $articleKeys Record keys and language domains of the imported articles and translations by ID
     * @param array<int|string, Key> $menuKeys Record keys and language domains of the translated menu items with page variants by ID
     * @param array<int|string, Key> $categoryKeys Record keys and language domains of the page variants of the translated categories by ID
     * @param array<int|string, string> $homes URLs of the home pages used by the article imported into the root page and its translations by ID
     * @param array<int|string, true> $translatedCategories IDs of all translated categories as keys
     * @param array<int|string, string> $categoryHomes URLs of the home pages showing the category of the home menu item and its translations by ID
     */
    public function keys( array $articleKeys, array $menuKeys, array $categoryKeys, array $homes, array $translatedCategories,
        array $categoryHomes ): void
    {
        $this->articleKeys = $articleKeys;
        $this->menuKeys = $menuKeys;
        $this->categoryKeys = $categoryKeys;
        $this->homes = $homes;
        $this->translatedCategories = $translatedCategories;
        $this->categoryHomes = $categoryHomes;
    }


    /**
     * Sets the claimed URL paths and the redirects, see UrlAssignment::assign().
     *
     * @param array<string, string> $routePaths URL paths Joomla uses or aliases of the claimed rows by record key
     * @param array<string, array<string, string>> $slugs URL paths which differ from the aliases or Joomla routes by language domain and record key
     * @param list<KeptRedirect> $redirects Joomla redirects whose old URL paths aren't used by the imported pages
     * @param list<KeptRedirect> $unsupportedRedirects Joomla redirects skipped because their targets aren't supported
     */
    public function claims( array $routePaths, array $slugs, array $redirects = [], array $unsupportedRedirects = [] ): void
    {
        $this->routePaths = $routePaths;
        $this->slugs = $slugs;
        $this->redirects = $redirects;
        $this->unsupportedRedirects = $unsupportedRedirects;
    }


    /**
     * Returns the Joomla redirects kept because their old URL paths aren't used by the imported pages.
     *
     * @return list<KeptRedirect> Kept redirects in the order of the Joomla redirects
     */
    public function redirects(): array
    {
        return $this->redirects;
    }


    /**
     * Returns the Joomla redirects skipped because their targets aren't supported, see Links::redirectTarget().
     *
     * Redirects whose old URL paths are used by the imported pages, e.g. by the aliases claimed after the redirects, or by
     * kept redirects are skipped silently like the supported ones.
     *
     * @return list<KeptRedirect> Skipped redirects in the order of the Joomla redirects
     */
    public function unsupportedRedirects(): array
    {
        return $this->unsupportedRedirects;
    }


    /**
     * Returns the URL of the page of the article or translation.
     *
     * @return string|null URL path, absolute URL for translations in languages with own domains or NULL if the article isn't imported
     */
    public function articleUrl( int|string $id ): ?string
    {
        return $this->homes[$id] ?? $this->keyUrl( $this->articleKeys[$id] ?? null );
    }


    /**
     * Returns the URL path of the category page.
     *
     * The page of the menu item of the imported menu is used even if Joomla uses another menu item for the URL.
     * Hidden categories are found too because only their language is used to select the routes. Translated
     * categories use the URL of their page variant in the domain of their language, the one of the translated menu
     * item if a menu item of the imported menu shows the category they translate. The category of the home menu item and
     * its translations use the home pages of their languages.
     *
     * @return string|null URL path, absolute URL for translations in languages with own domains or NULL if the category or translation has no page
     */
    public function categoryUrl( int $catId ): ?string
    {
        if( ( $url = $this->categoryHomes[$catId] ?? null ) !== null ) {
            return $url;
        }

        if( $key = $this->categoryKeys[$catId] ?? null ) {
            return $this->keyUrl( $key );
        }

        // translations are only imported as page variants, the pages of the imported language aren't in their language
        if( isset( $this->translatedCategories[$catId] ) ) {
            return null;
        }

        $item = $this->paths->categoryItems->categoryPageItem( $catId ) ?? $this->paths->router->categoryRoutes( $catId )->categoryItem( $catId );

        // menu items of the imported menu without own page leave the category to the page of its articles
        if( $item && ( MenuItem::home( $item ) || $this->paths->menu->item( $item->id ) !== null ) && ( $url = $this->itemUrl( $item ) ) !== null ) {
            return $url;
        }

        // only categories with imported articles below them get own pages and claim URL paths
        if( !isset( $this->routePaths[Kind::Category->key( $catId )] ) ) {
            return null;
        }

        $category = $this->paths->categoryItems->category( $catId );
        return $category ? '/' . $this->categoryPath( $category ) : null;
    }


    /**
     * Returns the URL path of the article page.
     *
     * Articles get their route like categories, so the route Joomla uses is only built for articles which didn't claim
     * a path. Menu items use their path from the menu instead, see menuPath().
     */
    public function articlePath( \stdClass $article ): string
    {
        return $this->routePath( Kind::Article->key( $article->id ), fn() => RoutePath::of( null, $article ) );
    }


    /**
     * Returns the URL path of the page of a category without own menu item.
     *
     * Categories which weren't claimed because they have no page get the path Joomla uses without unique suffix.
     */
    public function categoryPath( \stdClass $category ): string
    {
        $key = Kind::Category->key( $category->id );
        return $this->routePath( $key, fn() => $this->paths->categoryRoute( $category ) );
    }


    /**
     * Returns the URL path of the page listing the categories.
     *
     * Like the links to the menu items listing the categories, the page of the parent category is used if the menu item isn't imported.
     * Translated categories use the URL of their page variant in the domain of their language like in categoryUrl().
     *
     * @param int $catId ID of the parent category of the list, 0 or 1 for the root category
     * @return string|null URL path, absolute URL for translations in languages with own domains or NULL if neither the list nor the parent category has a page
     */
    public function listUrl( int $catId ): ?string
    {
        // translated categories only use their page variants, see categoryUrl()
        if( isset( $this->translatedCategories[$catId] ) ) {
            return $this->categoryUrl( $catId );
        }

        $item = $this->paths->router->categoryRoutes( $catId )->listItem( $catId );
        return ( $item ? $this->itemUrl( $item ) : null ) ?? $this->categoryUrl( $catId );
    }


    /**
     * Returns the URL of the page of the menu item of the imported menu or of its variant for a translated menu item.
     *
     * Menu items without own page, e.g. restricted ones or the ones of categories shown by another page, return NULL,
     * so links to them can use the page of their category instead, see categoryUrl().
     *
     * @return string|null URL path, absolute URL for translations in languages with own domains or NULL if the menu item has no own page or variant
     */
    public function menuUrl( \stdClass $item ): ?string
    {
        if( $this->paths->categoryItems->hasMenuPage( $item->id ) ) {
            return '/' . $this->menuPath( $item );
        }

        return $this->keyUrl( $this->menuKeys[$item->id] ?? null );
    }


    /**
     * Tests if the translated menu item has a page variant, which menuUrl() returns for menu items without own page.
     *
     * Only the translations of the menu items of the imported menu with own pages claim URL paths for their variants.
     *
     * @param int|string $id ID of the translated menu item, usually one of another menu
     */
    public function menuVariant( int|string $id ): bool
    {
        return isset( $this->menuKeys[$id] );
    }


    /**
     * Tests if the translated menu item gets a page variant, the same check the translations claimed their URL paths with.
     *
     * @param \stdClass $menuItem Translated menu item, usually one of another menu
     * @see CategoryItems::translationPaged()
     */
    public function menuTranslated( \stdClass $menuItem ): bool
    {
        return $this->paths->categoryItems->translationPaged( $menuItem, $this->menuVariant( ... ) );
    }


    /**
     * Returns the URL path of the page of the menu item.
     *
     * Like articlePath() and categoryPath(), menu items which didn't claim a path use the one Joomla uses, which is
     * always their path from the menu, so they need no alias to fall back to.
     */
    public function menuPath( \stdClass $item ): string
    {
        $key = Kind::Menu->key( $item->id );
        return $this->routePath( $key, fn() => new RoutePath( $this->paths->itemPath( $item ), '' ) );
    }


    /**
     * Returns the URL path of the translated article in the domain of its language.
     *
     * The routes of the translated articles depend on their menu items, so they are claimed like the ones of the articles.
     * Unlike the translated categories and menu items in translatedPath(), there's no fallback: the routes of the translated
     * articles are only known from the stored routes of the articles, see Index::routes(), and every imported translated
     * article claims a URL path except the ones of the article imported into the root page, which use the root page
     * variants instead. So a missing path is an error instead of a route which can't be built here.
     *
     * @throws \LogicException If the translated article didn't claim a URL path
     */
    public function articleTranslationPath( \stdClass $row ): string
    {
        $key = Kind::Article->translationKey( $row->id );
        return $this->claimedPath( [$key, $this->paths->domain( Row::language( $row ) )] );
    }


    /**
     * Returns the URL path of the translated article, category or menu item in the domain of its language.
     *
     * Categories and menu items which didn't claim a path use the one Joomla uses.
     *
     * @param Translation $translation Associated row and its type
     * @throws \LogicException If the translated article didn't claim a URL path
     */
    public function translatedPath( Translation $translation ): string
    {
        $row = $translation->row;
        $domain = $this->paths->domain( Row::language( $row ) );

        return match( $translation->kind ) {
            Kind::Article => $this->articleTranslationPath( $row ),
            Kind::Category => $this->routePath( Kind::Category->translationKey( $row->id ), fn() => $this->paths->categoryTranslationRoute( $row ), $domain ),
            Kind::Menu => $this->routePath( Kind::Menu->translationKey( $row->id ), fn() => $this->paths->menuTranslationRoute( $row ), $domain ),
        };
    }


    /**
     * Returns the URL of the claimed row.
     *
     * @param Key|null $key Record key and language domain of the claimed row or NULL if it didn't claim a path
     * @return string|null URL path, absolute URL in languages with own domains or NULL if there's no key
     */
    protected function keyUrl( ?array $key ): ?string
    {
        return $key ? $this->paths->url( $this->claimedPath( $key ), $key[1] ) : null;
    }


    /**
     * Returns the URL path of the home page or of the page of the menu item of the imported menu.
     *
     * Home menu items of categories guests can't see have own pages, see CategoryItems::homeCategory().
     * Like Joomla, which links every home menu item to the home page, any other home menu item returns "/"
     * even if the root page doesn't show its article or category, e.g. a home menu item of another menu.
     *
     * @return string|null URL path or NULL if the menu item has no page
     */
    protected function itemUrl( \stdClass $item ): ?string
    {
        return MenuItem::home( $item ) && !$this->paths->categoryItems->hasMenuPage( $item->id ) ? '/' : $this->menuUrl( $item );
    }


    /**
     * Returns the URL path assigned to the row, the one Joomla uses if the row didn't claim a path.
     *
     * @param string $key Record key of the row, e.g. "c5", "m3" or "tm7"
     * @param \Closure(): RoutePath $route Returns the URL path Joomla uses for rows which didn't claim a path
     * @param string $domain Domain of the language or empty string for the domain of the imported pages
     */
    protected function routePath( string $key, \Closure $route, string $domain = '' ): string
    {
        return $this->slugs[$domain][$key] ?? $this->routePaths[$key] ?? $route()->path();
    }


    /**
     * Returns the URL path of the claimed row.
     *
     * @param Key $key Record key and language domain of the claimed row
     * @throws \LogicException If the row didn't claim a URL path
     */
    protected function claimedPath( array $key ): string
    {
        [$name, $domain] = $key;
        // the URL paths of the claimed rows are always stored together with their record keys
        $route = $this->routePaths[$name] ?? throw new \LogicException( "No URL path for \"{$name}\"" );
        return $this->slugs[$domain][$name] ?? $route;
    }


    /**
     * Returns the translations of the article in imported languages together with their variants and URLs.
     *
     * Used by the import to compare the existing variants with the same URLs they are saved with.
     * Translations in languages which aren't imported have no variant and are left out.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     * @param list<\stdClass> $rows Translations of the article
     * @param string $domain Domain of the page of the article in the import language
     * @param array<string, T> $variants Variants of the page by language code
     * @return list<array{row: \stdClass, variant: T|null, domain: string, path: string, moved: bool}> Translations with
     *  their existing variant, the domain and URL path the variant is saved with and if the variant is missing or has another URL
     */
    public function translationTargets( array $rows, string $domain, array $variants ): array
    {
        $list = [];

        foreach( $rows as $row )
        {
            if( !( $language = $this->paths->languages->language( Row::language( $row ) ) ) ) {
                continue;
            }

            $variant = $variants[$language['lang']] ?? null;
            ['domain' => $host, 'path' => $path] = $this->translationUrl( $row, $language, $domain );
            $moved = !$variant || (string) $variant->getAttribute( 'domain' ) !== $host || (string) $variant->getAttribute( 'path' ) !== $path;

            $list[] = ['row' => $row, 'variant' => $variant, 'domain' => $host, 'path' => $path, 'moved' => $moved];
        }

        return $list;
    }


    /**
     * Returns the domain and URL path the variant of the article translation is saved with, see Variants::save().
     *
     * @param \stdClass $row Translated article
     * @param array{lang: string, domain: string} $language Language of the translation
     * @param string $domain Domain of the page of the article in the import language
     * @return array{domain: string, path: string} Domain and URL path without slashes
     */
    protected function translationUrl( \stdClass $row, array $language, string $domain ): array
    {
        return [
            'domain' => $language['domain'] !== '' ? $language['domain'] : $domain,
            'path' => trim( $this->articleTranslationPath( $row ), '/' ),
        ];
    }
}
