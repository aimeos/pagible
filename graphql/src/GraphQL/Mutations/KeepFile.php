<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Facades\Files;


/**
 * Restores files.
 */
final class KeepFile extends ItemsMutation
{
    protected const RESOURCE = Files::class;
    protected const METHOD = 'restoreMany';
}
