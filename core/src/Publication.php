<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Database\PageLangs;
use Aimeos\Cms\Translation\Sync;
use Aimeos\Cms\Exceptions\PermissionException;
use Aimeos\Cms\Events\Event;
use Aimeos\Cms\Events\Publishing;
use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Query\PageQuery;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\Resource\Support\Langs;
use Aimeos\Cms\Resource\Support\PageRows;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;


/**
 * Holds bounded shared state while publishing related CMS models.
 *
 * @phpstan-import-type Projection from Event
 */
final class Publication
{

    /**
     * Version columns loaded together with the models.
     */
    private const LATEST_COLUMNS = [
        'id',
        'tenant_id',
        'versionable_id',
        'versionable_type',
        'published',
        'publish_at',
        'lang',
        'data',
        'aux',
        'editor',
        'created_at',
    ];

    /** @var array<string, Element> */
    private array $elements = [];

    /** @var array<class-string<Base>, array<string, Base>> Models by version key, pages per variant */
    private array $models = [];

    /** @var array<class-string<Base>, array<string, Projection>> */
    private array $projected = [];

    private PublishReferences $references;

    /** @var array<class-string<Base>, array<string, bool>> Whether the models were new and unused by published content */
    private array $unreferenced = [];

    /** @var array<string, string> IDs of the version owners whose latest version is published, by version ID */
    private array $owners = [];

    /** @var array<string, Version> */
    private array $versions = [];



    /**
     * Initializes the publication state.
     *
     * @param string|null $editor Name of the editor for scheduled versions and the Publishing events, NULL to dispatch none
     */
    public function __construct( private readonly ?string $editor = null )
    {
        $this->references = new PublishReferences();
    }


    /**
     * Prepares and applies a version and records its publication effects.
     */
    public function apply( Base $model, Version $version ) : void
    {
        // versions inserted as published still need to be applied to their models
        if( $version->published && !$version->publishing ) {
            return;
        }

        // a failed publication can only roll back the version inserted as published within its transaction
        if( $version->publishing && !$version->getConnection()->transactionLevel() ) {
            throw new \LogicException( 'CMS version inserted as published must be published within a transaction.' );
        }

        $this->prepare( collect( [$version] ) );
        $this->applyAll( [[$model, $version]] );
        $this->publishVersions();
    }


    /**
     * Dispatches accumulated search updates and publication events.
     */
    public function flush( ?string $editor = null ) : void
    {
        // Pages show the published content of shared elements and files
        Invalidation::refs( $this->referenced( Element::class ), $this->referenced( File::class ) );

        // translations whose source changed need an update, new pages have no translations yet
        $pages = array_diff_key( $this->models[PageView::class] ?? [], array_filter( $this->unreferenced[PageView::class] ?? [] ) );
        Sync::markStale( PageRows::views( $pages ) );

        $steps = [];

        // only the published variants of pages change
        foreach( $this->models as $model => $items ) {
            $steps[] = fn() => Scout::index( $model, array_map( fn( Base $item ) => (string) $item->getScoutKey(), array_values( $items ) ), keys: true );
        }

        foreach( $this->models as $model => $items )
        {
            $projected = $this->projected[$model] ?? [];
            $steps[] = fn() => Base::announceMany( collect( array_values( $items ) ), Action::Published, $editor ?? '', [
                'published' => true,
                'publish_at' => null,
            ], projected: $projected );
        }

        $this->elements = [];
        $this->models = [];
        $this->projected = [];
        $this->unreferenced = [];

        $error = null;

        // the items are live already, so an error, e.g. of a listener, must not skip the other types
        foreach( $steps as $step )
        {
            try {
                $step();
            } catch( \Throwable $e ) {
                $error ? report( $e ) : $error = $e;
            }
        }

        if( $error ) {
            throw $error;
        }
    }


    /**
     * Merges successfully committed publication effects.
     */
    public function merge( self $publication ) : void
    {
        foreach( $publication->models as $model => $items ) {
            $this->models[$model] = ( $this->models[$model] ?? [] ) + $items;
        }

        foreach( $publication->projected as $model => $items ) {
            $this->projected[$model] = ( $this->projected[$model] ?? [] ) + $items;
        }

        foreach( $publication->unreferenced as $model => $items )
        {
            foreach( $items as $id => $flag ) {
                $this->unreferenced[$model][$id] = $flag && ( $this->unreferenced[$model][$id] ?? true );
            }
        }
    }


    /**
     * Publishes one model using a self-contained publication context.
     */
    public function one( Base $model, Version $version ) : void
    {
        if( !$version->exists
            || (string) $version->versionable_id !== (string) $model->getVersionKey()
            || (string) $version->versionable_type !== (string) $model->getMorphClass()
        ) {
            throw new \LogicException( 'CMS version does not belong to the model.' );
        }

        if( $version->published && !$version->publishing ) {
            return;
        }

        File::locked( fn() =>
            Scout::mute( Version::TYPES, function() use ( $model, $version ) {
                $this->apply( $model, $version );
            } ),
        );

        $this->flush( (string) $version->editor );
    }


    /**
     * Prepares and publishes dependencies for a bounded root-version chunk.
     *
     * @param Collection<int, Version> $versions
     */
    public function prepare( Collection $versions, ?Authenticatable $user = null ) : void
    {
        $this->elements = [];

        $refs = $this->references;
        $refs->reset();
        $owners = $refs->load( $versions );

        $refs->filter( $owners, 'files', $this->publishFiles( $refs->related( $owners, 'files' ), $user ) );
        $refs->filter( $owners, 'elements', $this->publishElements( $refs->related( $owners, 'elements' ), $user ) );
        $refs->sync( $owners );
    }


    /**
     * Publishes or schedules the latest versions of the given models.
     *
     * @template T of Base
     * @param class-string<T> $model
     * @param array<string> $ids
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param string|null $at Publication date or null to publish immediately
     * @param string|null $lang Language of the page variants or null for the source variants
     * @return Collection<int, T>
     * @internal Use the publish() and publishMany() methods of the resource classes instead
     */
    public static function publish( string $model, array $ids, ?Authenticatable $user = null, ?string $at = null,
        ?string $lang = null ) : Collection
    {
        Validation::publishAt( $at );

        if( !in_array( $model, Version::TYPES, true ) ) {
            throw new \InvalidArgumentException( 'Invalid CMS model: ' . $model );
        }

        Permission::check( $model::PERM . ':publish', $user );
        Permission::checkLang( $lang, $user, $lang !== null );

        $ids = $model::bulkIds( $ids );
        $editor = Utils::editor( $user );
        $publication = new self( $editor );

        $publish = fn() => DB::transaction( function() use ( $at, $ids, $lang, $model, $publication, $user ) {
            $items = $pending = collect();

            foreach( array_chunk( $ids, Base::CHUNK ) as $chunk )
            {
                $loaded = self::items( $model, $chunk, (bool) $at, $lang );

                // checked before publishing the chunk, publication is all or nothing
                Langs::authorize( $loaded, $user );

                $pending = $pending->concat( $publication->publishItems( $loaded, $user, $at ) );
                $items = $items->concat( $loaded );
            }

            return [$items, $pending];
        } );

        [$items, $pending] = File::locked( fn() => $at ? $publish() : Scout::mute( Version::TYPES, $publish ) );

        if( !$at ) {
            $publication->flush( $editor );
        } else {
            Base::announceMany( $pending, Action::Published, $editor, [
                'published' => false,
                'publish_at' => $at,
            ] );
        }

        /** @var Collection<int, T> $items */
        return $items;
    }


    /**
     * Dispatches the Publishing events for the versions which are about to be published or scheduled.
     *
     * @param array<int, array{Base, Version}> $items
     * @param string|null $at Publication date or null to publish immediately
     */
    private function announce( array $items, ?string $at = null ) : void
    {
        if( $this->editor === null ) {
            return;
        }

        // page variants share the page ID, so each event contains the variants of one language only
        foreach( collect( $items )->groupBy( fn( array $item ) => (string) $item[0]->eventLang() ) as $lang => $group )
        {
            $versions = $group->mapWithKeys( fn( array $item ) => [(string) $item[0]->id => (string) $item[1]->id] )->all();
            Publishing::announce( $group->map( fn( array $item ) => $item[0] ), $this->editor, (string) $lang ?: null, $versions, $at );
        }
    }


    /**
     * Applies and persists a prepared model/version batch with set-based writes.
     *
     * @param array<int, array{Base, Version}> $items
     */
    private function applyAll( array $items ) : void
    {
        $groups = [];
        $langs = [];
        $paths = [];
        $sources = [];
        $synced = [];

        // listeners can reject publishing the versions
        $this->announce( $items );

        foreach( $items as [$model, $version] )
        {
            // the previous URL of a page is invalidated if it changed
            if( $model instanceof PageView ) {
                $paths[(string) $model->domain][] = (string) $model->path;
            }

            $model->stage( $version );
            $columns = array_keys( $model->getDirty() );

            if( $model instanceof PageView && array_intersect( ['lang', 'status'], $columns ) )
            {
                $synced[] = (string) $model->id;

                if( in_array( 'lang', $columns, true ) )
                {
                    // the source language follows the language of the source variant
                    if( $model->getRawOriginal( 'lang' ) === $model->getRawOriginal( 'source' ) ) {
                        $sources[(string) $model->lang][] = $model;
                    }

                    // the other variants are listed for the languages of the old and new fallback chains
                    $langs[(string) $model->id][] = (string) $model->getRawOriginal( 'lang' );
                    $langs[(string) $model->id][] = (string) $model->lang;
                }
            }

            if( $update = self::dirtyRow( $model, $columns ) )
            {
                [$table, $cols, $row] = $update;
                $key = $model::class . '|' . implode( '|', $cols );

                $groups[$key]['table'] = $table;
                $groups[$key]['columns'] = $cols;
                $groups[$key]['rows'][] = $row;
            }

            $version->published = true;
            $this->versions[(string) $version->id] = $version;

            // versions inserted as published for new items have no older ones
            if( (string) $model->latest_id === (string) $version->id && !( $version->publishing && $version->unreferenced ) ) {
                $this->owners[(string) $version->id] = (string) $version->versionable_id;
            }

            $this->track( $model, $version );

            // current route of the page
            if( $model instanceof PageView ) {
                $paths[(string) $model->domain][] = (string) $model->path;
            }
        }

        Invalidation::routes( $paths );

        foreach( $groups as $group ) {
            DB::updateRows( $group['table'], $group['rows'], $group['columns'] );
        }

        PageLangs::sync( $synced );

        foreach( $sources as $lang => $pages )
        {
            foreach( array_chunk( $pages, DB::IN_SIZE ) as $chunk ) {
                Page::withTrashed()->whereKey( array_column( $chunk, 'id' ) )->toBase()->update( ['source' => $lang] );
            }

            foreach( $pages as $page ) {
                $page->setAttribute( 'source', $lang );
            }
        }

        if( $langs ) {
            Scout::variants( array_map( strval( ... ), array_keys( $langs ) ), array_unique( array_merge( ...array_values( $langs ) ) ) );
        }

        foreach( $items as [$model, $_] ) {
            $model->syncChanges()->syncOriginal();
        }
    }


    /**
     * Returns the update row for the dirty columns of a staged model.
     *
     * @param array<string> $columns Dirty columns
     * @return array{0: string, 1: array<string>, 2: array<string, mixed>}|null Table, columns and row or NULL if unchanged
     */
    private static function dirtyRow( Base $model, array $columns ) : ?array
    {
        if( !$columns ) {
            return null;
        }

        if( $model->usesTimestamps() && ( $updated = $model->getUpdatedAtColumn() ) !== null )
        {
            $model->setUpdatedAt( $model->freshTimestamp() );
            $columns[] = $updated;
        }

        $columns = array_unique( $columns );
        sort( $columns, SORT_STRING );

        $attributes = $model->getAttributes();
        $row = ['id' => (string) $model->id];

        foreach( $columns as $column ) {
            $row[$column] = $attributes[$column] ?? null;
        }

        return $model->publishedRow( $row, $columns );
    }


    /**
     * Verifies publication rights for all dependencies without changing them.
     *
     * @param Collection<int, Version> $versions
     */
    private function authorize( Collection $versions, Authenticatable $user ) : void
    {
        $canElements = Permission::can( 'element:publish', $user );
        $canFiles = Permission::can( 'file:publish', $user );
        $restricted = Permission::langs( $user ) !== null;

        if( $canElements && $canFiles && !$restricted ) {
            return;
        }

        $this->references->reset();
        $owners = $this->references->load( $versions );
        $elements = $this->references->related( $owners, 'elements' );
        $files = $this->references->related( $owners, 'files' );

        if( ( $elements && ( !$canElements || !$canFiles ) )
            || ( $files && !$canFiles ) ) {
            throw new PermissionException( __( 'Insufficient permissions' ) );
        }

        // the drafts of the dependencies must be in the writable languages too, including the files of elements
        if( $restricted )
        {
            $owners = $this->references->load( $this->authorizeDrafts( Element::class, $elements, $user ) );
            $this->authorizeDrafts( File::class, [...$files, ...$this->references->related( $owners, 'files' )], $user );
        }
    }


    /**
     * Checks the languages of the items with unpublished latest versions and returns these versions.
     *
     * @param class-string<Element>|class-string<File> $model Model class of the items
     * @param array<string> $ids Item IDs
     * @param Authenticatable $user Authenticated user
     * @return Collection<int, Version> Unpublished latest versions
     * @throws PermissionException If the language of an item with an unpublished version isn't writable
     */
    private function authorizeDrafts( string $model, array $ids, Authenticatable $user ) : Collection
    {
        $versions = collect();

        foreach( self::unpublished( $model, $ids, true ) as [, $pending] )
        {
            Langs::authorize( array_column( $pending, 0 ), $user );
            $versions = $versions->concat( array_column( $pending, 1 ) );
        }

        return $versions;
    }


    /**
     * Loads models and their latest versions in one portable joined query.
     *
     * @param class-string<Base> $model
     * @param array<string> $ids
     * @param string|null $lang Language of the page variants or null for the source variants
     * @return Collection<int, Base>
     */
    private static function items( string $model, array $ids, bool $compact = false, ?string $lang = null ) : Collection
    {
        $instance = new $model();
        $table = $instance->getTable();
        $query = $instance->newQuery();

        if( $lang !== null && $query instanceof PageQuery ) {
            $query->language( $lang );
        }

        $columns = ["{$table}.id", "{$table}.latest_id", "{$table}.lang"];

        // scheduled page variants are reindexed by their search key
        if( $instance instanceof PageView ) {
            $columns[] = "{$table}.variant_id";
        }

        $query->select( $compact ? $columns : ["{$table}.*"] )
            ->leftJoin( 'cms_versions AS cms_latest', function( $join ) use ( $table ) {
                $join->on( "{$table}.latest_id", '=', 'cms_latest.id' )
                    ->where( 'cms_latest.tenant_id', Tenancy::value() );
            } )
            ->whereIn( "{$table}.id", $ids );

        foreach( self::LATEST_COLUMNS as $column ) {
            $query->addSelect( "cms_latest.{$column} AS pub_{$column}" );
        }

        if( !$compact && $instance instanceof PageView ) {
            $query->withCount( 'access' );
        }

        $query->addSelect( PublishReferences::projections( $instance, $compact, 'cms_latest.id' ) );

        $items = $query->get();

        foreach( $items as $item ) {
            $item->setRelation( 'latest', self::latest( $item ) );
        }

        return $items;
    }


    /**
     * Moves the joined latest version columns of the item into a version model.
     *
     * @return Version|null Latest version or NULL if the item has none
     */
    private static function latest( Base $item ) : ?Version
    {
        $attributes = [];

        foreach( self::LATEST_COLUMNS as $column )
        {
            $attributes[$column] = $item->getAttribute( "pub_{$column}" );
            $item->offsetUnset( "pub_{$column}" );
        }

        if( $attributes['id'] === null ) {
            return null;
        }

        $version = ( new Version() )->newFromBuilder( $attributes, $item->getConnectionName() );

        foreach( PublishReferences::FLAGS as $name )
        {
            $attribute = "pub_{$name}";

            if( array_key_exists( $attribute, $item->getAttributes() ) )
            {
                $version->setAttribute( $name, $item->getAttribute( $attribute ) );
                $item->offsetUnset( $attribute );
            }
        }

        return $version;
    }


    /**
     * Publishes referenced elements and their file dependencies in bounded chunks.
     *
     * @param array<string> $ids
     * @return array<string, Element> Existing elements by ID
     */
    private function publishElements( array $ids, ?Authenticatable $user = null ) : array
    {
        $existing = $this->publishRelated( Element::class, $ids, $user, function( array $items ) use ( $user ) {

            $refs = $this->references;
            $owners = $refs->load( collect( array_column( $items, 1 ) ) );
            $refs->filter( $owners, 'files', $this->publishFiles( $refs->related( $owners, 'files' ), $user ) );
            $refs->sync( $owners );
            $this->applyAll( $items );
            $refs->forget( $owners );
        } );

        $this->elements = array_replace( $this->elements, $existing );
        return $existing;
    }


    /**
     * Publishes referenced files in bounded, deduplicated chunks.
     *
     * @param array<string> $ids
     * @return array<string, File> Existing files by ID
     */
    private function publishFiles( array $ids, ?Authenticatable $user = null ) : array
    {
        return $this->publishRelated( File::class, $ids, $user, fn( array $items ) => $this->applyAll( $items ) );
    }


    /**
     * Publishes the unpublished latest versions of the referenced items in bounded, deduplicated chunks.
     *
     * @template T of Element|File
     * @param class-string<T> $model Model class of the items
     * @param array<string> $ids
     * @param \Closure(array<int, array{T, Version}>) : void $apply Applies the unpublished items of a chunk
     * @return array<string, T> Existing items by ID
     */
    private function publishRelated( string $model, array $ids, ?Authenticatable $user, \Closure $apply ) : array
    {
        $existing = [];

        foreach( self::unpublished( $model, $ids ) as [$loaded, $items] )
        {
            $existing += $loaded->keyBy( fn( $item ) => (string) $item->id )->all();

            // calls without user passed the entry check inside Permission::system() or are model calls like Base::publish()
            if( $user )
            {
                Langs::authorize( array_column( $items, 0 ), $user );
                Permission::check( $model::PERM . ':publish', $user, (bool) $items );
            }

            $apply( $items );
        }

        return $existing;
    }


    /**
     * Loads the items in bounded, deduplicated chunks with their latest versions.
     *
     * @template T of Element|File
     * @param class-string<T> $model Model class of the items
     * @param array<string> $ids Item IDs
     * @param bool $compact TRUE to load only the columns required for checks
     * @return \Generator<int, array{Collection<int, T>, array<int, array{T, Version}>}> Loaded items and the items with unpublished latest versions per chunk
     */
    private static function unpublished( string $model, array $ids, bool $compact = false ) : \Generator
    {
        foreach( array_chunk( array_values( array_unique( $ids ) ), Base::CHUNK ) as $chunk )
        {
            $loaded = self::items( $model, $chunk, $compact )->whereInstanceOf( $model );
            $items = [];

            foreach( $loaded as $item )
            {
                if( ( $version = $item->latest ) && !$version->published ) {
                    $items[] = [$item, $version];
                }
            }

            yield [$loaded, $items];
        }
    }


    /**
     * Publishes or schedules the unpublished latest versions of the loaded items.
     *
     * @param Collection<int, Base> $items Items with the "latest" relation loaded
     * @param Authenticatable|null $user Authenticated user or NULL for system calls
     * @param string|null $at Date/time to publish at or NULL to publish immediately
     * @return Collection<int, Base> Items whose latest versions were unpublished
     */
    private function publishItems( Collection $items, ?Authenticatable $user, ?string $at ) : Collection
    {
        $unpublished = $items->filter( fn( Base $item ) => $item->latest && !$item->latest->published )->values();

        if( $unpublished->isEmpty() ) {
            return $unpublished;
        }

        $versions = $unpublished->pluck( 'latest' );
        $list = $unpublished->map( fn( Base $item ) => [
            $item, $item->latest ?? throw new \LogicException( 'Unpublished model has no latest version.' )
        ] )->all();

        if( $at )
        {
            if( $user ) {
                $this->authorize( $versions, $user );
            }

            // listeners can reject scheduling the versions
            $this->announce( $list, $at );
            $this->schedule( $unpublished, $at );
            return $unpublished;
        }

        $this->prepare( $versions, $user );
        $this->applyAll( $list );
        $this->publishVersions();

        return $unpublished;
    }


    /**
     * Marks all versions prepared in the current root chunk as published.
     *
     * Older versions which are due but couldn't be published, e.g. because a listener rejected them, are marked too.
     * Otherwise, the next run of the scheduler would replace the newer content by them.
     */
    private function publishVersions() : void
    {
        // versions inserted as published are already stored that way, only the older ones of their items must be marked
        $ids = array_keys( array_filter( $this->versions, fn( Version $version ) => !$version->publishing ) + $this->owners );

        foreach( array_chunk( $ids, DB::IN_SIZE ) as $chunk )
        {
            $items = array_map( fn( string $id ) => (string) $this->versions[$id]->versionable_id, $chunk );
            $owners = array_values( array_intersect_key( $this->owners, array_flip( $chunk ) ) );

            // limited to the versions of the items because databases can't use the index for alternatives only
            Version::whereIn( 'versionable_id', $items )
                ->where( fn( $query ) => $query->whereIn( 'id', $chunk )
                    ->orWhere( fn( $query ) => $query->due( now() )->whereIn( 'versionable_id', $owners ) ) )
                ->update( ['published' => true] );
        }

        foreach( $this->versions as $version )
        {
            $version->publishing = false;
            $version->syncChanges()->syncOriginal();
        }

        $this->owners = [];
        $this->versions = [];
    }


    /**
     * Schedules the loaded latest versions with one set-based update.
     *
     * @param Collection<int, covariant Base> $items
     */
    private function schedule( Collection $items, string $at ) : void
    {
        $rows = [];
        $keys = [];
        $versions = [];

        // only unpublished latest versions are passed by publishItems()
        foreach( $items as $item )
        {
            /** @var Version $version */
            $version = $item->latest;
            $data = $version->data;
            $data->scheduled = 1;
            $version->data = $data;
            $version->publish_at = $at;
            $version->editor = (string) $this->editor;

            $attributes = $version->getAttributes();
            $rows[] = [
                'id' => $version->id,
                'data' => $attributes['data'],
                'editor' => $attributes['editor'],
                'publish_at' => $attributes['publish_at'],
            ];
            $versions[] = $version;
            $keys[$item::class][] = (string) $item->getScoutKey();
        }

        DB::updateRows( ( new Version() )->getTable(), $rows, ['data', 'editor', 'publish_at'] );

        foreach( $versions as $version ) {
            $version->syncChanges()->syncOriginal();
        }

        // the search index contains the scheduled state of the drafts
        foreach( $keys as $model => $list ) {
            Scout::index( $model, $list, keys: true );
        }
    }


    /**
     * Returns the IDs of the published models of the given class which may be used by published content.
     *
     * @param class-string<Base> $model Model class
     * @return array<string> Model IDs
     */
    private function referenced( string $model ) : array
    {
        $ids = [];

        foreach( array_keys( $this->models[$model] ?? [] ) as $id )
        {
            // new models can't be used by published content yet
            if( !( $this->unreferenced[$model][$id] ?? false ) ) {
                $ids[] = (string) $id;
            }
        }

        return $ids;
    }


    /**
     * Retains a changed model and fills relations already resolved during publication.
     */
    private function track( Base $model, Version $version ) : void
    {
        // pages are published per variant, several variants of a page can be published together
        $id = (string) ( $model->getVersionKey() ?? $model->id );
        $versionId = (string) $version->id;
        $projection = ['version_id' => $versionId];

        if( $model instanceof PageView )
        {
            $projection += $model->route( $version ) + ['lang' => (string) ( $version->data->lang ?? $model->lang )];

            $elements = array_map( fn( $elementId ) => $this->elements[$elementId] ?? null, $this->references->elements( $versionId ) );
            $items = ( new Element() )->newCollection( array_values( array_filter( $elements ) ) );
            $model->setRelation( 'elements', $items );
            $version->setRelation( 'elements', $items );
        }

        $this->models[$model::class][$id] = $model;
        $this->projected[$model::class][$id] = $projection;
        $this->unreferenced[$model::class][$id] = $version->unreferenced && ( $this->unreferenced[$model::class][$id] ?? true );
    }
}
