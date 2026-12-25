<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Facades\Elements;


/**
 * Restores elements.
 */
final class KeepElement extends ItemsMutation
{
    protected const RESOURCE = Elements::class;
    protected const METHOD = 'restoreMany';
}
