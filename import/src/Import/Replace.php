<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import;


/**
 * Pages of previous imports which are replaced by a link page using their URL.
 */
enum Replace
{
    /** Only link pages saved by an import with the same editor and language */
    case Links;
    /** Imported pages which aren't link pages too, e.g. of records which became redirects */
    case Pages;
    /** Imported pages below the parent page of the link page which aren't link pages too */
    case Children;
}
