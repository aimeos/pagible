<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Resolvers;

use Aimeos\Cms\Models\CashierEvent;
use Illuminate\Database\Eloquent\Builder;


final class CashierResolver
{
    /**
     * Returns the purchase history of the current tenant, newest first.
     *
     * @param array{action?: string|null, term?: string|null} $args
     * @return Builder<CashierEvent>
     */
    public function events( mixed $root, array $args ) : Builder
    {
        $query = CashierEvent::query()->orderByDesc( 'occurred_at' )->orderByDesc( 'id' );

        if( !empty( $args['action'] ) ) {
            $query->where( 'action', $args['action'] );
        }

        if( ( $term = trim( (string) ( $args['term'] ?? '' ) ) ) !== '' )
        {
            $user = ( new CashierEvent() )->user()->getRelated();
            // users and history entries may use different key types, compare them as strings
            $ids = $user->newQuery()->where( 'email', $term )->limit( 10 )->pluck( $user->getKeyName() )
                ->map( fn( $id ) => (string) $id )->all();

            $query->where( fn( Builder $q ) => $q->where( 'role', $term )
                ->orWhere( 'source_id', $term )
                ->orWhereIn( 'user_id', $ids )
            );
        }

        return $query;
    }
}
