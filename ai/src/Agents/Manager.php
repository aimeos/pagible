<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Agents;

use Aimeos\Cms\Models\Agent;
use Aimeos\Cms\Models\AgentRun;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;


/**
 * Manages the agents of the current tenant for the GraphQL API and the MCP tools.
 */
final class Manager
{
    /**
     * Number of latest runs returned by default.
     */
    public const MAX_RUNS = 20;

    /**
     * Maximum number of runs returned at once.
     */
    public const MAX_LIMIT = 100;

    /**
     * Run fields only returned to the user the run acted as, they may contain content the others can't access.
     */
    private const PRIVATE = ['items', 'changes', 'output', 'steps', 'error'];


    /**
     * Deletes the agents including their runs.
     *
     * @param array<int, string> $ids Agent IDs
     * @return int Number of deleted agents
     */
    public static function drop( array $ids ) : int
    {
        // runs and collected changes are deleted by the foreign keys
        return Agent::whereIn( 'id', array_filter( $ids, fn( $id ) => is_string( $id ) && Str::isUuid( $id ) ) )->delete();
    }


    /**
     * Starts the agent now.
     *
     * @param string $id Agent ID
     * @param Authenticatable|null $user User starting the run
     * @return AgentRun Started run
     * @throws \Aimeos\Cms\Exception If the agent can't be started
     */
    public static function run( string $id, ?Authenticatable $user ) : AgentRun
    {
        return self::visible( Dispatcher::start( self::find( $id ), AgentRun::MANUAL ), $user );
    }


    /**
     * Returns the latest runs of the agent.
     *
     * @param string $id Agent ID
     * @param Authenticatable|null $user Current user
     * @param int $limit Maximum number of runs, at most MAX_LIMIT
     * @return Collection<int, AgentRun> Runs, newest first
     */
    public static function runs( string $id, ?Authenticatable $user, int $limit = self::MAX_RUNS ) : Collection
    {
        if( !Str::isUuid( $id ) ) {
            return new Collection();
        }

        return AgentRun::where( 'agent_id', $id )
            ->orderByDesc( 'created_at' )
            ->orderByDesc( 'id' )
            ->take( max( 1, min( $limit, self::MAX_LIMIT ) ) )
            ->get()
            ->each( fn( AgentRun $run ) => self::visible( $run, $user ) );
    }


    /**
     * Adds or updates an agent, the user becomes the owner the agent runs as.
     *
     * @param string|null $id Agent ID or NULL for a new agent
     * @param array<string, mixed> $input Agent fields
     * @param Authenticatable $user User saving the agent
     * @return Agent Saved agent
     * @throws \Aimeos\Cms\Exception If the agent is invalid
     */
    public static function save( ?string $id, array $input, Authenticatable $user ) : Agent
    {
        $agent = $id !== null ? self::find( $id ) : new Agent();

        // empty strings are converted to NULL by Lighthouse's field middleware only if it's configured
        if( array_key_exists( 'schedule', $input ) ) {
            $input['schedule'] = $input['schedule'] ?: null;
        }

        // NULL keeps the current value, the column isn't nullable
        if( array_key_exists( 'status', $input ) && $input['status'] === null ) {
            unset( $input['status'] );
        }

        if( array_key_exists( 'events', $input ) ) {
            $input['events'] = array_values( array_unique( (array) $input['events'] ) );
        }

        $agent->fill( $input )->owner( $user );

        // saving starts counting the failures again, also if nothing changed
        if( $agent->exists && !$agent->isDirty() ) {
            $agent->updated_at = $agent->freshTimestamp();
        }

        $agent->save();
        return $agent;
    }


    /**
     * Returns the agents of the tenant.
     *
     * @return Collection<int, Agent> Agents ordered by name
     */
    public static function search() : Collection
    {
        // only the columns for busy, last_status and last_run_at, the steps and output may be large
        return Agent::with( 'latestRun:id,agent_id,status,created_at' )->orderBy( 'name' )->get();
    }


    /**
     * Removes the private fields of runs which didn't act as the user.
     *
     * @param AgentRun $run Agent run
     * @param Authenticatable|null $user Current user
     * @return AgentRun Run with or without private fields
     */
    public static function visible( AgentRun $run, ?Authenticatable $user ) : AgentRun
    {
        if( $user === null || (string) $run->user_id !== (string) $user->getAuthIdentifier() )
        {
            foreach( self::PRIVATE as $field ) {
                $run->setAttribute( $field, null );
            }

            // saving the run later must not remove the private fields
            $run->syncOriginalAttributes( self::PRIVATE );
            $run->restricted = true;
        }

        return $run;
    }


    /**
     * Returns the agent or fails like findOrFail() if the ID isn't a UUID.
     *
     * @param string $id Agent ID
     * @return Agent Agent
     * @throws ModelNotFoundException If the agent doesn't exist
     */
    private static function find( string $id ) : Agent
    {
        // other IDs fail in databases with UUID columns like PostgreSQL
        return ( Str::isUuid( $id ) ? Agent::find( $id ) : null )
            ?? throw ( new ModelNotFoundException() )->setModel( Agent::class, [$id] );
    }
}
