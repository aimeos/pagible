<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

use Aimeos\Cms\Import\InvalidOption;
use Illuminate\Support\Collection;


/**
 * Creates the objects importing a Joomla site, built once per run.
 *
 * The objects building the Joomla routes and deciding which articles, categories and menu items are imported
 * don't depend on the imported articles and are created at once. The objects assigning the URLs and building
 * the pages depend on the imported articles and the article of the root page and are created by run(), which
 * selects the article of the root page and reads the redirects, or by assemble() from the given ones.
 */
final class Wiring
{
    /** Builds the Joomla routes of the languages */
    public readonly Router $router;
    /** Menu items of the imported menu */
    public readonly Menu $menu;
    /** Decides which categories get own pages and returns the menu items showing them */
    public readonly CategoryItems $categoryItems;
    /** Home menu item of the site used for the root page, which can be one of another menu */
    public readonly ?\stdClass $home;
    /** @var array<string, \stdClass> Home menu items Joomla shows on the home pages of the other languages by language tag */
    public readonly array $otherHomes;
    /** URL paths Joomla uses with the domains, routes and menu items the URLs of the imported pages are built from */
    public readonly Paths $paths;
    /** Decides which articles, categories and menu items are imported as pages or translations */
    public readonly Index $index;
    /** @var Collection<int, \stdClass> Menu items of the imported menu ordered by their position */
    private readonly Collection $menuItems;
    /** @var Collection<array-key, \stdClass> Menu items of all menus by ID ordered by their position used for the routes, home pages and links */
    private readonly Collection $allItems;


    /**
     * Initializes the object and creates the objects building the Joomla routes.
     *
     * Joomla builds the URLs from the menu items of all menus, the home menu items can be ones of other menus too.
     *
     * @param Reader $reader Reader for the Joomla database
     * @param Host $host Functions and settings of the import command
     * @param Origin $origin Domain of the imported pages and the URLs of the Joomla site
     * @param Site $site Settings of the Joomla site
     * @param Collection<int, \stdClass> $menuItems Menu items of the imported menu ordered by their position
     * @param Collection<array-key, \stdClass> $allItems Menu items of all menus by ID ordered by their position used for the routes, home pages and links
     */
    public function __construct(
        private readonly Reader $reader,
        private readonly Host $host,
        private readonly Origin $origin,
        public readonly Site $site,
        Collection $menuItems,
        Collection $allItems
    ) {
        $all = $allItems->values();

        $this->allItems = $allItems->keyBy( 'id' );
        $this->menuItems = $menuItems;
        $this->router = new Router( $site, $all->filter( MenuItem::routing( ... ) )->values() );
        $this->menu = new Menu( $menuItems, $site->access, $host->warn );
        $homes = Home::items( $site, $all );
        $this->home = Home::item( $site, $homes );
        $this->otherHomes = Home::others( $site, $homes );
        $this->categoryItems = new CategoryItems( $site, $this->router, $this->menu, $this->allItems, $this->home );
        $this->paths = new Paths( $this->router, $this->categoryItems, $this->menu, $site->languages, $origin );
        $this->index = new Index( $site, $reader, $this->paths, $host->warn );
    }


    /**
     * Reads the settings of the Joomla site and the menu items of the imported menu.
     *
     * Only the published menu items Joomla shows on the site of the imported language are imported. The menu type is
     * matched case-insensitively if it's unique, see menuType(), and must exist, otherwise the pages of all menu items
     * imported before would be disabled, but no menu type imports no menu items.
     *
     * @param Reader $reader Reader for the Joomla database
     * @param Host $host Functions and settings of the import command
     * @param Origin $origin Domain of the imported pages and the URLs of the Joomla site
     * @param string $menuType Joomla menu type, e.g. "mainmenu"
     * @param array<int|string, mixed> $options Joomla language tags imported as translations with their codes and optional URLs like "de-DE:de"
     * @param string $lang Language code of the imported pages
     * @throws InvalidOption If the Joomla site has no menu of the menu type or several ones differing in case
     */
    public static function read( Reader $reader, Host $host, Origin $origin, string $menuType,
        array $options = [], string $lang = 'en' ): self
    {
        $site = Site::read( $reader, $options, $lang );
        $all = $reader->menuItems();
        $types = $reader->menuTypes();
        $known = self::knownTypes( $menuType, $types, $all, $reader );
        $type = $menuType !== '' ? self::menuType( $menuType, $known, $types !== null ) : '';
        $same = self::sameType( $type, $known );
        $menu = fn( $item ) => $same( (string) ( $item->menutype ?? '' ) ) && $site->onSite( Row::language( $item ) );

        return new self( $reader, $host, $origin, $site, $all->filter( $menu )->values(), $all );
    }


    /**
     * Returns the menu types the menu type to import is matched against.
     *
     * Without the table of the menu types, the menu types of the menu items are used, so unknown menu types fail too
     * instead of importing no menu items, also the ones of the unpublished menu items unless the menu type is one of
     * the published ones. The same list must be used by menuType() and sameType(), otherwise a menu whose menu items
     * are all unpublished could import the menu items of another menu only differing in case.
     *
     * @param string $menuType Joomla menu type given by the user, e.g. "mainmenu"
     * @param list<string>|null $types Menu types of the site menus or NULL if the table of the menu types doesn't exist
     * @param Collection<int|string, \stdClass> $items Published menu items of the site menus
     * @param Reader $reader Reader for the menu types of the unpublished menu items
     * @return list<string> Menu types of the site menus
     */
    protected static function knownTypes( string $menuType, ?array $types, Collection $items, Reader $reader ): array
    {
        $known = $types ?? self::itemTypes( $items );

        // menus whose menu items are all unpublished exist too
        if( $types === null && $menuType !== '' && !in_array( $menuType, $known, true ) ) {
            $known = $reader->itemMenuTypes();
        }

        return $known;
    }


    /**
     * Returns the menu type of the menu to import, the exact one or the only one differing in case.
     *
     * Menu types differing only in case are distinct menus in case-sensitive databases like PostgreSQL, so the
     * case-insensitive match is only used if it's unique. The comparison is case-insensitive only, accent and
     * trailing space insensitive collations of MySQL like utf8mb4_unicode_ci aren't emulated, so menu types
     * differing like that aren't found.
     *
     * @param string $menuType Joomla menu type given by the user, e.g. "mainmenu"
     * @param list<string> $known Menu types of the site menus, see knownTypes()
     * @param bool $hasTypes TRUE if the table of the menu types exists
     * @throws InvalidOption If the Joomla site has no menu of the menu type or several ones differing in case
     */
    protected static function menuType( string $menuType, array $known, bool $hasTypes ): string
    {
        if( in_array( $menuType, $known, true ) ) {
            return $menuType;
        }

        $lower = mb_strtolower( $menuType );
        $matches = array_values( array_unique( array_filter( $known, fn( $type ) => mb_strtolower( $type ) === $lower ) ) );

        if( count( $matches ) > 1 ) {
            throw new InvalidOption( __( 'Joomla menu type ":type" is ambiguous, use one of :types with --menu', ['type' => $menuType, 'types' => implode( ', ', $matches )] ) );
        }

        if( $matches === [] && $known !== [] ) {
            throw new InvalidOption( __( 'Joomla menu type ":type" not found, use one of :types with --menu', ['type' => $menuType, 'types' => implode( ', ', $known )] ) );
        }

        if( $matches === [] && $hasTypes ) {
            throw new InvalidOption( __( 'Joomla menu type ":type" not found, the Joomla site has no menus', ['type' => $menuType] ) );
        }

        return $matches[0] ?? $menuType;
    }


    /**
     * Returns the sorted menu types of the menu items, used if the table of the menu types doesn't exist.
     *
     * @param Collection<int|string, \stdClass> $items Menu items of the site menus
     * @return list<string> Unique menu types of the menu items
     */
    protected static function itemTypes( Collection $items ): array
    {
        return array_values( $items->map( fn( $item ) => (string) ( $item->menutype ?? '' ) )->filter( fn( $type ) => $type !== '' )->unique()->sort()->all() );
    }


    /**
     * Returns the function testing if the menu type of a menu item is the one of the imported menu.
     *
     * Case-insensitive databases like MySQL return the menu items of a menu type also if their menu type differs in
     * case from the one of the menu, so the menu types of the menu items are compared case-insensitively unless
     * another menu type only differs in case, which is a distinct menu in case-sensitive databases like PostgreSQL.
     * Like in menuType(), accent and trailing space insensitive collations of MySQL aren't emulated, so menu items
     * whose menu type differs like that from the one of the menu are skipped although Joomla shows them on MySQL.
     *
     * @param string $type Menu type of the imported menu
     * @param list<string> $known Menu types of the site menus
     * @return \Closure(string): bool Tests the menu type of a menu item
     */
    protected static function sameType( string $type, array $known ): \Closure
    {
        $lower = mb_strtolower( $type );

        if( count( array_unique( array_filter( $known, fn( $other ) => mb_strtolower( $other ) === $lower ) ) ) > 1 ) {
            return fn( string $itemType ) => $itemType === $type;
        }

        return fn( string $itemType ) => mb_strtolower( $itemType ) === $lower;
    }


    /**
     * Creates the data of the run with the objects assigning the URLs and building the content of the pages.
     *
     * The article of the root page is decided before the URLs are assigned because they depend on it.
     *
     * @param Articles $articles Imported articles with the URL paths Joomla uses for them and their translations
     * @param bool $rootImported TRUE if the root page was created by the import, so the article of the home menu item can replace its content
     */
    public function run( Articles $articles, bool $rootImported ): Run
    {
        $home = Home::root( $this->site, $this->reader, $this->home, $articles, $rootImported );
        $redirects = Redirects::all( $this->reader, $this->site->plugins, $this->host->warn, $this->origin );

        return $this->assemble( articles: $articles, folders: $this->index->folders( $this->menuItems ), home: $home, redirects: $redirects );
    }


    /**
     * Creates the data of the run from the given articles, folders, root page article and redirects.
     *
     * Used by run() after reading the root page article and the redirects. It's public so tests can build the
     * objects of a run from their own rows without database, call it with named arguments.
     *
     * @param Articles $articles Imported articles with the URL paths Joomla uses for them and their translations
     * @param Folders $folders Visible categories which aren't translations and the translated categories and menu items grouped by ID
     * @param Home $home Home menu item and the article imported into the root page the URLs depend on
     * @param iterable<\stdClass> $redirects Joomla redirects of the enabled "Redirect" plugin
     */
    public function assemble( Articles $articles, Folders $folders, Home $home, iterable $redirects ): Run
    {
        // links can point to any published menu item of the site, the same ones the routes and home pages are built from
        $urls = new Urls( $this->paths );
        $links = new Links( $this->site, $this->allItems, $urls, $this->router, $this->menu, $this->origin, $this->host->warn );
        // the assignment resolves the targets of the redirects with the same links, so only the imported ones claim their paths
        ( new UrlAssignment( $this->paths, $this->origin ) )->assign( $urls, $links, $articles, $folders, $home, $redirects, $this->otherHomes );

        // texts, tags and field values of articles which weren't prefetched are only reported in the debug output
        $extras = new Extras( $this->reader, $this->site->access, $this->site->plugins, $this->site->categories, $this->host->debug );
        $texts = new Texts( $this->reader, $this->origin, $this->host->debug );
        $content = $this->content( $links, $extras );
        $pages = new Pages( $this->site, $content, $articles, $links, $texts, $this->host );

        return new Run(
            reader: $this->reader,
            articles: $articles,
            folders: $folders,
            home: $home,
            urls: $urls,
            links: $links,
            extras: $extras,
            texts: $texts,
            content: $content,
            pages: $pages
        );
    }


    /**
     * Creates the builder of the content elements with the custom fields, the modules and the content plugins.
     *
     * @param Links $links Resolves the Joomla links to the URL paths of the pages
     * @param Extras $extras Tags and custom field values of the articles and categories
     */
    private function content( Links $links, Extras $extras ): Content
    {
        $preparer = new Prepare( $this->site, new Modules( $this->site, $this->reader, $this->host->warnOnce ), $this->host->warn );
        $shown = [
            Fields::ARTICLE_CONTEXT => $extras->shownFields( Fields::ARTICLE_CONTEXT ),
            Fields::CATEGORY_CONTEXT => $extras->shownFields( Fields::CATEGORY_CONTEXT ),
        ];
        $types = new FieldTypes( $this->origin, $this->host->timezone, $this->site->version );
        $fields = new Fields( $shown, $this->site, $extras, $preparer, $this->reader, $types );
        $image = $this->host->image;
        $origin = $this->origin;

        // images of the HTML are imported like the ones of the articles and categories, with their entities decoded
        // and the same trimmed sources as prefetched by Html::sources(), so the prefetched files are found
        // inline images aren't files and are removed like by the other importers because they can be very large
        $html = new Html( function( string $tag ) use ( $image, $origin ) {
            $source = Html::imageSource( $tag );
            return $source ? $image( $origin->fileSource( $source['src'] ), $source['alt'] ) : null;
        }, $this->host->warn, $this->host->warnOnce );

        return new Content(
            site: $this->site,
            html: $html,
            links: $links,
            extras: $extras,
            fields: $fields,
            preparer: $preparer
        );
    }
}
