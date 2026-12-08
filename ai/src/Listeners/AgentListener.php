<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Listeners;

use Aimeos\Cms\Agents\Changes;
use Aimeos\Cms\Agents\Runner;
use Aimeos\Cms\DB;
use Aimeos\Cms\Events\Bulk;
use Aimeos\Cms\Events\Change;
use Aimeos\Cms\Events\Event;
use Aimeos\Cms\Models\Agent;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Tenancy;


/**
 * Collects the changed items for the agents triggered by content events.
 *
 * The "cms:agents" command passes the changes of an agent to one run after no changes
 * were made for "cms.ai.agents.debounce" seconds.
 */
class AgentListener
{
    /**
     * Stores the changed items for the agents listening to them.
     *
     * @param Event|Bulk $event Content event
     */
    public function handle( Event|Bulk $event ) : void
    {
        $changes = $event->changes();

        // changes of agents don't trigger agents but are recorded for publishing
        if( ( $changes[0] ?? null )?->source === Runner::SOURCE )
        {
            $this->track( $changes );
            return;
        }

        // publishing only triggers agents if the version became public, not if it's scheduled
        $changes = array_filter( $changes, fn( Change $change ) => $change->action !== 'published' || $change->published );

        if( !$changes || !( $agents = $this->agents() ) ) {
            return;
        }

        $rows = [];
        $now = now();
        $tenant = Tenancy::value();
        $bounds = $this->bounds( $agents, $changes );

        foreach( $agents as $agent )
        {
            foreach( $changes as $change )
            {
                if( in_array( $change->contentType . '.' . $change->action, $agent['events'], true )
                    && $this->within( $change, $agent['parent_id'], $bounds )
                ) {
                    // one row per item, the newest change wins
                    $rows[$agent['id'] . ':' . $change->contentType . ':' . $change->id] = [
                        'tenant_id' => $tenant,
                        'agent_id' => $agent['id'],
                        'item_type' => $change->contentType,
                        'item_id' => $change->id,
                        'item_path' => $change->path !== null ? mb_substr( $change->path, 0, 255 ) : null,
                        'item_action' => $change->action,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        foreach( array_chunk( array_values( $rows ), DB::batchSize( 8 ) ) as $chunk )
        {
            DB::connection()->table( 'cms_agent_changes' )->upsert(
                $chunk, ['agent_id', 'item_type', 'item_id'], ['item_path', 'item_action', 'updated_at']
            );
        }
    }


    /**
     * Returns the enabled agents of the tenant triggered by events.
     *
     * @return list<array{id: string, events: list<string>, parent_id: string|null}> Agents
     */
    protected function agents() : array
    {
        return array_values( Agent::active()
            ->get( ['id', 'events', 'parent_id'] )
            ->filter( fn( Agent $agent ) => !empty( $agent->events ) )
            ->map( fn( Agent $agent ) => ['id' => (string) $agent->id, 'events' => $agent->events, 'parent_id' => $agent->parent_id] )
            ->all()
        );
    }


    /**
     * Returns the tree bounds of the parent pages of the agents and the changed pages.
     *
     * @param list<array{id: string, events: list<string>, parent_id: string|null}> $agents Agents
     * @param array<int, Change> $changes Changed items
     * @return array<string, array{0: int, 1: int}> Left and right values by page ID
     */
    protected function bounds( array $agents, array $changes ) : array
    {
        $parents = array_filter( array_column( $agents, 'parent_id' ) );

        if( !$parents ) {
            return [];
        }

        $pages = array_map( fn( Change $change ) => $change->id, array_filter( $changes, fn( Change $change ) => $change->contentType === 'page' ) );

        if( !$pages ) {
            return [];
        }

        return Page::withTrashed()->whereIn( 'id', array_values( array_unique( [...$parents, ...$pages] ) ) )
            ->toBase()->get( ['id', '_lft', '_rgt'] )
            ->mapWithKeys( fn( object $row ) => [(string) $row->id => [(int) $row->_lft, (int) $row->_rgt]] )
            ->all();
    }


    /**
     * Records the changes of the running agent, so it can only publish what it saved itself.
     *
     * @param array<int, Change> $changes Changed items
     */
    protected function track( array $changes ) : void
    {
        if( !app()->bound( Changes::class ) ) {
            return;
        }

        $tracker = app( Changes::class );

        foreach( $changes as $change ) {
            $tracker->add( $change );
        }
    }


    /**
     * Tests if the changed item is within the subtree of the parent page.
     *
     * @param Change $change Changed item
     * @param string|null $parentId ID of the parent page or NULL for all items
     * @param array<string, array{0: int, 1: int}> $bounds Left and right values by page ID
     * @return bool TRUE if the item is in the subtree or the agent has no parent page
     */
    protected function within( Change $change, ?string $parentId, array $bounds ) : bool
    {
        if( $parentId === null ) {
            return true;
        }

        // only pages are part of the page tree
        if( $change->contentType !== 'page' || !isset( $bounds[$parentId], $bounds[$change->id] ) ) {
            return false;
        }

        return $bounds[$change->id][0] >= $bounds[$parentId][0] && $bounds[$change->id][1] <= $bounds[$parentId][1];
    }
}
