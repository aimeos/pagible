<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Query;

use Aimeos\Cms\Database\PageLangs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;


/**
 * Query builder for the page variants which keeps the variant IDs stored in the pages up to date.
 *
 * Creating, saving, trashing, restoring and deleting variant models uses these methods too.
 *
 * @template TModel of Model
 * @extends Builder<TModel>
 */
class VariantQuery extends Builder
{
    /** @var list<string> Columns deciding which variants the language fallback uses */
    private const COLUMNS = ['lang', 'status', 'deleted_at'];


    /**
     * Permanently deletes the variants, the global scopes aren't applied like for all models.
     *
     * @return mixed Number of deleted variants
     */
    public function forceDelete()
    {
        return $this->synced( fn() => $this->pages( $this->getQuery() ), fn() => parent::forceDelete() );
    }


    /**
     * Inserts one or more variants.
     *
     * @param array<int|string, mixed> $values Record or list of records
     * @return bool TRUE on success
     */
    public function insert( array $values ) : bool
    {
        $records = is_array( reset( $values ) ) ? $values : [$values];

        return $this->synced( fn() => array_column( $records, 'page_id' ), fn() => $this->toBase()->insert( $values ) );
    }


    /**
     * Updates the variants.
     *
     * @param array<string, mixed> $values Column/value pairs
     * @return int Number of updated variants
     */
    public function update( array $values )
    {
        // the columns can be qualified, e.g. when trashing variants by queries with joins
        $columns = array_map( fn( $col ) => last( explode( '.', (string) $col ) ), array_keys( $values ) );

        if( !array_intersect( self::COLUMNS, $columns ) ) {
            return parent::update( $values );
        }

        return $this->synced( fn() => $this->pages( $this->toBase() ), fn() => parent::update( $values ) );
    }


    /**
     * Returns the IDs of the pages the variants of the query belong to.
     *
     * @param QueryBuilder $query Query for the variants
     * @return array<string> Page IDs
     */
    private function pages( QueryBuilder $query ) : array
    {
        return $query->clone()->reorder()->distinct()->pluck( $this->qualifyColumn( 'page_id' ) )->map( strval( ... ) )->all();
    }


    /**
     * Updates the variant IDs of the pages after changing their variants.
     *
     * @template T
     * @param \Closure(): array<string> $ids Returns the page IDs, the changed variants may not match the query afterwards
     * @param \Closure(): T $change Changes the variants
     * @return T Result of the change
     */
    private function synced( \Closure $ids, \Closure $change ) : mixed
    {
        $conn = $this->getModel()->getConnection();

        $fcn = function() use ( $ids, $change ) {
            $ids = $ids();
            $result = $change();

            PageLangs::sync( $ids );

            return $result;
        };

        return $conn->transactionLevel() ? $fcn() : $conn->transaction( $fcn );
    }
}
