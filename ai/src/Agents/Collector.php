<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Agents;

use Aimeos\Cms\DB;
use Aimeos\Cms\Events\Change;
use Aimeos\Cms\Models\Agent;
use Aimeos\Cms\Models\AgentRun;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Tenancy;
use Illuminate\Database\Query\Builder;


/**
 * Collects the changed items for agents until they are passed to the next run.
 */
final class Collector
{
    /**
     * Seconds without changes after which the collected changes are passed to the agent.
     */
    public const DEBOUNCE = 300;

    /**
     * Maximum number of changed items passed to a run, the others are only counted.
     */
    public const MAXITEMS = 20;

    /**
     * Maximum minutes changes are collected while editors keep changing content.
     */
    public const MAXWAIT = 15;

    /**
     * Models of the content types stored as morph types of the changed items.
     */
    private const MODELS = ['page' => Page::class, 'element' => Element::class, 'file' => File::class];

    /**
     * Maximum length of the item paths, the length of the path column.
     */
    private const PATHLEN = 255;


    /**
     * Deletes the collected changes of events the agent doesn't listen to or all if the agent is switched off.
     *
     * All collected changes are deleted if the owner changed, because they were only checked against the permissions
     * of the previous owner. Switching the agent on also starts without changes, which may have been recorded by
     * requests still running while the agent was switched off.
     *
     * @param Agent $agent Saved or switched off agent
     */
    public static function drop( Agent $agent ) : void
    {
        $events = $agent->status && !$agent->wasChanged( ['status', 'user_id', 'user_type'] ) ? (array) $agent->events : [];

        self::query()
            ->where( 'agent_id', $agent->id )
            ->when( $events, fn( Builder $query ) => $query->whereNot( function( Builder $listened ) use ( $events ) {
                foreach( $events as $event )
                {
                    [$type, $action] = explode( '.', (string) $event, 2 );
                    $listened->orWhere( fn( Builder $item ) => $item->where( 'changeable_type', self::MODELS[$type] ?? $type )->where( 'action', $action ) );
                }
            } ) )
            ->delete();
    }


    /**
     * Returns the query of the agent IDs whose collected changes are ready.
     *
     * Changes are ready if none were made for DEBOUNCE seconds or the oldest one waits for MAXWAIT minutes.
     *
     * @param string|null $tenant Tenant ID or NULL for all tenants
     * @return Builder Query selecting the "agent_id" column
     */
    public static function ready( ?string $tenant = null ) : Builder
    {
        // all changes of an agent belong to the tenant of the agent, so newer changes are looked up by the agent only
        return self::query()->from( 'cms_agent_changes', 'c' )
            ->when( $tenant !== null, fn( Builder $query ) => $query->where( 'c.tenant_id', $tenant ) )
            ->where( fn( Builder $query ) => $query->where( 'c.created_at', '<=', now()->subMinutes( self::MAXWAIT ) )
                ->orWhereNotExists( fn( Builder $newer ) => $newer->from( 'cms_agent_changes', 'n' )
                    ->whereColumn( 'n.agent_id', 'c.agent_id' )
                    ->where( 'n.updated_at', '>', now()->subSeconds( self::DEBOUNCE ) ) ) )
            ->distinct()
            ->select( 'c.agent_id' );
    }


    /**
     * Stores the changed items for the agents listening to them, one per item with its latest change.
     *
     * @param list<array{id: string, events: list<string>}> $agents Agents with their events
     * @param array<int, Change> $changes Content changes
     */
    public static function record( array $agents, array $changes ) : void
    {
        $rows = [];
        $now = now();
        $tenant = Tenancy::value();

        foreach( $agents as $agent )
        {
            foreach( $changes as $change )
            {
                if( in_array( $change->contentType . '.' . $change->action, $agent['events'], true ) ) {
                    // one row per item, the newest change wins
                    $rows[$agent['id'] . ':' . $change->contentType . ':' . $change->id] = [
                        'tenant_id' => $tenant,
                        'agent_id' => $agent['id'],
                        'changeable_type' => self::MODELS[$change->contentType] ?? $change->contentType,
                        'changeable_id' => $change->id,
                        'path' => $change->path !== null ? mb_substr( $change->path, 0, self::PATHLEN ) : null,
                        'action' => $change->action,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        foreach( array_chunk( array_values( $rows ), DB::batchSize( 8 ) ) as $chunk ) {
            self::query()->upsert( $chunk, ['agent_id', 'changeable_type', 'changeable_id'], ['path', 'action', 'updated_at'] );
        }
    }


    /**
     * Moves the collected changes of the agent into the run, the newest MAXITEMS items are passed.
     *
     * Only the passed rows are read and locked, the older ones are deleted and counted as skipped.
     * Changes saved meanwhile get a newer time and are left for the next run.
     *
     * @param AgentRun $run New run
     */
    public static function take( AgentRun $run ) : void
    {
        $query = self::query()->where( 'agent_id', $run->agent_id );

        // the locking read waits for uncommitted changes and returns their latest state
        $rows = ( clone $query )->orderByDesc( 'updated_at' )->limit( self::MAXITEMS )->lockForUpdate()
            ->get( ['changeable_type', 'changeable_id', 'path', 'action', 'updated_at'] );

        if( $rows->isEmpty() ) {
            return;
        }

        $run->items = array_map( fn( object $row ) => [
            // the AI and the admin use the content types
            'type' => (string) ( array_search( $row->changeable_type, self::MODELS, true ) ?: $row->changeable_type ),
            'id' => (string) $row->changeable_id,
            'path' => isset( $row->path ) ? (string) $row->path : null,
            'action' => (string) $row->action,
        ], array_values( array_reverse( $rows->all() ) ) );

        // the read rows are the newest ones, so all rows up to the newest read one are passed or skipped,
        // also the rows of bulk changes sharing one time, so they don't start a run for every MAXITEMS items;
        // changes saved meanwhile within the same second are counted as skipped and not passed to the next run
        $deleted = ( clone $query )->where( 'updated_at', '<=', $rows->first()->updated_at )->delete();
        $run->skipped = max( 0, $deleted - $rows->count() );
    }


    /**
     * Returns a new query for the collected changes.
     */
    private static function query() : Builder
    {
        return DB::connection()->table( 'cms_agent_changes' );
    }
}
