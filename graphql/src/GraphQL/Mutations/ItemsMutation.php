<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Illuminate\Support\Facades\Auth;
use Nuwave\Lighthouse\Execution\ResolveInfo;


/**
 * Base class for changing several items by their IDs.
 */
abstract class ItemsMutation
{
    /** @var string Facade class of the items */
    protected const RESOURCE = '';

    /** @var string Facade method called for the IDs */
    protected const METHOD = '';


    /**
     * @param  null  $rootValue
     * @param  array<string, mixed>  $args
     * @return array<int, mixed>
     */
    public function __invoke( $rootValue, array $args, mixed $context = null, ?ResolveInfo $info = null ) : array
    {
        $fields = array_keys( $info?->getFieldSelection( 1 ) ?? [] );

        return ( static::RESOURCE )::{static::METHOD}( $args['id'], Auth::user(), $fields )->all();
    }
}
