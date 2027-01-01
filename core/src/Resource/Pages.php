<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Resource;

use Aimeos\Cms\Action;
use Aimeos\Cms\Database\PageViewSchema;
use Aimeos\Cms\DB;
use Aimeos\Cms\Exceptions\InvalidInputException;
use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Publication;
use Aimeos\Cms\Resource\Support\Items;
use Aimeos\Cms\Resource\Support\Langs;
use Aimeos\Cms\Resource\Support\PageCopy;
use Aimeos\Cms\Resource\Support\PageEdits;
use Aimeos\Cms\Resource\Support\PageRows;
use Aimeos\Cms\Resource\Support\Refs;
use Aimeos\Cms\Scout;
use Aimeos\Cms\Utils;
use Aimeos\Cms\Validation;
use Aimeos\Nestedset\NestedSet;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Aimeos\Cms\Events\Dropping;
use Aimeos\Cms\Events\Purged;
use Aimeos\Cms\Events\Purging;
use Aimeos\Cms\Events\Restoring;
use Aimeos\Cms\Invalidation;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;


/**
 * Operations on pages including their position in the page tree.
 *
 * Each method checks the permission of its action for the passed user, e.g. "page:save" for
 * save(), and throws a PermissionException if it's missing. Without user (NULL), the call is
 * anonymous and throws too unless it runs inside Permission::system(), e.g. in commands or jobs.
 *
 * Use it via the Aimeos\Cms\Facades\Pages facade, which resolves the instance from the container.
 * Applications can replace it by a subclass overriding the public or protected methods, e.g. with
 * `$this->app->singleton( \Aimeos\Cms\Resource\Pages::class, MyPages::class )` in their service provider.
 *
 * The public methods work with the read-only PageView models, the internal helpers
 * write their values to the Page and PageVariant models and keep the page views in
 * sync with the stored values.
 *
 * @phpstan-type PageInput array{lang?: string|null, domain?: string|null, path?: string|null, to?: string|null, name?: string|null, title?: string|null, type?: string|null, theme?: string|null, tag?: string|null, cache?: int|string|null, status?: int|string|null, content?: array<int, array<string, mixed>>|null, meta?: array<string, mixed>|object|null, config?: array<string, mixed>|object|null, ...}
 */
class Pages
{
    /**
     * Creates a new page with version and attached relations.
     *
     * Files and elements attached to the page are derived from the content, meta and config data.
     * A missing path is generated from the title and a missing domain, theme or type is inherited
     * from the latest version of the parent page.
     *
     * @param PageInput $input Page fields (content/meta/config go into version aux), "lang" defaults to the app locale
     * @param Authenticatable|null $user Authenticated user for permission-based validation and editor tracking
     * @param string|null $ref Sibling page ID to insert before
     * @param string|null $parent Parent page ID to append to
     * @param bool $sections TRUE to build the content elements and move the ones without valid group into
     *  the first section of the (inherited) page type, see Validation::content()
     * @return PageView
     * @throws InvalidInputException If the input is invalid
     */
    public function add( array $input, ?Authenticatable $user = null, ?string $ref = null, ?string $parent = null, bool $sections = false ) : PageView
    {
        Permission::check( 'page:add', $user );

        $input['lang'] = ( $input['lang'] ?? null ) ?: Utils::defaultLocale();
        [$input, $domain] = $this->defaults( $input, $ref, $parent, $user );

        if( $sections ) {
            $input['content'] = Validation::content( $input['content'] ?? [], $input['type'] ?? null );
        }

        $input = Validation::page( $input, $user );
        $editor = Utils::editor( $user );

        Permission::checkLang( (string) $input['lang'], $user );
        $input = Langs::domain( $input, $user, $domain );

        return DB::lockedTransaction( function() use ( $input, $editor, $ref, $parent, $user ) {

            $aux = [
                'content' => $input['content'] ?? [],
                'meta' => $input['meta'] ?? [],
                'config' => $input['config'] ?? [],
            ];
            Refs::checkPage( $aux, $user );
            $refs = Refs::page( $aux );

            $page = new PageView();
            $page->setUniqueIds();
            $page->fill( $input );
            $page->status = 0; // disabled until published because the live columns come from the draft
            $page->editor = $editor;

            // Inserts the page with its draft version so the draft (latest=true) row is indexed
            $page->newDraft( [
                'data' => array_diff_key( $input, $aux ),
                'lang' => $input['lang'],
                'editor' => $editor,
                'aux' => $aux,
            ], $refs );

            $this->create( $page, $ref, $parent );

            $page->files()->attach( $refs['files'] );
            $page->elements()->attach( $refs['elements'] );

            $page->announce( Action::Added, $editor );

            return $page;
        } );
    }


    /**
     * Moves a page to a new position in the tree and broadcasts the change.
     *
     * @param string $id Page UUID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param string|null $ref Sibling page ID to insert before
     * @param string|null $parent Parent page ID to append to
     * @return PageView
     * @throws ModelNotFoundException If page not found
     */
    public function move( string $id, ?Authenticatable $user = null, ?string $ref = null, ?string $parent = null ) : PageView
    {
        Permission::check( 'page:move', $user );

        $editor = Utils::editor( $user );

        $page = DB::lockedTransaction( function() use ( $id, $ref, $parent, $editor ) {

            $page = PageView::withTrashed()->findOrFail( $id );

            PageView::withoutSyncingToSearch( function() use ( $page, $ref, $parent, $editor ) {
                $node = $page->toPage();
                $this->position( $node, $ref, $parent );
                $page->synced( $node );
                PageRows::save( $page, ['editor' => $editor] );
            } );

            return $page;
        } );

        Invalidation::tree();

        $page->announce( Action::Moved, $editor );
        return $page;
    }


    /**
     * Updates the source variant of an existing page with a new version.
     *
     * Use Variants::save() to update the variant of another language.
     *
     * @param string $id Page UUID
     * @param PageInput $input Changed fields (merged with latest version), "source" changes the source language
     * @param Authenticatable|null $user Authenticated user for permission-based validation and editor tracking
     * @param string|null $latestId Version ID the editor was working on (for conflict detection)
     * @return PageView
     * @throws InvalidInputException If the input is invalid
     * @throws ModelNotFoundException If the page or the variant of the new source language in $input['source'] isn't found
     */
    public function save( string $id, array $input, ?Authenticatable $user = null, ?string $latestId = null ) : PageView
    {
        return PageEdits::save( $id, $input, $user, $latestId, null );
    }


    /**
     * Applies the same partial input to the source variants of multiple pages, optionally including all sub-pages.
     *
     * Use Variants::bulk() to update the variants of another language.
     *
     * @param array<string> $ids Page IDs to update
     * @param PageInput $input Partial page input applied to every page
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param bool $descendants TRUE to also update all sub-pages of the given pages
     * @return BulkResult
     */
    public function bulk( array $ids, array $input, ?Authenticatable $user = null, bool $descendants = false ) : BulkResult
    {
        return PageEdits::bulk( $ids, $input, $user, $descendants, null );
    }


    /**
     * Copies a page and its sub-pages with all language variants.
     *
     * The latest version of each variant becomes the first version of its copy, element IDs
     * and hashes stay unchanged. Colliding paths get the language code appended. The access
     * restrictions are copied too, so restricted pages don't become public by copying them.
     *
     * @param string $id Page UUID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param string|null $ref Sibling page ID to insert before
     * @param string|null $parent Parent page ID to append to
     * @return PageView Copy of the page in its source language
     */
    public function copy( string $id, ?Authenticatable $user = null, ?string $ref = null, ?string $parent = null ) : PageView
    {
        Permission::check( 'page:add', $user );

        $editor = Utils::editor( $user );

        // the copies are mostly inserted in bulk, so all of them are indexed once after the transaction including their access rules
        // the lock is released after copying, its lifetime only protects large subtrees until then
        [$copy, $ids] = Scout::mute( [PageView::class], fn() => DB::lockedTransaction(
            fn() => ( new PageCopy( $this->create( ... ), $editor ) )->tree( $id, $ref, $parent ), 300
        ) );

        Scout::index( PageView::class, $ids );

        return $copy;
    }

    /**
     * Publishes or schedules the latest version of the source variant of the page.
     *
     * Use Variants::publish() to publish the variant of another language.
     *
     * @param string $id Page ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param string|null $at Publication date or NULL to publish immediately
     * @return PageView Published page
     * @throws ModelNotFoundException If the page doesn't exist
     */
    public function publish( string $id, ?Authenticatable $user = null, ?string $at = null ) : PageView
    {
        return Items::one( PageView::class, $this->publishMany( [$id], $user, $at ), $id );
    }


    /**
     * Publishes or schedules the latest versions of the source variants of the pages.
     *
     * Use Variants::publishMany() to publish the variants of another language.
     *
     * @param array<string> $ids Page IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param string|null $at Publication date or NULL to publish immediately
     * @return Collection<int, PageView> Published pages
     */
    public function publishMany( array $ids, ?Authenticatable $user = null, ?string $at = null ) : Collection
    {
        return Publication::publish( PageView::class, $ids, $user, $at );
    }


    /**
     * Moves the page including its sub-pages to the trash.
     *
     * @param string $id Page ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @return PageView Trashed page
     * @throws ModelNotFoundException If the page doesn't exist
     */
    public function drop( string $id, ?Authenticatable $user = null ) : PageView
    {
        return Items::one( PageView::class, $this->dropMany( [$id], $user ), $id );
    }


    /**
     * Permanently deletes the page including its sub-pages.
     *
     * @param string $id Page ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @return PageView Deleted page
     * @throws ModelNotFoundException If the page doesn't exist
     */
    public function purge( string $id, ?Authenticatable $user = null ) : PageView
    {
        return Items::one( PageView::class, $this->purgeMany( [$id], $user ), $id );
    }


    /**
     * Restores the trashed page including its sub-pages.
     *
     * @param string $id Page ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @return PageView Restored page
     * @throws ModelNotFoundException If the page doesn't exist
     */
    public function restore( string $id, ?Authenticatable $user = null ) : PageView
    {
        return Items::one( PageView::class, $this->restoreMany( [$id], $user ), $id );
    }


    /**
     * Moves pages including their sub-pages to the trash.
     *
     * @param array<string> $ids Page IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param array<string> $fields Requested response fields
     * @return Collection<int, PageView> Trashed pages
     */
    public function dropMany( array $ids, ?Authenticatable $user = null, array $fields = [] ) : Collection
    {
        Permission::check( 'page:drop', $user );

        $ids = PageView::bulkIds( $ids );
        $editor = Utils::editor( $user );

        // dropping only marks the subtrees as deleted, so no tree lock is required
        [$items, $pages, $variants, $routes] = $this->lockPages( fn() => DB::transaction( function() use ( $ids, $editor, $fields ) {
            if( ( $items = $this->findPages( $ids, $fields ) )->isEmpty() ) {
                return [$items, [], [], []];
            }

            // listeners can reject trashing the pages, subpages restored since their page was trashed are trashed again
            $trashed = $items->whereNotNull( 'deleted_at' )->modelKeys();
            $partly = $trashed ? Page::partlyTrashed( $trashed ) : [];
            Dropping::announce( $items->filter( fn( PageView $item ) => !$item->deleted_at || in_array( (string) $item->id, $partly, true ) ), $editor );

            [$pages, $variants, $routes] = $this->subtreeVariants( $items );
            $at = ( new Page() )->freshTimestamp();

            Page::trashSubtrees( $items, $at );

            foreach( $items as $item ) {
                $item->forceFill( ['deleted_at' => $at] )->syncOriginalAttribute( 'deleted_at' );
                $item->editor = $editor;
            }

            return [$items, $pages, $variants, $routes];
        } ) );

        Invalidation::routes( $routes );
        PageView::announceMany( $items, Action::Dropped, $editor, ['deleted_at' => (string) $items->first()?->deleted_at] );

        // the CMS search ignores trashed pages, external search engines keep them if soft deletes are enabled
        if( Scout::usesExternalSearch() )
        {
            if( Scout::keepsTrashed() ) {
                Scout::index( PageView::class, $pages );
            } else {
                Scout::unindex( PageView::class, $variants );
            }
        }

        return $items;
    }


    /**
     * Permanently deletes pages including their sub-pages.
     *
     * @param array<string> $ids Page IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param array<string> $fields Requested response fields
     * @return Collection<int, PageView> Deleted pages
     */
    public function purgeMany( array $ids, ?Authenticatable $user = null, array $fields = [] ) : Collection
    {
        Permission::check( 'page:purge', $user );

        $ids = PageView::bulkIds( $ids );
        $editor = Utils::editor( $user );

        [$items, $variants, $routes] = $this->lockPages( fn() => DB::lockedTransaction( function() use ( $ids, $editor, $fields ) {
            if( ( $items = $this->findPages( $ids, $fields ) )->isEmpty() ) {
                return [$items, [], []];
            }

            // listeners can reject deleting the pages
            Purging::announce( $items, $editor );

            [, $variants, $routes] = $this->subtreeVariants( $items );

            // The versions are removed together with the page variants, the route is in data but not the content in aux
            if( Base::announces( Purged::class ) ) {
                $items->load( ['latest' => fn( $query ) => $query->select( [...Version::SELECT_COLUMNS, 'publish_at', 'created_at'] )] );
            }

            // the variants are removed by the foreign key when their pages are purged, the versions aren't
            Version::purgeMany( PageVariant::class, $variants );
            Page::purge( $items );

            foreach( $items as $item ) {
                $item->exists = false;
            }

            return [$items, $variants, $routes];
        } ) );

        Invalidation::routes( $routes );
        PageView::announceMany( $items, Action::Purged, $editor );

        // pages are indexed per variant
        Scout::unindex( PageView::class, $variants );

        return $items;
    }


    /**
     * Restores trashed pages including their sub-pages.
     *
     * @param array<string> $ids Page IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param array<string> $fields Requested response fields
     * @return Collection<int, PageView> Restored pages
     */
    public function restoreMany( array $ids, ?Authenticatable $user = null, array $fields = [] ) : Collection
    {
        Permission::check( 'page:keep', $user );

        $ids = PageView::bulkIds( $ids );
        $editor = Utils::editor( $user );

        [$items, $pages] = $this->lockPages( fn() => DB::lockedTransaction( function() use ( $ids, $editor, $fields ) {
            if( ( $items = $this->findPages( $ids, $fields ) )->isEmpty() ) {
                return [$items, []];
            }

            // listeners can reject restoring the pages
            Restoring::announce( $items->whereNotNull( 'deleted_at' ), $editor );

            $pages = Scout::usesExternalSearch() ? $this->subtreeVariants( $items )[0] : array_map( strval( ... ), $items->modelKeys() );
            $at = ( new Page() )->freshTimestamp();

            Page::restoreSubtrees( $items, $at );

            foreach( $items as $item )
            {
                $item->forceFill( ['deleted_at' => null] )->syncOriginalAttribute( 'deleted_at' );
                PageRows::save( $item, ['editor' => $editor] );
            }

            return [$items, $pages];
        } ) );

        PageView::announceMany( $items, Action::Restored, $editor, ['deleted_at' => null] );

        // all variants of the restored pages change
        Scout::index( PageView::class, $pages );

        return $items;
    }


    /**
     * Inserts the new page and its variant into the page tree.
     *
     * @param PageView $page New page with the values of the variant
     * @param string|null $ref Sibling page ID to insert before
     * @param string|null $parent Parent page ID to append to, as root page if both are NULL
     * @return Page Inserted page
     */
    protected function create( PageView $page, ?string $ref, ?string $parent ) : Page
    {
        $page->setUniqueIds();

        $node = new Page( ['source' => $page->getAttribute( 'source' ) ?: (string) $page->getAttribute( 'lang' )] );
        $node->setAttribute( 'id', $page->getKey() );

        $this->position( $node, $ref, $parent );

        // saved as model to update the search index
        $variant = ( new PageVariant() )->setRawAttributes( PageRows::row( (string) $node->id, PageViewSchema::variantValues( $page->getAttributes() ), raw: true ) );
        $node->variants()->save( $variant );

        $page->syncChanges();
        $page->synced( $node, $variant )->syncOriginal();
        $page->exists = true;
        $page->wasRecentlyCreated = true;

        return $node;
    }


    /**
     * Saves the page at its new position in the page tree.
     *
     * The reference and parent pages are loaded within the locked transaction and the page tree
     * isn't changed before the page is saved, so their positions don't have to be re-read.
     *
     * @param Page $node New or existing page
     * @param string|null $ref Sibling page ID to insert before
     * @param string|null $parent Parent page ID to append to, as root page if both are NULL
     */
    protected function position( Page $node, ?string $ref, ?string $parent ) : void
    {
        $node->saveAt(
            ref: $ref !== null ? Page::withTrashed()->findOrFail( $ref ) : null,
            parent: $ref === null && $parent !== null ? Page::withTrashed()->findOrFail( $parent ) : null,
        );
    }


    /**
     * Returns the pages for a lifecycle action including the trashed ones.
     *
     * @param array<string> $ids Page IDs
     * @param array<string> $fields Requested response fields
     * @return EloquentCollection<int, PageView> Found pages
     */
    protected function findPages( array $ids, array $fields ) : EloquentCollection
    {
        /** @var EloquentCollection<int, PageView> $items */
        $items = PageView::withTrashed()->whereIn( 'id', $ids )
            ->select( $fields ? PageView::columns( $fields ) : PageView::SELECT_COLUMNS )->get();

        return $items;
    }


    /**
     * Adds the default values of a new page which are missing in the input.
     *
     * Domain, theme and type are inherited from the latest version of the parent variant in the
     * language of the new page or the source variant, e.g. to validate the content groups against
     * the sections of the inherited page type. The domain of users with restricted languages is
     * the one of the parent variant instead, see Langs::domain().
     *
     * @param PageInput $input Page input
     * @param string|null $ref Sibling page ID to insert before
     * @param string|null $parent Parent page ID to append to
     * @param Authenticatable|null $user Authenticated user
     * @return array{0: PageInput, 1: string|null} Page input including the default values and
     *  the domain of the parent variant for users with restricted languages
     */
    protected function defaults( array $input, ?string $ref, ?string $parent, ?Authenticatable $user ) : array
    {
        if( !isset( $input['path'] ) && is_string( $input['title'] ?? null ) ) {
            $input['path'] = Utils::slugify( $input['title'] );
        }

        $restricted = Permission::langs( $user ) !== null;
        $keys = $restricted ? ['theme', 'type'] : ['domain', 'theme', 'type'];
        $keys = array_filter( $keys, fn( $key ) => !isset( $input[$key] ) );
        $domain = $restricted ? '' : null;

        if( !$keys && !$restricted ) {
            return [$input, $domain];
        }

        $lang = is_string( $input['lang'] ?? null ) ? $input['lang'] : null;
        $data = null;

        foreach( $this->parents( $ref, $parent, $lang ) as $query )
        {
            // restricted users need the domain of the parent variant too
            if( $restricted && ( $page = $query->first( ['id', 'domain', 'latest_id'] ) ) )
            {
                $domain = (string) $page->domain;
                $data = $keys && $page->latest_id ? Version::whereKey( $page->latest_id )->value( 'data' ) : null;
                break;
            }

            if( !$restricted && ( $data = Version::whereIn( 'id', $query->select( 'latest_id' ) )->value( 'data' ) ) ) {
                break;
            }
        }

        foreach( $keys as $key )
        {
            if( isset( $data->{$key} ) ) {
                $input[$key] = $data->{$key};
            }
        }

        return [$input, $domain];
    }


    /**
     * Returns the queries of the parent variant of a new page, first in the given language, then the source variant.
     *
     * @param string|null $ref Sibling page ID to insert before
     * @param string|null $parent Parent page ID to append to
     * @param string|null $lang Language of the new page
     * @return list<\Aimeos\Cms\Query\PageQuery<PageView>> Queries to try in order, none for root pages
     */
    protected function parents( ?string $ref, ?string $parent, ?string $lang ) : array
    {
        if( $parent === null && $ref === null ) {
            return [];
        }

        // the parent of the sibling page is resolved in the same query
        $parents = $parent !== null ? [$parent] : PageView::withTrashed()->select( 'parent_id' )->whereKey( $ref );
        $queries = [];

        if( $lang !== null && $lang !== '' ) {
            $queries[] = PageView::withTrashed()->language( $lang )->whereIn( 'id', $parents );
        }

        $queries[] = PageView::withTrashed()->whereIn( 'id', $parents );
        return $queries;
    }


    /**
     * Executes the closure with the page lock and without search index updates.
     *
     * @template T
     * @param \Closure(): T $fcn Closure changing the pages
     * @return T Result of the closure
     */
    protected function lockPages( \Closure $fcn ) : mixed
    {
        return PageView::locked( fn() => Scout::mute( [PageView::class], $fcn ) );
    }


    /**
     * Locks and returns the variants within the subtrees of the given pages.
     *
     * The variants are locked together with their tree rows in one query without the page IDs.
     *
     * @param EloquentCollection<int, PageView> $items Pages
     * @return array{array<string>, array<string>, array<string, array<string>>}
     *  IDs of the pages and variants in the subtrees and the variant paths by domain
     */
    protected function subtreeVariants( EloquentCollection $items ) : array
    {
        $variant = new PageVariant();
        $query = Page::withTrashed();

        $lft = $query->qualifyColumn( NestedSet::LFT );
        $rows = $query->join( $variant->getTable(), $variant->qualifyColumn( 'page_id' ), '=', $query->qualifyColumn( 'id' ) )
            ->where( function( $query ) use ( $items, $lft ) {
                foreach( PageView::topmost( $items ) as $root ) {
                    $query->orWhereBetween( $lft, [$root->getAttribute( NestedSet::LFT ), $root->getAttribute( NestedSet::RGT )] );
                }
            } )
            ->orderBy( $lft )
            ->lockForUpdate()->toBase()
            ->get( $variant->qualifyColumns( ['id', 'page_id', 'domain', 'path'] ) );

        $routes = [];
        $variants = [];

        foreach( $rows as $row ) {
            $routes[(string) $row->domain][] = (string) $row->path;
            $variants[] = (string) $row->id;
        }

        $pages = $rows->pluck( 'page_id' )->map( strval( ... ) )->unique()->values()->all();

        return [$pages, $variants, $routes];
    }
}
