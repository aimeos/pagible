<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Agents;

use Aimeos\Cms\Events\Change;


/**
 * Notes the content changed by the running agent, so failed runs aren't retried and editors see the drafts.
 *
 * Bound to the container by the Runner while an agent runs, the agent listener adds the changes.
 */
final class Changes
{
    /**
     * Maximum number of changed items stored in the run.
     */
    public const MAXITEMS = 100;

    /**
     * TRUE if the run changed content.
     */
    public bool $changed = false;

    /**
     * Changed items, the first change of an item is kept, e.g. "added" if it was saved afterwards.
     *
     * @var array<string, array{type: string, id: string, path: string|null, action: string}>
     */
    private array $items = [];


    /**
     * Adds the changed items.
     *
     * @param array<int, Change> $changes Changes of the agent
     */
    public function add( array $changes ) : void
    {
        $this->changed = $this->changed || !empty( $changes );

        foreach( $changes as $change )
        {
            $key = $change->contentType . ':' . $change->id;

            if( isset( $this->items[$key] ) ) {
                // pages can be moved after they were added
                $this->items[$key]['path'] = $change->path ?? $this->items[$key]['path'];
            } elseif( count( $this->items ) < self::MAXITEMS ) {
                $this->items[$key] = [
                    'type' => $change->contentType,
                    'id' => $change->id,
                    'path' => $change->path,
                    'action' => $change->action,
                ];
            }
        }
    }


    /**
     * Returns the changed items in the order of their first change.
     *
     * @return list<array{type: string, id: string, path: string|null, action: string}> Changed items
     */
    public function items() : array
    {
        return array_values( $this->items );
    }
}
