<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Ai;
use Aimeos\Cms\Media;
use Illuminate\Support\Facades\Auth;


final class Imagine
{
    /**
     * @param  null  $rootValue
     * @param  array<string, mixed>  $args
     */
    public function __invoke( $rootValue, array $args ) : string
    {
        $files = Media::load( $args['files'] ?? [], Auth::user() );
        return Ai::imagine( $args['prompt'], $files, $args['context'] ?? null, $args['ratio'] ?? null );
    }
}
