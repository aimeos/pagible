<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Statamic;

use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Date;
use Aimeos\Cms\Import\Tables;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;


/**
 * Reads the entries, collection trees and asset metadata from the database of the Statamic Eloquent driver.
 */
class Reader
{
    /** Columns of the entries fetched for the imported entries, the data is fetched when it's used */
    protected const ENTRY_COLUMNS = ['id', 'site', 'origin_id', 'slug', 'uri', 'published', 'collection', 'blueprint', 'date', 'created_at', 'updated_at'];

    /** Columns of the entries fetched for all entries up front, only with the modification time if --since is used */
    protected const INDEX_COLUMNS = ['id', 'collection', 'slug', 'uri'];

    /** Maximum number of cached assets_meta records */
    protected const CACHE_SIZE = 2000;

    /** Maximum number of origins of localized entries which are followed, so an entry and up to this number of origins are used */
    public const ORIGIN_DEPTH = 10;

    /** Columns of the entries table used by the Eloquent driver, other columns contain mapped data fields */
    protected const DRIVER_COLUMNS = ['id', 'site', 'origin_id', 'published', 'status', 'slug', 'uri', 'date', 'order', 'collection', 'blueprint', 'data', 'created_at', 'updated_at'];

    /** Key of the data of localized entries listing the fields which differ from their origin */
    protected const LOCALIZED_KEY = '__localized_fields';

    /** @var array<string, array{name: string, extension: string, mime: string, alt: string}|null> Assets fetched at once by "container::path", NULL if there's none */
    protected array $assets = [];
    /** @var array<string, array{settings: array<string, mixed>, updated: int|null}>|null Settings and modification times of the collections by handle */
    protected ?array $settings = null;
    /** @var array<string, bool> Results of hasEntry() by entry ID */
    protected array $hasEntries = [];
    /** Tables and columns of the Statamic database */
    protected Tables $tables;
    /** @var array<string, string>|null IDs of the origin entries by ID of the localized entries in all sites */
    protected ?array $origins = null;
    /** @var array{children: array<string, list<string>>, order: array<string, int>}|null Localizations by ID of their origin and order of the localizations by ID, built from the origins for translations() */
    protected ?array $localizations = null;
    /** @var array{site: array<string, string>, published: array<string, bool>}|null Sites and published states of all entries by ID collected by localized() for unrelated() */
    protected ?array $scanned = null;
    /** @var array<string, array{origin: string|null, data: array<string, mixed>}> Decoded rows of the last withData() call by entry ID */
    protected array $dataRows = [];
    /** Field settings of the blueprints of the collections */
    public readonly Blueprints $blueprints;
    /** Access rules of the entries from the protection and date settings of the collections */
    public readonly Access $access;
    /** SEO Pro site and section defaults */
    public readonly Seo $seo;


    /**
     * @param Connection $db Connection to the Statamic database
     * @param string $site Statamic site handle
     * @param array<int, string> $collections Statamic collection handles
     * @param int|null $siteCount Number of the sites stored in the database or NULL to count them if needed
     */
    public function __construct( protected Connection $db, protected string $site, protected array $collections, ?int $siteCount = null )
    {
        $this->blueprints = new Blueprints( $db, $this->tables = new Tables( $db ) );
        $this->access = new Access( $this->settings( ... ) );
        $this->seo = new Seo( $db, $this->tables, $site, $this->settings( ... ), $siteCount );
    }


    /**
     * Returns the handles of the asset containers stored in the database by the Eloquent driver.
     *
     * @return array<int, string>|null Container handles or NULL if the asset containers aren't stored in the database
     */
    public function containerHandles(): ?array
    {
        if( !$this->tables->has( 'asset_containers' ) ) {
            return null;
        }

        return $this->db->table( 'asset_containers' )->pluck( 'handle' )->map( fn( $handle ) => (string) $handle )->filter()->values()->all();
    }


    /**
     * Returns the sites stored in the database by the Eloquent driver.
     *
     * @param Connection $db Connection to the Statamic database
     * @return array<string, array{lang: string, url: string}>|null Language and URL of the sites by handle in their order or NULL if the sites aren't stored in the database
     */
    public static function sites( Connection $db ): ?array
    {
        $schema = $db->getSchemaBuilder();

        if( !$schema->hasTable( 'sites' ) ) {
            return null;
        }

        // the table is small, so all columns are fetched instead of listing the existing columns first
        $rows = $db->table( 'sites' )->get()->all();
        $sites = [];

        usort( $rows, fn( $a, $b ) => [$a->order ?? null, $a->id ?? null] <=> [$b->order ?? null, $b->id ?? null] );

        foreach( $rows as $row )
        {
            // the language is derived from the locale like "de_DE" by Statamic if it's not set
            $lang = is_string( $row->lang ?? null ) && $row->lang !== '' ? $row->lang : strtolower( (string) preg_replace( '/[_-].*$/s', '', (string) ( $row->locale ?? '' ) ) );
            $sites[(string) $row->handle] = ['lang' => $lang, 'url' => is_string( $row->url ?? null ) ? $row->url : ''];
        }

        return $sites;
    }


    /**
     * Returns the name and extension of the asset in the container.
     *
     * @param string $container Asset container handle
     * @param string $path Path of the asset in the container
     * @return array{name: string, extension: string, mime: string, alt: string}|null Title, alt text or file name of the asset, its extension, MIME type and alt text or NULL if unknown
     */
    public function asset( string $container, string $path ): ?array
    {
        $key = $container . '::' . $path;

        if( !array_key_exists( $key, $this->assets ) ) {
            $this->prefetchAssets( [$key] );
        }

        return $this->assets[$key] ?? null;
    }


    /**
     * Fetches the assets_meta records of the assets at once.
     *
     * @param array<int, string> $keys Assets like "container::path"
     */
    public function prefetchAssets( array $keys ): void
    {
        $columns = array_values( array_intersect( $this->tables->columns( 'assets_meta' ), ['container', 'path', 'filename', 'extension', 'meta'] ) );

        if( ( $keys = array_values( array_diff( array_unique( $keys ), array_keys( $this->assets ) ) ) ) === [] ) {
            return;
        }

        $found = array_fill_keys( $keys, null );

        if( in_array( 'path', $columns, true ) )
        {
            $container = in_array( 'container', $columns, true );
            $paths = array_values( array_unique( array_map( fn( $key ) => explode( '::', $key, 2 )[1] ?? '', $keys ) ) );
            $rows = Database::chunked( $paths, fn( $chunk ) => $this->db->table( 'assets_meta' )->whereIn( 'path', $chunk )->get( $columns ) );

            foreach( $rows as $row )
            {
                // the first record of the path in the container is used, all containers match without container column
                foreach( $container ? [$row->container . '::' . $row->path] : $this->keys( $keys, (string) $row->path ) as $key )
                {
                    if( array_key_exists( $key, $found ) ) {
                        $found[$key] ??= $this->assetInfo( $row );
                    }
                }
            }
        }

        $this->assets = Database::limit( array_replace( $this->assets, $found ), static::CACHE_SIZE, count( $found ) );
    }


    /**
     * Returns the decoded data of the entry merged with the data of its origins, fetched from the database if the entry has no data.
     *
     * @return array<string, mixed>
     */
    public function data( \stdClass $entry ): array
    {
        if( !property_exists( $entry, 'data' ) )
        {
            // the rows fetched for the current entries are kept, so they aren't fetched again by the next withData() call
            $rows = $this->dataRows;
            $entry = $this->withData( Collection::make( [$entry] ) )->first() ?? $entry;
            $this->dataRows += $rows;
        }

        return $this->decode( $entry->data ?? null );
    }


    /**
     * Fetches the published entries of the collections and site with the columns used by the import one by one.
     *
     * The data is fetched by data() or withData() when it's used because it contains the content of the entries.
     *
     * @return LazyCollection<int, \stdClass>
     */
    public function entries(): LazyCollection
    {
        return $this->published( self::ENTRY_COLUMNS )->cursor();
    }


    /**
     * Fetches the IDs, collections and URLs of the published entries one by one in import order.
     *
     * Only these columns are kept for all entries, the other columns are fetched by rows() when the entries are imported.
     *
     * @param bool $times TRUE to fetch the modification times too
     * @return LazyCollection<int, \stdClass>
     */
    public function ids( bool $times = false ): LazyCollection
    {
        return $this->published( $times ? array_merge( self::INDEX_COLUMNS, ['updated_at'] ) : self::INDEX_COLUMNS )->cursor();
    }


    /**
     * Returns the entry ID each collection is mounted on.
     *
     * @return array<string, string> Entry IDs by collection handle
     */
    public function mounts(): array
    {
        $mounts = [];

        foreach( $this->collections() as $handle => $collection )
        {
            if( is_string( $mount = $collection['settings']['mount'] ?? null ) && $mount !== '' ) {
                $mounts[$handle] = $mount;
            }
        }

        return $mounts;
    }


    /**
     * Tests if the first entry of the collection tree is the home page.
     *
     * @param string $collection Collection handle
     */
    public function expectsRoot( string $collection ): bool
    {
        return !empty( $this->settings( $collection )['structure']['root'] ?? false );
    }


    /**
     * Tests if the settings of the collection are stored in the database.
     *
     * @param string $collection Collection handle
     */
    public function hasSettings( string $collection ): bool
    {
        return isset( $this->collections()[$collection] );
    }


    /**
     * Tests if the collection has a structure, i.e. its entries are ordered by a tree.
     *
     * @param string $collection Collection handle
     */
    public function isStructured( string $collection ): bool
    {
        return !empty( $this->settings( $collection )['structure'] ?? null );
    }


    /**
     * Returns the tree of the collection built from the parents stored in the data of the entries.
     *
     * The Eloquent driver stores the parent entry of structured entries in their data, which is used if the
     * tree of the collection isn't stored in the database. The entries are ordered by their order and date.
     *
     * @param string $collection Collection handle
     * @return array<int, array<string, mixed>> Tree like the stored trees, empty if no entry has a parent
     */
    public function parentTree( string $collection ): array
    {
        $parents = [];

        foreach( $this->published( ['id', 'data'] )->where( 'collection', $collection )->cursor() as $row )
        {
            $parent = $this->decode( $row->data )['parent'] ?? null;
            $parents[(string) $row->id] = is_string( $parent ) || is_int( $parent ) ? (string) $parent : null;
        }

        if( array_filter( $parents, fn( $parent ) => $parent !== null && array_key_exists( $parent, $parents ) ) === [] ) {
            return [];
        }

        $children = [];

        foreach( $parents as $id => $parent )
        {
            // entries whose parent isn't published or which are their own ancestors are top level entries
            for( $ancestor = $parent, $depth = 0; $ancestor !== null && $ancestor !== (string) $id && $depth < count( $parents ); $depth++ ) {
                $ancestor = $parents[$ancestor] ?? null;
            }

            $children[$parent !== null && array_key_exists( $parent, $parents ) && $ancestor === null ? $parent : ''][] = (string) $id;
        }

        $build = function( string $id ) use ( &$build, $children ): array {
            return array_filter( ['entry' => $id, 'children' => array_map( $build, $children[$id] ?? [] )] );
        };

        return array_map( $build, $children[''] ?? [] );
    }


    /**
     * Tests if the entries of the collection have URLs in the site.
     *
     * Statamic only generates URLs for collections with a route. If the settings of the collection aren't known,
     * the entries are assumed to have URLs.
     *
     * @param string $collection Collection handle
     * @param string|null $site Site handle or NULL for the imported site
     */
    public function routable( string $collection, ?string $site = null ): bool
    {
        $settings = $this->settings( $collection );
        $site ??= $this->site;

        if( !array_key_exists( 'routes', $settings ) ) {
            return true;
        }

        // the routes can be the same for all sites or differ per site
        $routes = $settings['routes'];
        $route = is_array( $routes ) ? $routes[$site] ?? null : $routes;

        return is_string( $route ) && trim( $route ) !== '';
    }


    /**
     * Tests if the entry has a URL, i.e. an URI or a route of its collection in the site.
     *
     * @param object $entry Entry with URI and collection
     * @param string|null $site Site handle or NULL for the imported site
     */
    public function hasUrl( object $entry, ?string $site = null ): bool
    {
        return is_string( $entry->uri ?? null ) && $entry->uri !== '' || $this->routable( (string) ( $entry->collection ?? '' ), $site );
    }


    /**
     * Fetches the IDs, origins, sites and URLs of the published localized entries in the sites one by one.
     *
     * The entries of all sites are scanned once and their origins, sites and published states are collected for
     * origins() and unrelated() when all localized entries were iterated.
     *
     * @param array<int, string> $sites Site handles of the translations
     * @return LazyCollection<int, \stdClass>
     */
    public function localized( array $sites ): LazyCollection
    {
        if( $sites === [] || !$this->tables->hasColumn( 'entries', 'origin_id' ) ) {
            return LazyCollection::empty();
        }

        return LazyCollection::make( function() use ( $sites ) {
            $origins = $site = $published = [];
            // ordered by ID because the first localization of an entry in a site is used, see translations()
            $rows = $this->db->table( 'entries' )->whereIn( 'collection', $this->collections )->orderBy( 'id' )
                ->select( $this->columns( ['id', 'site', 'origin_id', 'published', 'collection', 'slug', 'uri'] ) )->cursor();

            foreach( $rows as $row )
            {
                $id = (string) $row->id;
                $site[$id] = (string) $row->site;
                $published[$id] = (bool) $row->published;

                if( $row->origin_id !== null )
                {
                    $origins[$id] = (string) $row->origin_id;

                    if( $published[$id] && in_array( $site[$id], $sites, true ) ) {
                        yield $row;
                    }
                }
            }

            $this->origins = $origins;
            $this->localizations = null;
            $this->scanned = ['site' => $site, 'published' => $published];
        } );
    }


    /**
     * Fetches the origins of the localized entries in all sites.
     *
     * Localized entries can originate from localized entries of other sites, also of sites which aren't imported.
     *
     * @return array<string, string> IDs of the origin entries by ID of the localized entries
     */
    public function origins(): array
    {
        if( $this->origins !== null ) {
            return $this->origins;
        }

        if( !$this->tables->hasColumn( 'entries', 'origin_id' ) ) {
            return $this->origins = [];
        }

        $origins = [];
        // ordered by ID because the first localization of an entry in a site is used, see translations()
        $rows = $this->db->table( 'entries' )->whereIn( 'collection', $this->collections )->whereNotNull( 'origin_id' )
            ->orderBy( 'id' )->select( ['id', 'origin_id'] )->cursor();

        foreach( $rows as $row ) {
            $origins[(string) $row->id] = (string) $row->origin_id;
        }

        return $this->origins = $origins;
    }


    /**
     * Fetches the published entries of the other sites which aren't localizations of published entries in the site.
     *
     * The entries of all sites are used because localized entries can originate from localized entries of
     * sites which aren't imported. They are scanned by localized() before, so nothing is returned without them.
     *
     * @param array<int, string> $sites Site handles of the translations
     * @return array{unrelated: list<int|string>, unpublished: list<int|string>} IDs of the entries which can't be imported
     *  as translations because they aren't localizations of entries in the site or their entries in the site aren't published
     */
    public function unrelated( array $sites ): array
    {
        if( $this->scanned === null ) {
            return ['unrelated' => [], 'unpublished' => []];
        }

        ['site' => $site, 'published' => $published] = $this->scanned;
        // all entries are needed as keys, so the origins are only followed to existing entries
        $origins = array_replace( array_fill_keys( array_keys( $site ), null ), $this->origins() );
        $this->scanned = null;

        // the entries of the site and all of their localizations share the topmost origin
        $root = fn( string $id ) => self::root( $origins, $id, fn( string $origin ) => array_key_exists( $origin, $origins ) );

        $roots = [];

        foreach( $site as $id => $handle )
        {
            if( $handle === $this->site ) {
                $roots[$key = $root( (string) $id )] = ( $roots[$key] ?? false ) || $published[$id];
            }
        }

        $ids = ['unrelated' => [], 'unpublished' => []];

        foreach( $site as $id => $handle )
        {
            if( $handle !== $this->site && in_array( $handle, $sites, true ) && $published[$id] && !( $roots[$key = $root( (string) $id )] ?? false ) ) {
                $ids[isset( $roots[$key] ) ? 'unpublished' : 'unrelated'][] = $id;
            }
        }

        return $ids;
    }


    /**
     * Fetches the entries imported next without their data.
     *
     * @param array<int|string> $ids IDs of the entries
     * @param bool $data TRUE to fetch the data together with the entries for the next withData() call
     * @return array<int|string, \stdClass> Entries by ID
     */
    public function rows( array $ids, bool $data = false ): array
    {
        $rows = [];
        $columns = $this->entryRowColumns( $data );
        $result = Database::chunked( $ids, fn( $chunk ) => $this->db->table( 'entries' )->whereIn( 'id', $chunk )->get( $columns ) );

        foreach( $result as $row ) {
            $rows[$row->id] = $data ? $this->keepData( $row ) : $row;
        }

        return $rows;
    }


    /**
     * Fetches the published translations of the entries in the sites of the languages without their data.
     *
     * Translations are entries in other sites whose origin is the entry or one of its translations, also of
     * sites which aren't imported. If the entry is a localization itself, the translations of its origin are
     * returned too.
     *
     * @param Collection<array-key, \stdClass> $entries Entries of the imported site
     * @param array<int, string> $sites Site handles of the translations
     * @param bool $data TRUE to fetch the data together with the translations for the next withData() call
     * @return array<string, array<string, \stdClass>> Translations by ID of the imported entry and site
     */
    public function translations( Collection $entries, array $sites, bool $data = false ): array
    {
        if( $sites === [] || $entries->isEmpty() || !$this->tables->hasColumn( 'entries', 'origin_id' ) ) {
            return [];
        }

        // the entries and their translations are grouped by the topmost origin of the entries
        $roots = $entries->mapWithKeys( fn( $entry ) => [(string) $entry->id => (string) ( $entry->root ?? $entry->id )] )->all();
        ['children' => $children, 'order' => $order] = $this->localizations();
        $rootOf = $found = [];

        // the topmost origin is the root of its own group
        foreach( array_values( $roots ) as $root ) {
            $rootOf[$root] = $root;
        }

        $next = array_map( strval( ... ), array_keys( $rootOf ) );

        for( $depth = 0; $next !== [] && $depth < static::ORIGIN_DEPTH; $depth++ )
        {
            $ids = $next;
            $next = [];

            // the localizations of all sites are used because translations can originate from sites which aren't imported
            foreach( $ids as $id )
            {
                foreach( $children[$id] ?? [] as $child )
                {
                    if( !isset( $rootOf[$child] ) ) {
                        $rootOf[$child] = $rootOf[$id];
                        $next[] = $child;
                    }
                }
            }
        }

        $columns = $this->entryRowColumns( $data );
        $rows = Database::chunked( array_keys( $rootOf ), fn( $chunk ) => $this->db->table( 'entries' )->whereIn( 'id', $chunk )->get( $columns ) );
        foreach( $rows as $row )
        {
            $row = $data ? $this->keepData( $row ) : $row;
            $row->root = $rootOf[(string) $row->id];

            // the published translations are grouped by their topmost origin, the first one per site is used like
            // the first localized entry in the site of the links and redirects, see localized()
            if( $row->published && in_array( (string) $row->site, $sites, true )
                && ( !( $other = $found[$row->root][(string) $row->site] ?? null )
                    || ( $order[(string) $row->id] ?? PHP_INT_MAX ) < ( $order[(string) $other->id] ?? PHP_INT_MAX ) )
            ) {
                $found[$row->root][(string) $row->site] = $row;
            }
        }

        $result = [];

        foreach( $roots as $id => $root )
        {
            if( isset( $found[$root] ) ) {
                $result[$id] = $found[$root];
            }
        }

        return $result;
    }


    /**
     * Returns the localizations by ID of their origin and the order of the localizations by ID.
     *
     * Both are built once from the origins of all localized entries instead of for each chunk of translations().
     *
     * @return array{children: array<string, list<string>>, order: array<string, int>} Localizations and their order
     */
    protected function localizations(): array
    {
        if( $this->localizations !== null ) {
            return $this->localizations;
        }

        $children = [];
        $origins = $this->origins();

        // localizations are in the collection of their origin, so the origins of the entries contain all localizations
        foreach( $origins as $id => $origin ) {
            $children[$origin][] = (string) $id;
        }

        // the order of the localizations by ID, which doesn't depend on the order of the fetched rows
        $order = array_flip( array_map( strval( ... ), array_keys( $origins ) ) );

        return $this->localizations = ['children' => $children, 'order' => $order];
    }


    /**
     * Returns copies of the entries with their data fetched, decoded and merged with the data of their origins at once.
     *
     * Localized entries only contain the values which differ from their origin entries, the others are inherited.
     * The values injected by the collection and the SEO Pro defaults are added too. The copies contain the ID of
     * the topmost origin as "root" property.
     *
     * @param Collection<array-key, \stdClass> $entries Entries without data
     * @return Collection<array-key, \stdClass>
     */
    public function withData( Collection $entries ): Collection
    {
        [$origin, $mapped, $columns] = $this->dataColumns();
        $rows = [];
        $next = $entries->pluck( 'id' )->map( strval( ... ) )->unique()->values()->all();

        // the entries and up to ORIGIN_DEPTH levels of their origins are fetched
        for( $depth = 0; $next !== [] && $depth <= static::ORIGIN_DEPTH; $depth++ )
        {
            // rows of the last call are reused, e.g. the origins of the translations which were imported before
            $fetch = array_values( array_filter( $next, fn( $id ) => !isset( $this->dataRows[$id] ) ) );
            $result = $fetch !== [] ? Database::chunked( $fetch, fn( $ids ) => $this->db->table( 'entries' )->whereIn( 'id', $ids )->get( $columns ) ) : [];

            foreach( $next as $id )
            {
                if( isset( $this->dataRows[$id] ) ) {
                    $rows[$id] = $this->dataRows[$id];
                }
            }

            foreach( $result as $row )
            {
                $parent = $origin && $row->origin_id !== null ? (string) $row->origin_id : null;
                $rows[(string) $row->id] = ['origin' => $parent, 'data' => $this->rowData( $row, $mapped, $parent !== null )];
            }

            $parents = array_map( fn( $id ) => $rows[$id]['origin'] ?? null, $next );
            $next = array_values( array_unique( array_diff( array_filter( $parents, fn( $id ) => $id !== null ), array_keys( $rows ) ) ) );
        }

        // only the rows of the last call are kept to limit the memory usage
        $this->dataRows = $rows;

        return $entries->map( function( $entry ) use ( $rows ) {
            [$data, $root] = $this->merged( (string) $entry->id, $rows );
            $data = $this->defaults( $data, (string) ( $entry->collection ?? '' ), (string) ( $entry->site ?? $this->site ) );
            return (object) ( ['data' => $data, 'root' => $root] + (array) $entry );
        } );
    }


    /**
     * Returns if the origin column exists, the mapped data columns and all columns which withData() fetches.
     *
     * @return array{0: bool, 1: array<int, string>, 2: array<int, string>} Origin column exists, mapped and fetched columns
     */
    protected function dataColumns(): array
    {
        $origin = $this->tables->hasColumn( 'entries', 'origin_id' );
        // fields can be stored in their own columns by the "map_data_to_columns" setting of the Eloquent driver
        $mapped = array_values( array_diff( $this->columns( $this->tables->columns( 'entries' ) ), self::DRIVER_COLUMNS ) );

        return [$origin, $mapped, array_merge( $origin ? ['id', 'origin_id', 'data'] : ['id', 'data'], $mapped )];
    }


    /**
     * Returns the columns of the entries fetched by rows() and translations().
     *
     * @param bool $data TRUE to fetch the columns of withData() too
     * @return array<int, string> Column names
     */
    protected function entryRowColumns( bool $data ): array
    {
        $columns = $this->columns( self::ENTRY_COLUMNS );
        return $data ? array_values( array_unique( array_merge( $columns, $this->dataColumns()[2] ) ) ) : $columns;
    }


    /**
     * Keeps the decoded data of the row for the next withData() call and removes it from the row.
     *
     * @param \stdClass $row Entry with its data and mapped columns
     * @return \stdClass Entry without data like the ones fetched by rows() without data
     */
    protected function keepData( \stdClass $row ): \stdClass
    {
        [$origin, $mapped] = $this->dataColumns();
        $parent = $origin && $row->origin_id !== null ? (string) $row->origin_id : null;
        $this->dataRows[(string) $row->id] = ['origin' => $parent, 'data' => $this->rowData( $row, $mapped, $parent !== null )];

        foreach( array_merge( ['data'], $mapped ) as $column ) {
            unset( $row->{$column} );
        }

        return $row;
    }


    /**
     * Tests if the entry exists and is published in any site.
     *
     * Statamic redirects to drafts too but visitors get the not found page then because drafts aren't shown.
     *
     * @param string $id Entry ID
     */
    public function hasEntry( string $id ): bool
    {
        // redirects often point to the same entries
        if( !isset( $this->hasEntries[$id] ) )
        {
            $this->hasEntries[$id] = $this->db->table( 'entries' )->where( 'id', $id )->where( 'published', true )->exists();
            $this->hasEntries = Database::limit( $this->hasEntries, static::CACHE_SIZE );
        }

        return $this->hasEntries[$id];
    }


    /**
     * Tests if the entries exist and are published in any site at once for hasEntry().
     *
     * @param array<int, string> $ids Entry IDs
     */
    public function prefetchEntries( array $ids ): void
    {
        if( ( $ids = array_values( array_filter( array_unique( $ids ), fn( $id ) => !isset( $this->hasEntries[$id] ) ) ) ) === [] ) {
            return;
        }

        $found = Database::chunked( $ids, fn( $chunk ) => $this->db->table( 'entries' )->whereIn( 'id', $chunk )->where( 'published', true )->pluck( 'id' ) )
            ->map( fn( $id ) => (string) $id )->flip();

        foreach( $ids as $id ) {
            $this->hasEntries[$id] = $found->has( $id );
        }

        $this->hasEntries = Database::limit( $this->hasEntries, static::CACHE_SIZE, count( $ids ) );
    }


    /**
     * Returns the IDs of the published entries of a collection which isn't structured in the sort order of Statamic.
     *
     * Statamic sorts the entries by the "sort_field" and "sort_dir" settings of the collection, by default dated
     * collections by date in descending order and the other collections by title.
     *
     * @param string $collection Collection handle
     * @return array<int, int|string>|null Entry IDs in sort order or NULL if the tree defines the order or it's unknown
     */
    public function sorted( string $collection ): ?array
    {
        $settings = $this->settings( $collection );

        // the sort order of collections without stored settings is unknown
        if( !$this->hasSettings( $collection ) || $this->isStructured( $collection ) ) {
            return null;
        }

        $field = is_string( $settings['sort_field'] ?? null ) && $settings['sort_field'] !== '' ? $settings['sort_field'] : null;
        $dir = match( is_string( $settings['sort_dir'] ?? null ) ? strtolower( $settings['sort_dir'] ) : null ) {
            'asc' => 'asc',
            'desc' => 'desc',
            default => $field === null && !empty( $settings['dated'] ) ? 'desc' : 'asc',
        };
        $field ??= !empty( $settings['dated'] ) ? 'date' : 'title';

        if( !preg_match( '/^[A-Za-z_][\w]*$/', $field ) ) {
            return null;
        }

        $column = in_array( $field, $this->tables->columns( 'entries' ), true ) ? $field : 'data->' . $field;

        return $this->db->table( 'entries' )
            ->where( 'site', $this->site )
            ->where( 'published', true )
            ->where( 'collection', $collection )
            ->orderBy( $column, $dir )
            ->orderBy( 'id' )
            ->pluck( 'id' )
            ->all();
    }


    /**
     * Tests if the entries of the collection must be imported again although they weren't changed.
     *
     * This is the case if the collection was changed since or if its entries are hidden depending on their dates.
     *
     * @param string $collection Collection handle
     * @param int $since Timestamp of the --since option
     */
    public function refresh( string $collection, int $since ): bool
    {
        $settings = $this->settings( $collection );
        $updated = $this->collections()[$collection]['updated'] ?? null;

        return $updated !== null && $updated >= $since
            || !empty( $settings['dated'] ) && (
                in_array( $settings['future_date_behavior'] ?? null, ['private', 'unlisted'], true )
                || in_array( $settings['past_date_behavior'] ?? null, ['private', 'unlisted'], true )
            );
    }


    /**
     * Returns the title of the entry or its slug if it has no title.
     *
     * @param array<string, mixed> $data Decoded entry data
     */
    public function title( object $entry, array $data ): string
    {
        return (string) ( ( is_string( $data['title'] ?? null ) ? $data['title'] : '' ) ?: ( $entry->slug ?? '' ) ?: 'Untitled' );
    }


    /**
     * Fetches the trees of the structured collections in the site.
     *
     * The trees of the site are used, the ones without locale only if there's none of the site.
     *
     * @return array<string, array<int, array<string, mixed>>> Trees by collection handle
     */
    public function trees(): array
    {
        if( !$this->tables->has( 'trees' ) ) {
            return [];
        }

        $rows = $this->db->table( 'trees' )
            ->where( 'type', 'collection' )
            ->whereIn( 'handle', $this->collections )
            ->where( fn( $query ) => $query->where( 'locale', $this->site )->orWhereNull( 'locale' ) )
            ->get( ['handle', 'locale', 'tree'] )
            ->sortBy( fn( $row ) => $row->locale === null ? 1 : 0 );

        $trees = [];

        foreach( $rows as $row )
        {
            if( !isset( $trees[(string) $row->handle] ) && ( $tree = array_values( $this->decode( $row->tree ) ) ) !== [] ) {
                $trees[(string) $row->handle] = $tree;
            }
        }

        return $trees;
    }


    /**
     * Returns the information of the asset used for the imported file.
     *
     * @param \stdClass $row assets_meta record
     * @return array{name: string, extension: string, mime: string, alt: string} Title, alt text or file name, the extension, the MIME type and the alt text of the asset
     */
    protected function assetInfo( \stdClass $row ): array
    {
        $info = $this->decode( $row->meta ?? null );
        $mime = is_string( $info['mime_type'] ?? null ) && preg_match( '#^[\w.+-]+/[\w.+-]+$#', $info['mime_type'] ) ? strtolower( $info['mime_type'] ) : '';
        $meta = is_array( $info['data'] ?? null ) ? $info['data'] : [];
        $path = (string) $row->path;

        $names = array_filter( [$meta['title'] ?? null, $meta['alt'] ?? null, $row->filename ?? null], fn( $value ) => is_string( $value ) && trim( $value ) !== '' );
        $ext = is_string( $row->extension ?? null ) && $row->extension !== '' ? $row->extension : pathinfo( $path, PATHINFO_EXTENSION );

        return [
            'name' => trim( (string) ( reset( $names ) ?: pathinfo( $path, PATHINFO_FILENAME ) ) ),
            'extension' => $ext,
            'mime' => $mime,
            'alt' => is_string( $meta['alt'] ?? null ) ? trim( $meta['alt'] ) : '',
        ];
    }


    /**
     * Returns the entry data with the values the collection injects into its entries and the SEO Pro defaults.
     *
     * Statamic uses the injected values (the "cascade") if the entry has no own values. SEO Pro merges the
     * values of its site defaults, the section defaults injected by the collection and the ones of the entry.
     *
     * @param array<string, mixed> $data Decoded entry data
     * @param string $collection Collection handle
     * @param string $site Site handle of the entry
     * @return array<string, mixed> Entry data with defaults
     */
    protected function defaults( array $data, string $collection, string $site ): array
    {
        $inject = $this->decode( $this->settings( $collection )['inject'] ?? [] );
        $result = array_replace( $inject, $data );

        if( ( $seo = $this->seo->values( $data['seo'] ?? null, $inject['seo'] ?? null, $site ) ) !== [] ) {
            $result['seo'] = $seo;
        }

        return $result;
    }


    /**
     * Returns the decoded data of an entries record including the fields stored in their own columns.
     *
     * Localized entries only use the fields listed in their localized fields like the Eloquent driver, the
     * other fields are inherited from their origin.
     *
     * @param \stdClass $row Entries record
     * @param array<int, string> $mapped Columns containing data fields
     * @param bool $localized TRUE if the entry has an origin
     * @return array<string, mixed> Decoded data
     */
    protected function rowData( \stdClass $row, array $mapped, bool $localized ): array
    {
        $data = $this->decode( $row->data );

        foreach( $mapped as $column )
        {
            if( ( $value = $row->{$column} ?? null ) !== null ) {
                $data[$column] = is_string( $value ) && preg_match( '/^\s*[\[{]/', $value ) && is_array( $json = json_decode( $value, true ) ) ? $json : $value;
            }
        }

        $fields = $data[self::LOCALIZED_KEY] ?? null;
        unset( $data[self::LOCALIZED_KEY] );

        return $localized && is_array( $fields ) ? array_intersect_key( $data, array_flip( array_filter( $fields, 'is_string' ) ) ) : $data;
    }


    /**
     * Returns the existing columns of the entries from the given ones.
     *
     * @param array<int, string> $names Column names
     * @return array<int, string> Existing column names
     */
    protected function columns( array $names ): array
    {
        return array_values( array_intersect( $names, $this->tables->columns( 'entries' ) ) );
    }


    /**
     * Returns the keys of the assets with the path in any container.
     *
     * @param array<int, string> $keys Assets like "container::path"
     * @param string $path Path of the asset
     * @return array<int, string> Matching keys
     */
    protected function keys( array $keys, string $path ): array
    {
        return array_values( array_filter( $keys, fn( $key ) => ( explode( '::', $key, 2 )[1] ?? '' ) === $path ) );
    }


    /**
     * Returns the data of the entry merged with the data of its origins and the ID of its topmost origin.
     *
     * @param string $id Entry ID
     * @param array<string, array{origin: string|null, data: array<string, mixed>}> $rows Fetched entries by ID
     * @return array{0: array<string, mixed>, 1: string} Merged data and the ID of the topmost origin
     */
    protected function merged( string $id, array $rows ): array
    {
        $chain = [];

        // origins which weren't fetched or loops end the chain, which contains the entry and up to ORIGIN_DEPTH origins
        while( isset( $rows[$id] ) && !isset( $chain[$id] ) && count( $chain ) <= static::ORIGIN_DEPTH )
        {
            $chain[$id] = $rows[$id]['data'];

            if( ( $id = $rows[$id]['origin'] ) === null ) {
                break;
            }
        }

        $root = (string) ( array_key_last( $chain ) ?? $id );

        return [array_replace( ...array_reverse( array_values( $chain ) ) ?: [[]] ), $root];
    }


    /**
     * Returns the query for the published entries of the collections and site in import order.
     *
     * @param array<int, string> $columns Fetched columns if they exist
     */
    protected function published( array $columns ): \Illuminate\Database\Query\Builder
    {
        return $this->db
            ->table( 'entries' )
            ->where( 'site', $this->site )
            ->where( 'published', true )
            ->whereIn( 'collection', $this->collections )
            ->orderBy( 'order', 'asc' )
            ->orderBy( 'date', 'asc' )
            ->select( $this->columns( $columns ) );
    }


    /**
     * Returns the ID of the topmost origin of the entry by following up to ORIGIN_DEPTH origins.
     *
     * @param array<string, string|null> $origins IDs of the origin entries by ID of the localized entries
     * @param string $id ID of the entry
     * @param \Closure(string): bool|null $follow Tests if the origin is followed, all origins are followed if NULL
     * @return string ID of the topmost origin or of the entry itself if it has no origin
     */
    public static function root( array $origins, string $id, ?\Closure $follow = null ): string
    {
        for( $depth = 0; ( $origin = $origins[$id] ?? null ) !== null && ( !$follow || $follow( (string) $origin ) ) && $depth < self::ORIGIN_DEPTH; $depth++ ) {
            $id = (string) $origin;
        }

        return $id;
    }


    /**
     * Returns the decoded data of an entry, blueprint or fieldset.
     *
     * @param mixed $data JSON encoded or decoded data or NULL if there is no data
     * @return array<string, mixed>
     */
    public static function decode( mixed $data ): array
    {
        if( is_string( $data ) ) {
            return (array) ( json_decode( $data, true ) ?: [] );
        }

        // decoded data is used as is, only objects are converted to arrays
        if( is_array( $data ) ) {
            return $data;
        }

        return (array) json_decode( (string) json_encode( $data ?? [] ), true );
    }


    /**
     * Returns the settings and modification times of the imported collections.
     *
     * @return array<string, array{settings: array<string, mixed>, updated: int|null}> Settings and modification times by collection handle
     */
    protected function collections(): array
    {
        if( $this->settings === null )
        {
            $this->settings = [];

            if( $this->tables->has( 'collections' ) )
            {
                // the table is small, so all columns are fetched instead of listing the existing columns first
                $rows = $this->db->table( 'collections' )->whereIn( 'handle', $this->collections )->get()
                    ->filter( fn( $row ) => property_exists( $row, 'settings' ) );

                foreach( $rows as $row )
                {
                    // compared with the --since date like the modification times of the entries
                    $time = Date::timestamp( $row->updated_at ?? null );
                    $this->settings[(string) $row->handle] = ['settings' => $this->decode( $row->settings ), 'updated' => $time !== Date::UNKNOWN_TIME ? $time : null];
                }
            }
        }

        return $this->settings;
    }


    /**
     * Returns the settings of the collection.
     *
     * @param string $collection Collection handle
     * @return array<string, mixed> Collection settings, empty if the collection or its settings don't exist
     */
    protected function settings( string $collection ): array
    {
        return $this->collections()[$collection]['settings'] ?? [];
    }
}
