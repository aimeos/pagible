<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\Action;
use Aimeos\Cms\DB;
use Aimeos\Cms\Events\Dropping;
use Aimeos\Cms\Events\Purged;
use Aimeos\Cms\Events\Purging;
use Aimeos\Cms\Events\Restoring;
use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Publication;
use Aimeos\Cms\Resource\Support\Items;
use Aimeos\Cms\Resource\Support\Langs;
use Aimeos\Cms\Scout;
use Aimeos\Cms\Utils;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;


/**
 * Shared operations on elements and files, which are changed in locked chunks.
 *
 * @template T of Base
 */
trait ManagesItems
{
    /** @var int Number of items locked and changed at once */
    private const LOCK_SIZE = 100;


    /**
     * Publishes or schedules the latest version of the item.
     *
     * @param string $id Item ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param string|null $at Publication date or NULL to publish immediately
     * @return T Published item
     * @throws ModelNotFoundException If the item doesn't exist
     */
    public function publish( string $id, ?Authenticatable $user = null, ?string $at = null ) : Base
    {
        return Items::one( $this->model(), $this->publishMany( [$id], $user, $at ), $id );
    }


    /**
     * Publishes or schedules the latest versions of the items.
     *
     * @param array<string> $ids Item IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param string|null $at Publication date or NULL to publish immediately
     * @return Collection<int, T> Published items
     */
    public function publishMany( array $ids, ?Authenticatable $user = null, ?string $at = null ) : Collection
    {
        return Publication::publish( $this->model(), $ids, $user, $at );
    }


    /**
     * Moves the item to the trash.
     *
     * @param string $id Item ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @return T Trashed item
     * @throws ModelNotFoundException If the item doesn't exist
     */
    public function drop( string $id, ?Authenticatable $user = null ) : Base
    {
        return Items::one( $this->model(), $this->dropMany( [$id], $user ), $id );
    }


    /**
     * Permanently deletes the item.
     *
     * @param string $id Item ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @return T Deleted item
     * @throws ModelNotFoundException If the item doesn't exist
     */
    public function purge( string $id, ?Authenticatable $user = null ) : Base
    {
        return Items::one( $this->model(), $this->purgeMany( [$id], $user ), $id );
    }


    /**
     * Restores the trashed item.
     *
     * @param string $id Item ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @return T Restored item
     * @throws ModelNotFoundException If the item doesn't exist
     */
    public function restore( string $id, ?Authenticatable $user = null ) : Base
    {
        return Items::one( $this->model(), $this->restoreMany( [$id], $user ), $id );
    }


    /**
     * Moves items to the trash.
     *
     * @param array<string> $ids Item IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param array<string> $fields Requested response fields
     * @return Collection<int, T> Trashed items
     */
    public function dropMany( array $ids, ?Authenticatable $user = null, array $fields = [] ) : Collection
    {
        $model = $this->model();

        Permission::check( $model::PERM . ':drop', $user );

        $ids = $model::bulkIds( $ids );
        $editor = Utils::editor( $user );

        $items = $this->change( $ids, $user, function( $items ) use ( $editor, $model ) {
            // listeners can reject trashing the items
            Dropping::announce( $items->whereNull( 'deleted_at' ), $editor );
            // dispatched after commit
            $this->invalidate( $items );
            $model::trashMany( $items, $editor );
        }, $fields );

        $model::announceMany( $items, Action::Dropped, $editor, ['deleted_at' => (string) $items->first()?->deleted_at] );

        // the CMS search ignores trashed items, other search engines keep them if soft deletes are enabled
        Scout::trash( $model, $this->ids( $items ) );

        return $items;
    }


    /**
     * Permanently deletes items.
     *
     * @param array<string> $ids Item IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param array<string> $fields Requested response fields
     * @return Collection<int, T> Deleted items
     */
    public function purgeMany( array $ids, ?Authenticatable $user = null, array $fields = [] ) : Collection
    {
        $model = $this->model();

        Permission::check( $model::PERM . ':purge', $user );

        $ids = $model::bulkIds( $ids );
        $editor = Utils::editor( $user );

        // a single item is announced with its publication state, which is removed with its versions
        $single = count( $ids ) === 1;
        $states = $single && $model::announces( Purged::class );

        $items = $this->change( $ids, $user, function( $items ) use ( $editor, $model, $states ) {
            // listeners can reject deleting the items
            Purging::announce( $items, $editor );
            // the references are removed with the items, pages using trashed items were invalidated when they were trashed
            $this->invalidate( $items->reject( fn( Base $item ) => $item->trashed() ) );

            if( $states ) {
                $items->load( ['latest' => fn( $query ) => $query->select( 'id', 'published', 'publish_at', 'created_at' )] );
            }

            $model::forceDeleteMany( $items );
        }, $fields, $model::PURGE_COLUMNS );

        // the publication state isn't loaded for several IDs even if only one item exists
        $model::announceMany( $items, Action::Purged, $editor, bulk: !$single );
        Scout::unindex( $model, $this->ids( $items ) );

        return $items;
    }


    /**
     * Restores trashed items.
     *
     * @param array<string> $ids Item IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param array<string> $fields Requested response fields
     * @return Collection<int, T> Restored items
     */
    public function restoreMany( array $ids, ?Authenticatable $user = null, array $fields = [] ) : Collection
    {
        $model = $this->model();

        Permission::check( $model::PERM . ':keep', $user );

        $ids = $model::bulkIds( $ids );
        $editor = Utils::editor( $user );

        // all columns are required to update the search index
        $items = $this->change( $ids, $user, function( $items ) use ( $editor, $model ) {
            // listeners can reject restoring the items
            Restoring::announce( $items->whereNotNull( 'deleted_at' ), $editor );
            // dispatched after commit
            $this->invalidate( $items );
            $model::restoreMany( $items, $editor );
        }, $fields, $model::SELECT_COLUMNS );

        $model::announceMany( $items, Action::Restored, $editor, ['deleted_at' => null] );
        Scout::index( $model, $this->ids( $items ) );

        return $items;
    }


    /**
     * Locks and changes the items in chunks within one transaction.
     *
     * The items are locked in the order of their IDs to avoid deadlocks with concurrent requests.
     * They aren't synchronized with the search index, so the caller must update it afterwards.
     * The languages of the locked items and their latest versions must be writable by the user.
     *
     * @param array<string> $ids Item IDs
     * @param Authenticatable|null $user Authenticated user whose writable languages are checked
     * @param \Closure(EloquentCollection<int, T>): void $change Changes the locked items of one chunk
     * @param array<string> $fields Requested response fields, all columns if empty
     * @param array<string> $columns Columns required by the change in addition to the requested fields
     * @param bool $report TRUE to only report exceptions thrown after the changes were committed
     * @return Collection<int, T> Changed items
     * @throws \Aimeos\Cms\Exceptions\PermissionException If the language of an item isn't writable
     */
    protected function change( array $ids, ?Authenticatable $user, \Closure $change, array $fields = [],
        array $columns = [], bool $report = false ) : Collection
    {
        $model = $this->model();
        sort( $ids, SORT_STRING );

        $run = function() use ( $ids, $user, $change, $fields, $columns ) {
            $result = collect();

            foreach( array_chunk( $ids, self::LOCK_SIZE ) as $chunk )
            {
                $items = $this->query( $fields, $columns )->whereIn( 'id', $chunk )->orderBy( 'id' )->lockForUpdate()->get();

                if( $items->isNotEmpty() )
                {
                    Langs::authorize( $items, $user );
                    $change( $items );
                }

                $result = $result->concat( $items );
            }

            return $result;
        };

        return $model::locked( fn() => Scout::mute( [$model], fn() => $report ? DB::committed( $run ) : DB::transaction( $run ) ) );
    }


    /**
     * Returns the IDs of the changed items.
     *
     * @param Collection<int, covariant Base> $items Changed items
     * @return array<string> Item IDs
     */
    protected function ids( Collection $items ) : array
    {
        return $items->pluck( 'id' )->map( strval( ... ) )->all();
    }


    /**
     * Invalidates the published pages using the items.
     *
     * @param Collection<int, covariant Base> $items Changed items
     */
    abstract protected function invalidate( Collection $items ) : void;


    /**
     * Returns the model class of the managed items.
     *
     * @return class-string<T> Model class
     */
    abstract protected function model() : string;


    /**
     * Returns the query for the items including trashed ones.
     *
     * @param array<string> $fields Requested response fields, all columns if empty
     * @param array<string> $columns Columns required in addition to the requested fields
     * @return Builder<T> Item query
     */
    protected function query( array $fields, array $columns ) : Builder
    {
        $model = $this->model();
        $query = $model::withTrashed();

        if( $fields )
        {
            $instance = new $model();
            $response = [...$instance->getVisible(), 'editor', 'created_at', 'updated_at'];

            $query->select( array_values( array_unique( [
                ...$instance->qualifyColumns( ['id', 'tenant_id', 'latest_id', 'lang', 'deleted_at', ...$columns] ),
                ...array_intersect( $response, $fields ),
            ] ) ) );
        }

        return $query;
    }
}
