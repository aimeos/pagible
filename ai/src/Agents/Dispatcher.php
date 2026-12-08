<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Agents;

use Aimeos\Cms\AiError;
use Aimeos\Cms\DB;
use Aimeos\Cms\Exception;
use Aimeos\Cms\Jobs\RunAgent;
use Aimeos\Cms\Models\Agent;
use Aimeos\Cms\Models\AgentRun;
use Aimeos\Cms\Notifications\AgentFailed;
use Illuminate\Support\Facades\Notification;


/**
 * Starts agent runs within the daily run limit of the tenant and records failed runs.
 */
final class Dispatcher
{
    /**
     * Tests if agents are enabled.
     */
    public static function enabled() : bool
    {
        return (bool) config( 'cms.ai.agents.enabled', false );
    }


    /**
     * Returns the minutes between the calls of the "cms:agents" command.
     *
     * The value is rounded down to a divisor of 60, otherwise the cron expression running every n minutes
     * has a shorter gap at the full hour and the time windows of the checked schedules overlap, starting agents twice.
     */
    public static function interval() : int
    {
        $interval = min( 60, max( 1, (int) config( 'cms.ai.agents.interval', 1 ) ) );

        while( 60 % $interval ) {
            $interval--;
        }

        return $interval;
    }


    /**
     * Returns the minimum minutes between scheduled runs, also the maximum wait for collected changes.
     */
    public static function mininterval() : int
    {
        return max( 1, (int) config( 'cms.ai.agents.mininterval', 15 ) );
    }


    /**
     * Marks the running run as failed, notifies the owner and switches the agent off after too many failures.
     *
     * @param AgentRun $run Failed run
     * @param string $error Error message shown to the editors
     */
    public static function failed( AgentRun $run, string $error ) : void
    {
        // the run finished or failed already
        $updated = AgentRun::whereKey( $run->id )->where( 'status', AgentRun::RUNNING )
            ->update( ['status' => AgentRun::FAILED, 'error' => $error, 'finished_at' => now()] );

        if( !$updated || !( $agent = Agent::find( $run->agent_id ) ) ) {
            return;
        }

        // saving the agent starts counting the failures again
        $max = max( 1, (int) config( 'cms.ai.agents.maxfailures', 3 ) );
        $statuses = $agent->runs()->where( 'created_at', '>=', $agent->updated_at )
            ->orderByDesc( 'created_at' )->orderByDesc( 'id' )->limit( $max )->pluck( 'status' );
        $disable = $agent->status && $statuses->count() === $max && $statuses->every( fn( $status ) => $status === AgentRun::FAILED );

        if( $disable ) {
            Agent::whereKey( $agent->id )->update( ['status' => 0] );
        }

        if( filter_var( $agent->editor, FILTER_VALIDATE_EMAIL ) )
        {
            try {
                Notification::route( 'mail', $agent->editor )->notify( new AgentFailed( $agent->name, $error, $disable ) );
            } catch( \Throwable $e ) {
                AiError::log( 'Agent failure notification failed', $e, ['agent' => $agent->id] );
            }
        }
    }


    /**
     * Tests if the daily run limit of the current tenant is reached.
     *
     * Concurrent starts of different agents may exceed the limit by a few runs.
     */
    public static function limited() : bool
    {
        $max = max( 0, (int) config( 'cms.ai.agents.maxruns', 100 ) );
        return $max > 0 && AgentRun::where( 'created_at', '>=', today() )->count() >= $max;
    }


    /**
     * Starts the agent and passes the collected changes to the run.
     *
     * @param Agent $agent Agent to run
     * @param string $trigger Trigger of the run, i.e. "schedule", "event" or "manual"
     * @return AgentRun Started run
     * @throws Exception If agents are disabled, the agent was deleted, runs already or the daily limit is reached
     * @throws \Throwable If the run can't be queued, the run is marked as failed
     */
    public static function start( Agent $agent, string $trigger ) : AgentRun
    {
        if( !self::enabled() ) {
            throw new Exception( __( 'Agents are disabled' ) );
        }

        // the locked agent row prevents two runs started at the same time
        $run = DB::connection()->transaction( function() use ( $agent, $trigger ) {
            if( !Agent::whereKey( $agent->id )->lockForUpdate()->first( ['id'] ) ) {
                throw new Exception( __( 'Agent not found' ) );
            }

            if( $agent->runs()->where( 'status', AgentRun::RUNNING )->exists() ) {
                throw new Exception( __( 'The agent is already running' ) );
            }

            if( self::limited() ) {
                throw new Exception( __( 'The maximum number of agent runs for today is reached' ) );
            }

            $run = new AgentRun( ['trigger' => $trigger, 'user_id' => $agent->user_id] );
            $run->agent_id = (string) $agent->id;
            self::takeChanges( $run );
            $run->save();

            return $run;
        } );

        try {
            RunAgent::dispatch( (string) $run->id, $run->tenant_id );
        } catch( \Throwable $e ) {
            // a run without job would block the agent until it's lost
            self::failed( $run, __( 'The agent run couldn\'t be queued' ) );
            throw $e;
        }

        // sync queues finish or delete the run before
        return $run->fresh() ?? $run;
    }


    /**
     * Moves the collected changes of the agent into the run, the newest "maxitems" items are passed.
     *
     * The read rows are locked, so changes saved meanwhile wait for the run to start and are passed to the next run.
     *
     * @param AgentRun $run New run
     */
    private static function takeChanges( AgentRun $run ) : void
    {
        $query = DB::connection()->table( 'cms_agent_changes' )
            ->where( 'agent_id', $run->agent_id );

        // the locking read waits for uncommitted changes and returns their latest state
        $rows = ( clone $query )->orderByDesc( 'updated_at' )->lockForUpdate()
            ->get( ['item_type', 'item_id', 'item_path', 'item_action'] );

        if( $rows->isEmpty() ) {
            return;
        }

        $max = max( 1, (int) config( 'cms.ai.agents.maxitems', 20 ) );

        $run->items = array_map( fn( object $row ) => [
            'type' => (string) $row->item_type,
            'id' => (string) $row->item_id,
            'path' => isset( $row->item_path ) ? (string) $row->item_path : null,
            'action' => (string) $row->item_action,
        ], array_values( array_reverse( $rows->take( $max )->all() ) ) );
        $run->skipped = max( 0, $rows->count() - $max );

        // only the rows read are removed, changes saved in the meantime are left for the next run
        foreach( $rows->groupBy( 'item_type' ) as $type => $items )
        {
            foreach( $items->pluck( 'item_id' )->chunk( DB::IN_SIZE ) as $ids ) {
                ( clone $query )->where( 'item_type', $type )->whereIn( 'item_id', $ids->all() )->delete();
            }
        }
    }
}
