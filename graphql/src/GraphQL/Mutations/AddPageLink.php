<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Links;
use Illuminate\Support\Facades\Auth;


final class AddPageLink
{
    /**
     * @param null $rootValue
     * @param array{id: string, lang?: string|null, descendants?: bool, days?: int|null} $args
     */
    public function __invoke( $rootValue, array $args ) : string
    {
        return Links::create(
            $args['id'],
            $args['lang'] ?? null,
            $args['descendants'] ?? false,
            $args['days'] ?? null,
            Auth::user(),
        );
    }
}
