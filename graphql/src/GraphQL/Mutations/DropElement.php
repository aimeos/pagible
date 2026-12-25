<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Facades\Elements;


/**
 * Soft-deletes elements.
 */
final class DropElement extends ItemsMutation
{
    protected const RESOURCE = Elements::class;
    protected const METHOD = 'dropMany';
}
