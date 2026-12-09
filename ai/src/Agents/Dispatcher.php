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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;


/**
 * Starts agent runs within the daily run limit of the tenant and records failed runs.
 */
final class Dispatcher
{
    /**
     * Failed runs in a row since the agent was saved after which it's switched off.
     */
    public const MAXFAILURES = 3;

    /**
     * Seconds after which an unfinished run is lost, long queues delay runs for hours.
     *
     * Runs of crashed workers aren't lost because the queue hands out their jobs again.
     * Raised to the time all attempts of a job may take if longer, see RunAgent::maxtime().
     */
    private const LOST = 86400;


    /**
     * Tests if agents are enabled.
     */
    public static function enabled() : bool
    {
        return (bool) config( 'cms.ai.agents.enabled', false );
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

        $disable = self::exhausted( $agent );

        if( $disable ) {
            // also drops the collected changes
            $agent->update( ['status' => false] );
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
     * Returns the time before which unfinished runs are lost.
     */
    public static function lostBefore() : Carbon
    {
        return now()->subSeconds( max( self::LOST, RunAgent::maxtime() ) );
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
        [$run, $lost] = DB::connection()->transaction( function() use ( $agent, $trigger ) {
            if( !Agent::whereKey( $agent->id )->lockForUpdate()->first( ['id'] ) ) {
                throw new Exception( __( 'Agent not found' ) );
            }

            // runs whose job was lost, e.g. by clearing the queue, would block the agent forever
            $before = self::lostBefore();
            [$lost, $running] = $agent->runs()->where( 'status', AgentRun::RUNNING )->get( ['id', 'agent_id', 'created_at'] )
                ->partition( fn( AgentRun $run ) => (bool) $run->created_at?->lt( $before ) );

            if( $running->isNotEmpty() ) {
                throw new Exception( __( 'The agent is already running' ) );
            }

            if( self::limited() ) {
                throw new Exception( __( 'The maximum number of agent runs for today is reached' ) );
            }

            $run = new AgentRun( ['trigger' => $trigger, 'user_id' => $agent->user_id] );
            $run->agent_id = (string) $agent->id;
            Collector::take( $run );
            $run->save();

            return [$run, $lost];
        } );

        // after the commit, so the owner isn't notified if starting fails
        foreach( $lost as $lostRun ) {
            self::failed( $lostRun, __( 'The agent run was lost' ) );
        }

        $job = new RunAgent( (string) $run->id, $run->tenant_id );

        try {
            dispatch( $job );
        } catch( \Throwable $e ) {
            // a run without job would block the agent until it's lost
            self::failed( $run, __( 'The agent run couldn\'t be queued' ) );
            throw $e;
        }

        // sync queues finish or delete the run before
        return config( "queue.connections.{$job->connection}.driver" ) === 'sync' ? ( $run->fresh() ?? $run ) : $run;
    }


    /**
     * Tests if the active agent failed too often in a row since it was saved.
     *
     * @param Agent $agent Agent of the failed run
     * @return bool TRUE if the last MAXFAILURES runs failed
     */
    private static function exhausted( Agent $agent ) : bool
    {
        if( !$agent->status ) {
            return false;
        }

        // saving the agent starts counting the failures again, running runs haven't failed (yet)
        $statuses = $agent->runs()->where( 'created_at', '>=', $agent->updated_at )->where( 'status', '!=', AgentRun::RUNNING )
            ->orderByDesc( 'created_at' )->orderByDesc( 'id' )->limit( self::MAXFAILURES )->pluck( 'status' );

        return $statuses->count() === self::MAXFAILURES && $statuses->every( fn( $status ) => $status === AgentRun::FAILED );
    }
}
