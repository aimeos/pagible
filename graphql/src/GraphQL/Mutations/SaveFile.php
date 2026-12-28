<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Models\File;
use Aimeos\Cms\Validation;
use Aimeos\Cms\Facades\Files;
use Illuminate\Support\Facades\Auth;


final class SaveFile
{
    /**
     * @param  null  $rootValue
     * @param  array<string, mixed>  $args
     */
    public function __invoke( $rootValue, array $args ) : File
    {
        $input = $args['input'] ?? [];

        // editors send back the stored meta data, which can contain keys of removed extensions
        if( isset( $input['meta'] ) ) {
            $input['meta'] = Validation::fileMeta( $input['meta'] );
        }

        return Files::save(
            $args['id'],
            $input,
            Auth::user(),
            $args['latestId'] ?? null,
            $args['file'] ?? null,
            $args['preview'] ?? null,
        );
    }
}
