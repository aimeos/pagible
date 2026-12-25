<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Facades\Files;


/**
 * Soft-deletes files.
 */
final class DropFile extends ItemsMutation
{
    protected const RESOURCE = Files::class;
    protected const METHOD = 'dropMany';
}
