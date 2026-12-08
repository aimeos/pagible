<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Agents;

use Aimeos\Cms\Events\Change;


/**
 * Records the versions saved by the running agent, so it can publish only its own changes.
 *
 * Bound to the container by the Runner while an agent runs, the agent listener passes the changes to it.
 */
final class Changes implements \Countable
{
    /**
     * @var array<string, true> Version IDs saved by the run
     */
    private array $versions = [];

    /**
     * @var bool TRUE while changes are ignored
     */
    private bool $ignoring = false;

    /**
     * @var bool TRUE if the run changed content, also by ignored changes
     */
    private bool $changed = false;


    /**
     * Adds a change made by the agent.
     *
     * @param Change $change Changed item
     */
    public function add( Change $change ) : void
    {
        $this->changed = true;

        if( !$this->ignoring && in_array( $change->action, ['added', 'saved'], true ) ) {
            $this->versions[$change->versionId] = true;
        }
    }


    /**
     * Returns the IDs of the versions saved by the run.
     *
     * @return list<string> Version IDs
     */
    public function all() : array
    {
        return array_map( strval( ... ), array_keys( $this->versions ) );
    }


    /**
     * Tests if the run changed any content, including copies which aren't recorded as versions.
     *
     * @return bool TRUE if content was changed
     */
    public function changed() : bool
    {
        return $this->changed;
    }


    /**
     * Returns the number of versions saved by the run.
     */
    public function count() : int
    {
        return count( $this->versions );
    }


    /**
     * Executes the callback without recording the changes it makes.
     *
     * @template T
     * @param \Closure(): T $fn Callback
     * @return T Return value of the callback
     */
    public function ignore( \Closure $fn ) : mixed
    {
        $this->ignoring = true;

        try {
            return $fn();
        } finally {
            $this->ignoring = false;
        }
    }


    /**
     * Tests if the version was saved by the run.
     *
     * @param string|null $versionId Version ID
     * @return bool TRUE if the agent saved the version
     */
    public function has( ?string $versionId ) : bool
    {
        return $versionId !== null && isset( $this->versions[$versionId] );
    }
}
