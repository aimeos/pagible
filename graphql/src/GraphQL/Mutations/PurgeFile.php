<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Facades\Files;


/**
 * Permanently deletes files.
 */
final class PurgeFile extends ItemsMutation
{
    protected const RESOURCE = Files::class;
    protected const METHOD = 'purgeMany';
}
