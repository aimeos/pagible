<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Facades\Pages;


/**
 * Permanently removes pages.
 */
final class PurgePage extends ItemsMutation
{
    protected const RESOURCE = Pages::class;
    protected const METHOD = 'purgeMany';
}
