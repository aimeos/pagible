<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Listeners;

use Aimeos\Cms\Agents\Changes;
use Aimeos\Cms\Agents\Collector;
use Aimeos\Cms\Agents\Runner;
use Aimeos\Cms\Events\Bulk;
use Aimeos\Cms\Events\Change;
use Aimeos\Cms\Events\Event;
use Aimeos\Cms\Models\Agent;
use Aimeos\Cms\Permission;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;


/**
 * Collects the changed items for the agents triggered by content events.
 *
 * The "cms:agents" command passes the changes of an agent to one run when they are ready,
 * see Collector::ready(). Changes by editors with less permissions than the agent owner are ignored, see trusted().
 */
class AgentListener
{
    /**
     * Permissions of the draft tools an agent can use, see Toolset::DRAFTS.
     */
    private const ACTIONS = ['page:add', 'page:save', 'element:add', 'element:save', 'file:save'];


    /**
     * Stores the changed items for the agents listening to them.
     *
     * @param Event|Bulk $event Content event
     */
    public function handle( Event|Bulk $event ) : void
    {
        $changes = $event->changes();

        // changes of agents don't trigger agents but are recorded, so failed runs aren't retried
        // all changes of an event share the source because it's set per request or job
        if( ( $changes[0] ?? null )?->source === Runner::SOURCE )
        {
            if( app()->bound( Changes::class ) ) {
                app( Changes::class )->add( $changes );
            }

            return;
        }

        // publishing only triggers agents if the version became public, not if it's scheduled
        $changes = array_filter( $changes, fn( Change $change ) => $change->action !== 'published' || $change->published );

        if( !$changes || !( $agents = $this->agents() ) ) {
            return;
        }

        Collector::record( $agents, $changes );
    }


    /**
     * Returns the enabled agents of the tenant triggered by events which the current editor may trigger.
     *
     * @return list<array{id: string, events: list<string>}> Agents
     */
    protected function agents() : array
    {
        $owners = [];
        $editor = Auth::user();

        return array_values( Agent::active()
            ->whereJsonLength( 'events', '>', 0 )
            ->get( ['id', 'events', 'user_id', 'user_type', 'guard'] )
            ->filter( function( Agent $agent ) use ( $editor, &$owners ) {
                $key = $agent->guard . ':' . $agent->user_type . ':' . $agent->user_id;
                return $this->trusted( $editor, $agent, $owners[$key] ??= $agent->findOwner() ?? false );
            } )
            ->map( fn( Agent $agent ) => ['id' => (string) $agent->id, 'events' => $agent->events] )
            ->all() );
    }


    /**
     * Tests if the editor may trigger the agent.
     *
     * Content of the changed items reaches the AI, which acts with the permissions of the agent owner. Editors
     * with less permissions could make the agent save drafts they aren't allowed to save themselves (prompt
     * injection), so their changes only trigger agents whose owners have no more write permissions and languages.
     *
     * @param Authenticatable|null $editor Editor who changed the content, NULL for changes by the server, e.g. scheduled publishing
     * @param Agent $agent Agent listening to the changes
     * @param Authenticatable|false $owner Owner of the agent or FALSE if the owner doesn't exist anymore
     * @return bool TRUE if the changes of the editor trigger the agent
     */
    protected function trusted( ?Authenticatable $editor, Agent $agent, Authenticatable|false $owner ) : bool
    {
        if( !$editor ) {
            return true;
        }

        if( get_class( $editor ) === $agent->user_type && (string) $editor->getAuthIdentifier() === $agent->user_id ) {
            return true;
        }

        // agents of deleted owners fail when they run
        if( !$owner ) {
            return false;
        }

        foreach( self::ACTIONS as $action )
        {
            if( Permission::can( $action, $owner ) && !Permission::can( $action, $editor ) ) {
                return false;
            }
        }

        // NULL is unrestricted
        $owned = Permission::langs( $owner );
        $langs = Permission::langs( $editor );

        return $langs === null || $owned !== null && !array_diff( $owned, $langs );
    }
}
