<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\Action;
use Aimeos\Cms\ContentType;
use Aimeos\Cms\Events\Bulk;
use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Events\ModelsPruned;
use Illuminate\Support\Carbon;


/**
 * Prunes the trashed items of all tenants whose retention period is over.
 */
trait PrunesTrashed
{
    use Prunable;


    /**
     * Default number of days trashed items are kept, see "cms.prune"
     */
    public const PRUNE_DAYS = 30;


    /**
     * Prunes the trashed items and announces them together after each chunk.
     *
     * @param int $chunkSize Number of items fetched and announced at once
     * @return int Number of pruned items
     */
    public function pruneAll( int $chunkSize = 1000 ) : int
    {
        $total = 0;

        $this->prunable()->withoutGlobalScope( SoftDeletingScope::class )->chunkById( $chunkSize, function( Collection $items ) use ( &$total ) {

            // items which can't be pruned must not stop pruning the others, errors after deleting them don't matter,
            // e.g. if the search engine isn't available
            $pruned = $items->filter( fn( $item ) => rescue( fn() => $item->prune(),
                fn() => !static::withoutGlobalScopes()->whereKey( $item->getKey() )->exists()
            ) );
            $total += $pruned->count();

            static::announcePruned( $pruned );
            event( new ModelsPruned( static::class, $total ) );
        } );

        return $total;
    }


    /**
     * Announces the pruned items of all tenants by bulk events.
     *
     * Pruning runs outside of the tenants and the versions of the items don't exist any more, so the events contain
     * neither an editor nor the version IDs. Errors are only reported because the items are already deleted, e.g. if
     * a tenant can't be initialized.
     *
     * @param Collection<int, static> $items Pruned items
     */
    protected static function announcePruned( Collection $items ) : void
    {
        if( !Base::announces( Bulk::class ) ) {
            return;
        }

        foreach( $items->groupBy( 'tenant_id' ) as $tenant => $list )
        {
            $ids = array_map( strval( ... ), $list->modelKeys() );
            rescue( fn() => Tenancy::run( (string) $tenant, fn() => static::announceIds( $ids ) ) );
        }
    }


    /**
     * Announces the pruned items of the current tenant.
     *
     * @param array<string> $ids Item IDs, for page variants the page IDs
     * @param string|null $lang Language of the page variants
     */
    protected static function announceIds( array $ids, ?string $lang = null ) : void
    {
        Base::announceBulk( ContentType::from( static::PERM ), array_values( $ids ), [], editor: '', action: Action::Purged,
            langs: $lang !== null ? array_fill_keys( $ids, $lang ) : [] );
    }


    /**
     * Returns the date the items must have been trashed before to be pruned.
     *
     * @return Carbon|null Cutoff date or NULL if pruning is disabled by FALSE as "cms.prune" value
     */
    protected static function cutoff() : ?Carbon
    {
        $days = config( 'cms.prune', self::PRUNE_DAYS );

        if( $days === false || $days === null || $days === '' ) {
            return null;
        }

        return now()->subDays( (int) $days );
    }


    /**
     * Returns the query for the items of all tenants trashed longer than the configured days.
     *
     * @return Builder<static> Query for the expired items
     */
    protected static function expired() : Builder
    {
        $query = static::withoutTenancy();

        // nothing is pruned if pruning is disabled
        if( !$date = static::cutoff() ) {
            return $query->whereKey( [] );
        }

        return $query->where( 'deleted_at', '<=', $date );
    }
}
