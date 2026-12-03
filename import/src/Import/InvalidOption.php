<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import;


/**
 * Invalid option value of an import command, which is shown as error instead of stopping the command by an exception.
 */
class InvalidOption extends \InvalidArgumentException
{
}
