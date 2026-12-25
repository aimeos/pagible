<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Resource\Support;

use Aimeos\Cms\Models\Base;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;


/**
 * Helpers for the item lists returned by the resource methods.
 *
 * @internal
 */
final class Items
{
    /**
     * Returns the single item of a result list.
     *
     * @template T of Base
     * @param class-string<T> $model Model class of the item
     * @param Collection<int, covariant Base> $items Result list
     * @param string $id ID of the requested item
     * @return T Changed item
     * @throws ModelNotFoundException If the item doesn't exist
     */
    public static function one( string $model, Collection $items, string $id ) : Base
    {
        $item = $items->first();

        if( !$item instanceof $model ) {
            throw ( new ModelNotFoundException() )->setModel( $model, [$id] );
        }

        return $item;
    }


    /**
     * Returns the items in the order of the passed IDs.
     *
     * Databases like SQL Server sort UUIDs differently and return them in upper case.
     *
     * @template T of Base
     * @param EloquentCollection<int, T> $items Items in any order
     * @param array<string> $ids Item IDs in the required order
     * @return EloquentCollection<int, T> Sorted items
     */
    public static function sort( EloquentCollection $items, array $ids ) : EloquentCollection
    {
        $order = array_flip( array_map( strtolower( ... ), $ids ) );

        return $items->sortBy( fn( $item ) => $order[strtolower( (string) $item->id )] ?? PHP_INT_MAX )->values();
    }
}
