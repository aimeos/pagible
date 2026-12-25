<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Facades\Elements;


/**
 * Permanently deletes elements.
 */
final class PurgeElement extends ItemsMutation
{
    protected const RESOURCE = Elements::class;
    protected const METHOD = 'purgeMany';
}
