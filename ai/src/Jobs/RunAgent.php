<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Jobs;

use Aimeos\Cms\AiClient;
use Aimeos\Cms\AiError;
use Aimeos\Cms\Agents\Dispatcher;
use Aimeos\Cms\Agents\Runner;
use Aimeos\Cms\Exception;
use Aimeos\Cms\Models\AgentRun;
use Aimeos\Cms\Tenancy;
use Aimeos\Cms\Utils;
use Aimeos\Prisma\Exceptions\PrismaException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;


/**
 * Runs an AI agent as its owner.
 *
 * Agents are only started if they aren't running already (see Dispatcher), the number of workers of the agent queue limits
 * the runs of all agents. Rate limit, overload and connection errors are retried with growing delays,
 * other errors fail at once. Agents are switched off after Dispatcher::MAXFAILURES failed runs in a row.
 */
class RunAgent implements ShouldQueue
{
    use ActsAsUser;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;


    /**
     * Seconds added to the time of the provider calls for storing the results.
     */
    private const MARGIN = 60;

    /**
     * Retry delays in seconds.
     */
    private const BACKOFF = [60, 300, 900];

    /**
     * Number of attempts, provider errors are retried after the back-off delays.
     */
    private const TRIES = 4;


    /**
     * @var array<int, int> Retry delays, see BACKOFF
     */
    public array $backoff = self::BACKOFF;

    /**
     * Runs exceeding the timeout fail instead of being retried without limit.
     */
    public bool $failOnTimeout = true;

    /**
     * Number of attempts, see TRIES.
     */
    public int $tries = self::TRIES;

    /**
     * Seconds the run may take.
     */
    public int $timeout;


    /**
     * @param string $runId Run UUID
     * @param string $tenant Tenant ID
     */
    public function __construct( public string $runId, public string $tenant )
    {
        $this->timeout = self::duration();
        $this->onConnection( Utils::queue() )->onQueue( (string) config( 'cms.ai.agents.queue' ) ?: null );
    }


    /**
     * Returns the seconds a run may take, zero for no limit.
     */
    public static function duration() : int
    {
        // zero means no limit and must not become the margin
        return ( $duration = AiClient::duration( AiClient::steps() ) ) > 0 ? $duration + self::MARGIN : 0;
    }


    /**
     * Returns the seconds all attempts of a run may take including the back-off delays.
     *
     * Runs without time limit (zero duration) only count the back-off delays.
     */
    public static function maxtime() : int
    {
        return self::TRIES * self::duration() + array_sum( self::BACKOFF );
    }


    /**
     * Marks the run as failed, notifies the owner and switches the agent off after too many failures.
     *
     * @param \Throwable $e Error
     */
    public function failed( \Throwable $e ) : void
    {
        Tenancy::run( $this->tenant, function() use ( $e ) {
            if( $run = AgentRun::find( $this->runId ) ) {
                Dispatcher::failed( $run, $this->message( $e ) );
            }
        } );
    }


    /**
     * Runs the agent as its owner.
     */
    public function handle() : void
    {
        try
        {
            Tenancy::run( $this->tenant, function() {
                $run = AgentRun::with( 'agent' )->find( $this->runId );
                $agent = $run?->agent;

                // deleted or marked as lost after queuing
                if( !$run || !$agent || $run->status !== AgentRun::RUNNING ) {
                    return;
                }

                // runs queued before the agent was switched off are dropped
                if( !$agent->status && $run->trigger !== AgentRun::MANUAL ) {
                    $run->delete();
                    return;
                }

                $this->model = $agent->user_type;
                $this->guard = $agent->guard;
                $this->userId = $agent->user_id;

                // the agent acts as the user who saved it last, also if saved after queuing
                if( $run->forceFill( ['user_id' => $agent->user_id] )->isDirty() ) {
                    $this->transition( $run );
                }

                try
                {
                    $this->acting( fn() => Runner::run( $agent, $run ) );
                    $run->forceFill( ['status' => AgentRun::DONE, 'finished_at' => now()] );
                }
                finally
                {
                    // the drafts saved before a failure are shown in the run too
                    $this->transition( $run );
                }
            } );
        }
        catch( \Throwable $e )
        {
            if( $this->sync() ) {
                $this->failed( $e );
            } elseif( AiError::retryable( $e ) ) {
                // retried by the queue with back-off
                throw $e;
            } else {
                $this->fail( $e );
            }
        }
    }


    /**
     * Returns the error message stored in the run without internal details.
     *
     * @param \Throwable $e Error
     * @return string Error message
     */
    protected function message( \Throwable $e ) : string
    {
        if( $e instanceof PrismaException ) {
            return AiError::message( $e );
        }

        if( $e instanceof Exception ) {
            return AiError::redact( $e->getMessage() );
        }

        AiError::log( 'Agent run failed', $e, ['run' => $this->runId, 'tenant' => $this->tenant] );
        return __( 'The agent failed' );
    }


    /**
     * Saves the changed attributes of the run only if it's still running.
     *
     * Runs which failed or finished already are left unchanged.
     *
     * @param AgentRun $run Run with changed attributes
     */
    protected function transition( AgentRun $run ) : void
    {
        if( !$run->isDirty() ) {
            return;
        }

        AgentRun::whereKey( $run->id )->where( 'status', AgentRun::RUNNING )->update( $run->getDirty() );
        // the changes are only sent once, also if the run isn't running any more
        $run->syncOriginal();
    }


    /**
     * Tests if the job runs synchronously.
     *
     * @return bool TRUE if synchronous
     */
    protected function sync() : bool
    {
        return !$this->job || $this->job instanceof SyncJob;
    }
}
