<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Agents;


/**
 * Notes if the running agent changed content, so failed runs aren't retried.
 *
 * Bound to the container by the Runner while an agent runs, the agent listener marks the changes.
 */
final class Changes
{
    /**
     * TRUE if the run changed content.
     */
    public bool $changed = false;
}
