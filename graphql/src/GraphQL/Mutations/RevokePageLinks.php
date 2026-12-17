<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Links;
use Illuminate\Support\Facades\Auth;


final class RevokePageLinks
{
    /**
     * @param null $rootValue
     * @param array<string, mixed> $args
     */
    public function __invoke( $rootValue, array $args ) : bool
    {
        Links::revoke( Auth::user() );
        return true;
    }
}
