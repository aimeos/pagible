<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import;

use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\PageStatus;
use Aimeos\Cms\Scout;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;


/**
 * Page helpers shared by the importers.
 */
class Pages
{
    /** Status of disabled pages */
    public const STATUS_DISABLED = PageStatus::Disabled->value;
    /** Status of published pages */
    public const STATUS_PUBLISHED = PageStatus::Enabled->value;
    /** Status of published pages hidden in the navigation */
    public const STATUS_HIDDEN = PageStatus::Hidden->value;
    /** Tag of the imported pages */
    public const TAG_PAGE = 'page';
    /** Tag of the root pages */
    public const TAG_ROOT = 'root';
    /** Tag of the imported blog articles */
    public const TAG_ARTICLE = 'article';

    /** @var \WeakMap<PageView, string>|null Page variants created by the import which haven't been published yet and the ID reserved for their first version */
    protected static ?\WeakMap $created = null;


    /**
     * Creates a page and appends it to the parent page if given.
     *
     * The page isn't indexed because the importers publish it afterwards, which indexes it.
     * The variant is stored like publishing its first version with the content and meta data
     * stores it, so publishing the version by publish() doesn't need to update it again.
     *
     * @param array<string, mixed> $data Page data
     * @param array<int|string, mixed> $content Content elements
     * @param PageView|null $parent Parent page or NULL for a root page
     * @param string|null $created Creation date of the page or NULL for the current date
     * @param array<string, mixed> $meta Meta data of the first version
     * @return PageView Created page
     */
    public static function create( array $data, array $content, ?PageView $parent = null, ?string $created = null, array $meta = [] ) : PageView
    {
        $node = new Page( ['source' => (string) ( $data['lang'] ?? '' )] );
        if( $parent )
        {
            // the node of the parent is loaded once per parent, its bounds are refreshed before each insert
            $parentNode = $parent->page;

            if( !$parentNode instanceof Page || $parentNode->trashed() ) {
                $parentNode = Page::findOrFail( $parent->id );
            }

            $node->appendToNode( $parentNode )->save();
        }
        else
        {
            $node->save();
        }

        // the creation date is stored with the new page instead of updating it afterwards
        $values = $data + self::published( self::aux( $content, $meta ) ) + ( $created ? ['created_at' => $created] : [] );

        $variant = Scout::mute( [PageView::class], fn() => $node->variants()->forceCreate( $values ) );

        // the page view is built from the new page and variant instead of reading it again,
        // the columns without value because they are NULL in the database are added too
        $view = ( new PageView() )->newFromBuilder( array_fill_keys( Page::FIELDS, null ) )->synced(
            $node, $variant->setRawAttributes( $variant->getAttributes() + array_fill_keys( [...PageVariant::FIELDS, 'deleted_at'], null ), true )
        );

        return self::created( $view );
    }


    /**
     * Remembers that the page variant has just been created, so publishing it doesn't look for its references.
     *
     * The latest version ID of the new variant, e.g. from published(), is used for its first version.
     *
     * @param PageView $page New page variant which hasn't been published yet
     * @return PageView Same page variant
     */
    public static function created( PageView $page ) : PageView
    {
        self::$created ??= new \WeakMap();
        self::$created[$page] = (string) $page->latest_id;

        return $page;
    }


    /**
     * Returns the auxiliary data of a version with the content elements and the meta data.
     *
     * Empty meta data isn't stored, so it's the same as missing meta data when versions are compared.
     *
     * @param array<int|string, mixed> $content Content elements
     * @param array<string, mixed> $meta Meta data
     * @return array<string, mixed> Auxiliary data with "content" and "meta" if the meta data isn't empty
     */
    public static function aux( array $content, array $meta = [] ) : array
    {
        return ['content' => $content] + ( $meta ? ['meta' => $meta] : [] );
    }


    /**
     * Returns the variant values stored by publishing a version with the auxiliary data and a new version ID.
     *
     * New variants are inserted with these values, so publishing their first version doesn't change
     * them again. The latest version ID is reserved for the first version by created().
     *
     * @param array<string, mixed> $aux Auxiliary data of the first version like content, config and meta
     * @return array<string, mixed> Variant values including the content, config, meta data and latest version ID
     */
    public static function published( array $aux ) : array
    {
        // versions store the meta data and configuration in their canonical form
        $version = ( new Version() )->forceFill( ['aux' => $aux] );

        // the same values as PageView::values() and the ID of the first version, which is created by newVersion()
        return [
            'content' => $version->aux->content ?? [],
            'config' => $version->aux->config ?? new \stdClass(),
            'meta' => $version->aux->meta ?? new \stdClass(),
            'latest_id' => $version->newUniqueId(),
        ];
    }


    /**
     * Returns the pages matching the conditions for each of the values of the column at once.
     *
     * Trashed pages are returned too but not restored, use find() to restore them. If the database compares
     * the values case or accent insensitively like MySQL, pages whose value only differs in case or accents
     * are used for values without an exact match because they use the value according to the database.
     * Exact matches are preferred and the database is asked again which of these values it considers equal,
     * so case and accent sensitive databases don't return pages of other values.
     *
     * @param array<string, mixed> $where Column/value pairs
     * @param string $column Column the values are compared to
     * @param array<int, string> $values Values of the column
     * @param array<int, string> $columns Columns of the pages which are fetched, must contain the compared column
     * @return array<string, PageView|null> Pages by column value, NULL for values without a page
     */
    public static function findAll( array $where, string $column, array $values, array $columns = ['*'] ) : array
    {
        $pages = array_fill_keys( $values, null );
        $fetch = fn( array $values, array $columns ) => Database::chunked( $values,
            fn( $chunk ) => PageView::withTrashed()->where( $where )->whereIn( $column, $chunk )->get( $columns ) );

        $folded = [];

        // numeric keys are converted to integers by PHP
        foreach( $fetch( array_map( strval( ... ), array_keys( $pages ) ), $columns ) as $page )
        {
            if( $page instanceof PageView )
            {
                $value = (string) $page->getAttribute( $column );
                $folded[self::fold( $value )][] = $page;

                if( array_key_exists( $value, $pages ) ) {
                    $pages[$value] ??= $page;
                }
            }
        }

        // values without exact match which differ from the values of returned pages only in case or accents
        $unmatched = [];

        foreach( $pages as $value => $page )
        {
            if( $page === null && isset( $folded[self::fold( (string) $value )] ) ) {
                $unmatched[] = (string) $value;
            }
        }

        if( $unmatched === [] ) {
            return $pages;
        }

        // values of the pages the database considers equal to the unmatched values, none for case and accent sensitive databases
        $equal = $fetch( $unmatched, [$column] )->mapWithKeys( fn( $page ) => [(string) $page->getAttribute( $column ) => true] )->all();

        foreach( $unmatched as $value )
        {
            foreach( $folded[self::fold( $value )] as $page )
            {
                if( isset( $equal[(string) $page->getAttribute( $column )] ) )
                {
                    $pages[$value] = $page;
                    break;
                }
            }
        }

        return $pages;
    }


    /**
     * Returns the key values are compared by if the database compares them case and accent insensitively.
     *
     * Without the "intl" extension, only the case is ignored.
     *
     * @param string $value Column value
     * @return string Value in lower case without accents
     */
    protected static function fold( string $value ) : string
    {
        $key = mb_strtolower( $value );

        if( class_exists( \Normalizer::class ) && ( $decomposed = \Normalizer::normalize( $key, \Normalizer::FORM_D ) ) !== false ) {
            $key = (string) preg_replace( '/\p{Mn}+/u', '', $decomposed );
        }

        return $key;
    }


    /**
     * Returns the pages which use the URL paths in the domain at once, also if trashed.
     *
     * Pages of previous imports may use URL paths with leading slash, the ones without are preferred.
     *
     * @param string $domain Domain of the pages
     * @param array<int, string> $paths URL paths with or without leading slash
     * @param array<int, string> $columns Columns of the pages which are fetched, must contain the path
     * @return array<string, PageView|null> Pages by URL path without slashes, NULL for paths without a page
     */
    public static function byPaths( string $domain, array $paths, array $columns = ['*'] ) : array
    {
        $paths = array_values( array_unique( array_map( fn( $path ) => trim( $path, '/' ), $paths ) ) );

        if( $paths === [] ) {
            return [];
        }

        $pages = self::findAll( ['domain' => $domain], 'path', array_merge( $paths, array_map( fn( $path ) => '/' . $path, $paths ) ), $columns );
        $result = [];

        foreach( $paths as $path ) {
            $result[$path] = $pages[$path] ?? $pages['/' . $path] ?? null;
        }

        return $result;
    }


    /**
     * Returns the first page matching the conditions and restores it if it's trashed.
     *
     * @param array<string, mixed> $where Column/value pairs
     * @return PageView|null Found page or NULL if none matches
     */
    public static function find( array $where ) : ?PageView
    {
        $page = PageView::withTrashed()->where( $where )->first();

        if( $page?->trashed() )
        {
            $page->page->restore();
            // loaded again because the view row still contains the deletion date and the old values
            $page = PageView::where( $where )->whereKey( $page->id )->firstOrFail();
        }

        return $page;
    }


    /**
     * Returns the root page, the one of the domain if a domain is given.
     *
     * @param string|null $domain Domain of the root page or NULL for the first root page of any domain
     */
    public static function root( ?string $domain = null ) : ?PageView
    {
        return PageView::where( 'tag', self::TAG_ROOT )->when( $domain !== null, fn( $query ) => $query->where( 'domain', $domain ) )->first();
    }


    /**
     * Tests if the published page already contains the page data, content and meta data.
     *
     * Random IDs of the content elements are ignored because the importers create new ones each run,
     * stable IDs like the ones of HTML anchors are compared, see Elements::stable().
     *
     * @param PageView $page Published page or page variant
     * @param array<string, mixed> $data Page data of the new version
     * @param array<string, mixed> $aux Auxiliary data of the new version like content, config and meta
     * @return bool TRUE if publishing a new version wouldn't change the page
     */
    public static function unchanged( PageView $page, array $data, array $aux ) : bool
    {
        foreach( $data as $key => $value )
        {
            if( self::normalize( $page->getAttribute( $key ) ) !== self::normalize( $value ) ) {
                return false;
            }
        }

        return self::sameAux( fn( $key ) => $page->getAttribute( $key ), $aux );
    }


    /**
     * Tests if the version contains the page data, content, meta data and publication date.
     *
     * Random IDs of the content elements are ignored because the importers create new ones each run,
     * stable IDs like the ones of HTML anchors are compared, see Elements::stable().
     *
     * @param Version $version Existing version
     * @param array<string, mixed> $data Page data of the new version
     * @param array<string, mixed> $aux Auxiliary data of the new version like content, config and meta
     * @param string|null $publishAt Publication date of the new version or NULL for none
     * @return bool TRUE if the version is the same
     */
    public static function same( Version $version, array $data, array $aux, ?string $publishAt ) : bool
    {
        $at = $version->getRawOriginal( 'publish_at' );

        if( ( $at !== null ? strtotime( (string) $at ) : null ) !== ( $publishAt !== null ? strtotime( $publishAt ) : null ) ) {
            return false;
        }

        if( self::normalize( self::versionData( $version ) ) !== self::normalize( $data ) ) {
            return false;
        }

        return self::sameAux( fn( $key ) => $version->aux->{$key} ?? [], $aux );
    }


    /**
     * Tests if the existing content, config and meta data are the same as the ones of the new version.
     *
     * Random IDs of the content elements are ignored because the importers create new ones each run,
     * stable IDs like the ones of HTML anchors are compared, see Elements::stable().
     *
     * @param \Closure(string): mixed $current Returns the existing value of "content", "config" or "meta"
     * @param array<string, mixed> $aux Auxiliary data of the new version like content, config and meta
     * @return bool TRUE if all of them are the same
     */
    protected static function sameAux( \Closure $current, array $aux ) : bool
    {
        foreach( ['content', 'config', 'meta'] as $key )
        {
            if( self::elements( $current( $key ) ) !== self::elements( $aux[$key] ?? [] ) ) {
                return false;
            }
        }

        return true;
    }


    /**
     * Returns the page data of the version without its schedule.
     *
     * @param Version $version Existing version
     * @return array<string, mixed> Page data without "scheduled"
     */
    protected static function versionData( Version $version ) : array
    {
        return array_diff_key( (array) $version->data, ['scheduled' => null] );
    }


    /**
     * Creates a new version of the page and publishes it.
     *
     * @param PageView $page Page to publish
     * @param array<string, mixed> $data Page data of the version
     * @param array<string, mixed> $aux Auxiliary data of the version like content, config and meta
     * @param array<string> $fileIds IDs of the files referenced by the version
     * @param array<string> $elementIds IDs of the shared elements referenced by the version
     * @param string $lang Language of the version
     * @param string $editor Editor name for the version
     */
    public static function publish( PageView $page, array $data, array $aux, array $fileIds, array $elementIds,
        string $lang, string $editor ) : void
    {
        // the version is inserted as published because it's published right away within the transaction of the import
        $version = self::newVersion( $page, $data, $aux, $fileIds, $elementIds, $lang, $editor, published: true );
        // new page variants have no published references and the first publication adds them
        $version->unreferenced = isset( self::$created[$page] );
        unset( self::$created[$page] );

        // publishing saves the latest version ID together with the published values
        $page->latest_id = $version->id;
        $page->publish( $version );
    }


    /**
     * Publishes a copy of the published version of the page which disables it.
     *
     * The schedule of the version is removed, so the page isn't enabled again by the "cms:publish" command.
     *
     * @param PageView $page Page in the language of the version
     * @param Version $version Published version of the page
     * @param array<string> $fileIds IDs of the files referenced by the version
     * @param array<string> $elementIds IDs of the shared elements referenced by the version
     * @param string $editor Editor name for the new version
     */
    public static function disable( PageView $page, Version $version, array $fileIds, array $elementIds, string $editor ) : void
    {
        $data = array_replace( self::versionData( $version ), ['status' => self::STATUS_DISABLED] );
        $aux = (array) self::toArray( $version->aux );

        self::publish( $page, $data, $aux, $fileIds, $elementIds, (string) $page->lang, $editor );
    }


    /**
     * Returns the IDs of the page variants which have a published version at once, see publishedVersions().
     *
     * @param array<int, string> $variantIds IDs of the page variants
     * @return array<string, true> Variant IDs with published version as keys
     */
    public static function publishedIds( array $variantIds ) : array
    {
        if( ( $variantIds = array_values( array_unique( $variantIds ) ) ) === [] ) {
            return [];
        }

        $ids = Database::chunked( $variantIds, fn( $chunk ) => Version::where( 'versionable_type', ( new PageView() )->getMorphClass() )
            ->whereIn( 'versionable_id', $chunk )->where( 'published', true )->distinct()->toBase()->pluck( 'versionable_id' ) );

        return array_fill_keys( $ids->map( strval( ... ) )->all(), true );
    }


    /**
     * Returns the latest published versions of the page variants with the IDs of their files and shared elements at once.
     *
     * The versions are looked up by their IDs first, so only the latest one of each variant is fetched with its data.
     *
     * @param array<int, string> $variantIds IDs of the page variants
     * @return array<string, array{version: Version, files: array<int, string>, elements: array<int, string>}> Versions and references by variant ID
     */
    public static function publishedVersions( array $variantIds ) : array
    {
        if( ( $variantIds = array_values( array_unique( $variantIds ) ) ) === [] ) {
            return [];
        }

        // the same order as PageView::versions(), the first version of each variant is its latest published one
        // all versions of a variant are in the same chunk, so the first one of each variant is still its latest one
        $ids = Database::chunked( $variantIds, fn( $chunk ) => Version::where( 'versionable_type', ( new PageView() )->getMorphClass() )
            ->whereIn( 'versionable_id', $chunk )->where( 'published', true )->orderByDesc( 'created_at' )->orderByDesc( 'id' )->toBase()
            ->get( ['id', 'versionable_id'] ) )->unique( 'versionable_id' )->pluck( 'id' )->map( strval( ... ) )->values()->all();

        if( $ids === [] ) {
            return [];
        }

        $files = self::versionRefs( ( new Version() )->files(), $ids );
        $elements = self::versionRefs( ( new Version() )->elements(), $ids );
        $list = [];

        foreach( Database::chunked( $ids, fn( $chunk ) => Version::whereIn( 'id', $chunk )->get() ) as $version )
        {
            $id = (string) $version->id;
            $list[(string) $version->versionable_id] = ['version' => $version, 'files' => $files[$id] ?? [], 'elements' => $elements[$id] ?? []];
        }

        return $list;
    }


    /**
     * Returns the IDs of the files or shared elements referenced by the versions, also of trashed ones like allRelatedIds().
     *
     * @param BelongsToMany<covariant \Illuminate\Database\Eloquent\Model, Version> $relation Files or elements relation of a version
     * @param array<int, string> $ids Version IDs
     * @return array<string, array<int, string>> Referenced IDs by version ID
     */
    protected static function versionRefs( BelongsToMany $relation, array $ids ) : array
    {
        $foreign = $relation->getForeignPivotKeyName();
        $related = $relation->getRelatedPivotKeyName();
        $refs = [];

        foreach( Database::chunked( $ids, fn( $chunk ) => $relation->newPivotStatement()->whereIn( $foreign, $chunk )->get( [$foreign, $related] ) ) as $row ) {
            $refs[(string) $row->{$foreign}][] = (string) $row->{$related};
        }

        return $refs;
    }


    /**
     * Creates a new version of the page as its latest version without publishing it.
     *
     * Versions with a publication date are published by the "cms:publish" command at that time.
     *
     * @param PageView $page Page of the version
     * @param array<string, mixed> $data Page data of the version
     * @param array<string, mixed> $aux Auxiliary data of the version like content, config and meta
     * @param array<string> $fileIds IDs of the files referenced by the version
     * @param array<string> $elementIds IDs of the shared elements referenced by the version
     * @param string $lang Language of the version
     * @param string $editor Editor name for the version
     * @param string|null $publishAt Date and time when the version is published or NULL for a draft
     * @param bool $latest FALSE if another version is created afterwards, so only the last one is stored as latest version
     * @return Version Created version
     */
    public static function version( PageView $page, array $data, array $aux, array $fileIds, array $elementIds,
        string $lang, string $editor, ?string $publishAt = null, bool $latest = true ) : Version
    {
        $version = self::newVersion( $page, $data, $aux, $fileIds, $elementIds, $lang, $editor, $publishAt );

        if( $latest ) {
            PageVariant::whereKey( $page->variant_id )->toBase()->update( ['latest_id' => $version->id] );
        }

        $page->latest_id = $version->id;

        return $version;
    }


    /**
     * Creates a new version of the page with its file and element references.
     *
     * @param PageView $page Page of the version
     * @param array<string, mixed> $data Page data of the version
     * @param array<string, mixed> $aux Auxiliary data of the version like content, config and meta
     * @param array<string> $fileIds IDs of the files referenced by the version
     * @param array<string> $elementIds IDs of the shared elements referenced by the version
     * @param string $lang Language of the version
     * @param string $editor Editor name for the version
     * @param string|null $publishAt Date and time when the version is published or NULL for a draft
     * @param bool $published TRUE if the version is published right away by the caller
     * @return Version Created version
     */
    protected static function newVersion( PageView $page, array $data, array $aux, array $fileIds, array $elementIds,
        string $lang, string $editor, ?string $publishAt = null, bool $published = false ) : Version
    {
        $values = [
            'lang' => $lang,
            'data' => $data,
            'aux' => $aux,
            'editor' => $editor,
            'publish_at' => $publishAt,
        ];

        // the first version of a new variant gets the ID already stored as its latest version ID
        if( ( $id = self::$created[$page] ?? '' ) !== '' && $id === (string) $page->latest_id )
        {
            $values['id'] = $id;
            self::$created[$page] = '';
        }

        $version = $page->newDraft( $values + ( $published ? ['published' => true] : [] ), ['files' => $fileIds, 'elements' => $elementIds] );
        $version->publishing = $published;

        return $version;
    }


    /**
     * Returns the content elements or meta data without the random IDs of the elements for comparison.
     *
     * Stable IDs are kept, so pages imported before or with another element at the position get a new version
     * with the stable IDs, e.g. after an HTML anchor has been added. Stable IDs which aren't used any more
     * are ignored like random IDs, so removing an anchor doesn't change the page if nothing else changes.
     *
     * @param mixed $value List or map of elements
     * @return array<int|string, mixed> Normalized elements
     */
    protected static function elements( mixed $value ) : array
    {
        $items = self::normalize( $value );
        $strip = fn( $item ) => is_array( $item ) && !Elements::stable( $item['id'] ?? null ) ? array_diff_key( $item, ['id' => null] ) : $item;

        return is_array( $items ) ? array_map( $strip, $items ) : [];
    }


    /**
     * Converts the value to scalars and arrays with sorted keys, e.g. for values read from JSON columns.
     *
     * Scalars become strings, so NULL is an empty string like FALSE, because columns and JSON data
     * may store empty values differently than the importers pass them.
     */
    public static function normalize( mixed $value ) : mixed
    {
        if( is_object( $value ) ) {
            $value = self::toArray( $value );
        }

        if( !is_array( $value ) ) {
            return is_scalar( $value ) || $value === null ? (string) $value : $value;
        }

        $value = array_map( fn( $item ) => self::normalize( $item ), $value );

        if( !array_is_list( $value ) ) {
            ksort( $value );
        }

        return $value;
    }


    /**
     * Converts objects like the decoded JSON data of versions to associative arrays.
     *
     * @param mixed $value Object, array or scalar value
     * @return mixed Value with objects converted to arrays
     */
    protected static function toArray( mixed $value ) : mixed
    {
        return json_decode( (string) json_encode( $value ), true );
    }
}
