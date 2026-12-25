<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Resource\Support;

use Aimeos\Cms\ContentType;
use Aimeos\Cms\DB;
use Aimeos\Cms\Exceptions\PermissionException;
use Aimeos\Cms\Jobs\PruneVersions;
use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Resource\BulkResult;
use Aimeos\Cms\Scout;
use Aimeos\Cms\Utils;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;


/**
 * Saves the same input to several items of one type.
 *
 * @internal
 */
final class Bulk
{
    /**
     * Saves the same input to several items of one type as a single best-effort batch.
     *
     * The items are saved in chunks within one transaction each. If saving a chunk fails, its
     * items are saved one by one so the others are still saved.
     *
     * @template T of PageView|File|Element
     * @param array<string> $ids Item ids to save, in processing order
     * @param array<string, mixed> $input Shared fields applied to every item
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param Builder<T> $query Query for loading the items with their latest versions
     * @param \Closure(T, array<string, array<string>>|null, string): mixed $save Applies the change to the locked item using the
     *  references of its latest version
     * @param string|null $lang Language of the saved page variants or NULL for the source variants
     * @return BulkResult
     */
    public static function save( array $ids, array $input, ?Authenticatable $user, Builder $query,
        \Closure $save, ?string $lang = null ) : BulkResult
    {
        if( empty( $ids ) || empty( $input ) ) {
            return new BulkResult();
        }

        $model = $query->getModel()::class;
        $editor = Utils::editor( $user );
        $ids = $model::bulkIds( $ids );

        $keys = $langs = [];

        // suppress Scout's per-save reindex; the whole batch is reindexed once below
        $latest = Scout::mute( [$model], function() use ( $ids, $query, $save, $editor, $user, &$keys, &$langs ) {
            $result = [];

            foreach( array_chunk( $ids, Base::CHUNK ) as $chunk )
            {
                try {
                    $items = self::chunk( $query, $chunk, $save, $editor, $user );
                } catch( LockTimeoutException $e ) {
                    // the remaining chunks would wait for the lock again
                    report( $e );
                    break;
                }

                foreach( $items as $item )
                {
                    $result[(string) $item->id] = (string) $item->latest_id;
                    $keys[] = (string) ( $item->getVersionKey() ?? $item->id );

                    if( ( $itemLang = $item->eventLang() ) !== null ) {
                        $langs[(string) $item->id] = $itemLang;
                    }
                }
            }

            return $result;
        } );

        $saved = array_keys( $latest );

        // reindex the saved items once, chunked like cms:index; drop the soft-delete scope so
        // trashed items (recursive saves include them) are reindexed regardless of scout.soft_delete,
        // only the saved variants of pages change
        if( $saved ) {
            Scout::index( $model, $keys, keys: true );
        }

        $result = new BulkResult(
            ids: $saved,
            latest: $latest,
            data: $input + ( $lang !== null ? ['lang' => $lang] : [] ) + ['published' => false, 'updated_at' => (string) now()],
            failed: count( $ids ) - count( $saved ),
        );

        Base::announceBulk( ContentType::from( $model::PERM ), $result->ids, $result->latest, $result->data, $editor, langs: $langs );

        // versions belong to the version key, e.g. the page variant
        // the items are saved already, so a failure is only reported
        if( $keys ) {
            rescue( fn() => $model::locked( fn() => PruneVersions::dispatchChunked( $model, $keys ) ) );
        }

        return $result;
    }


    /**
     * Saves the items within one transaction or one by one if that fails.
     *
     * @template T of PageView|File|Element
     * @param Builder<T> $query Query for loading the items
     * @param array<string> $ids Item IDs, missing items are skipped
     * @param \Closure(T, array<string, array<string>>|null, string): mixed $save Applies the change to the item using the references of its latest version
     * @param string $editor Name of the editing user
     * @param Authenticatable|null $user Authenticated user, items in languages which aren't writable are skipped
     * @return list<T> Saved items
     * @throws LockTimeoutException If none of the items can be locked in time
     */
    private static function chunk( Builder $query, array $ids, \Closure $save, string $editor, ?Authenticatable $user ) : array
    {
        $write = fn( array $ids ) => $query->getModel()::locked( fn() => DB::committed(
            fn() => self::write( clone $query, $ids, $save, $editor, $user )
        ) );

        try
        {
            return $write( $ids );
        }
        catch( LockTimeoutException $e )
        {
            // each item would wait for the lock again
            throw $e;
        }
        catch( \Exception )
        {
            $items = [];

            // failures are reported and counted instead of aborting the whole batch
            foreach( $ids as $id )
            {
                try {
                    $items = [...$items, ...$write( [$id] )];
                } catch( LockTimeoutException $e ) {
                    // the remaining items would wait for the lock again
                    report( $e );
                    break;
                } catch( \Exception $e ) {
                    report( $e );
                }
            }

            return $items;
        }
    }


    /**
     * Locks and saves the items in the order of the passed IDs.
     *
     * @template T of PageView|File|Element
     * @param Builder<T> $query Query for loading the items
     * @param array<string> $ids Item IDs, missing items are skipped
     * @param \Closure(T, array<string, array<string>>|null, string): mixed $save Applies the change to the item using the references of its latest version
     * @param string $editor Name of the editing user
     * @param Authenticatable|null $user Authenticated user, items in languages which aren't writable are skipped
     * @return list<T> Saved items
     */
    private static function write( Builder $query, array $ids, \Closure $save, string $editor, ?Authenticatable $user ) : array
    {
        $saved = [];

        // locked in the order of their IDs to avoid deadlocks with concurrent requests
        /** @var Collection<int, T> $items */
        $items = $query->whereKey( $ids )->orderBy( 'id' )->lockForUpdate()->get();

        // references of the latest versions which are copied to the new ones
        $refs = $query->getModel()::versionRefs( $items->pluck( 'latest_id' )->filter()->all() );

        foreach( Items::sort( $items, $ids ) as $item )
        {
            // denied items are expected in mixed-language batches and aren't reported
            try {
                Langs::authorize( $item, $user );
                $save( $item, $refs[$item->latest_id ?? ''] ?? null, $editor );
                $saved[] = $item;
            } catch( PermissionException ) {
                continue;
            }
        }

        return $saved;
    }
}
