<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Facades\Pages;


/**
 * Restores soft-deleted pages.
 */
final class KeepPage extends ItemsMutation
{
    protected const RESOURCE = Pages::class;
    protected const METHOD = 'restoreMany';
}
