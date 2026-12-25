<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Mutations;

use Aimeos\Cms\Facades\Pages;


/**
 * Soft-deletes pages.
 */
final class DropPage extends ItemsMutation
{
    protected const RESOURCE = Pages::class;
    protected const METHOD = 'dropMany';
}
