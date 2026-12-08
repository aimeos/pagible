<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Agents\Dispatcher;
use Aimeos\Cms\Concerns\Tenants;
use Aimeos\Cms\DB;
use Aimeos\Cms\Exception;
use Aimeos\Cms\Models\Agent;
use Aimeos\Cms\Models\AgentRun;
use Aimeos\Cms\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;


/**
 * Starts the scheduled agents and the agents triggered by changes.
 */
class Agents extends Command
{
    use Tenants;

    /**
     * Seconds after which an unfinished run is lost, long queues delay runs for hours.
     *
     * Runs of crashed workers aren't lost because the queue hands out their jobs again.
     * Must be far above the time all attempts of a job may take (RunAgent::duration() and its back-off).
     */
    private const LOST = 86400;

    /**
     * Maximum minutes of missed schedules caught up, e.g. after skipped calls of the command.
     */
    private const CATCHUP = 60;

    /**
     * Command name
     */
    protected $signature = 'cms:agents
        {--tenant= : Only start the agents of this tenant, use --tenant= for the default (empty) tenant}';

    /**
     * Command description
     */
    protected $description = 'Starts the scheduled AI agents and the ones triggered by content changes';


    /**
     * Execute command
     */
    public function handle() : int
    {
        if( !Dispatcher::enabled() ) {
            return self::SUCCESS;
        }

        $tenant = null;

        // all tenants are processed by set-based queries unless stancl or the option restricts them
        if( Tenancy::managed() || $this->option( 'tenant' ) !== null )
        {
            if( ( $tenants = $this->tenants( ['cms_agents'] ) ) === null ) {
                return self::FAILURE;
            }

            $tenant = (string) reset( $tenants );
        }

        // runs are lost after a day, checking once an hour is enough
        if( now()->minute < Dispatcher::interval() ) {
            $this->lost( $tenant );
        }

        $this->schedules( $tenant );
        $this->changes( $tenant );

        return self::SUCCESS;
    }


    /**
     * Starts the agents whose collected changes are ready.
     *
     * Changes are ready if none were made for "debounce" seconds or the oldest one waits
     * for "mininterval" minutes. Running agents collect further changes.
     *
     * @param string|null $tenant Tenant ID or NULL for all tenants
     */
    protected function changes( ?string $tenant ) : void
    {
        $debounce = now()->subSeconds( max( 0, (int) config( 'cms.ai.agents.debounce', 120 ) ) );
        $wait = now()->subMinutes( Dispatcher::mininterval() );

        $groups = DB::connection()->table( 'cms_agent_changes' )
            ->when( $tenant !== null, fn( $q ) => $q->where( 'tenant_id', $tenant ) )
            ->groupBy( 'tenant_id', 'agent_id' )
            ->havingRaw( 'MAX(updated_at) <= ? OR MIN(created_at) <= ?', [$debounce, $wait] )
            ->get( ['tenant_id', 'agent_id'] );

        $agents = Agent::withoutTenancy()->whereKey( $groups->pluck( 'agent_id' )->all() )->get()->keyBy( 'id' );

        foreach( $groups as $group )
        {
            $this->safely( (string) $group->tenant_id, fn() => Tenancy::run( (string) $group->tenant_id, function() use ( $group, $agents ) {
                $agent = $agents->get( (string) $group->agent_id );
                $query = DB::connection()->table( 'cms_agent_changes' )->where( 'agent_id', $group->agent_id );
                $events = $agent?->status ? (array) $agent->events : [];

                // changes collected before the agent was switched off or its events were changed are dropped
                foreach( ( clone $query )->distinct()->get( ['item_type', 'item_action'] ) as $row )
                {
                    if( !in_array( $row->item_type . '.' . $row->item_action, $events, true ) ) {
                        ( clone $query )->where( 'item_type', $row->item_type )->where( 'item_action', $row->item_action )->delete();
                    }
                }

                if( $agent?->status && ( clone $query )->exists() ) {
                    Dispatcher::start( $agent, AgentRun::EVENT );
                }
            } ) );
        }
    }


    /**
     * Fails the runs whose jobs were lost, e.g. by clearing the queue, which would block their agents forever.
     *
     * @param string|null $tenant Tenant ID or NULL for all tenants
     */
    protected function lost( ?string $tenant ) : void
    {
        $runs = AgentRun::withoutTenancy()
            ->when( $tenant !== null, fn( Builder $q ) => $q->where( 'tenant_id', $tenant ) )
            ->where( 'status', AgentRun::RUNNING )
            ->where( 'created_at', '<', now()->subSeconds( self::LOST ) )
            ->get();

        foreach( $runs as $run ) {
            $this->safely( $run->tenant_id, fn() => Tenancy::run( $run->tenant_id, fn() => Dispatcher::failed( $run, __( 'The agent run was lost' ) ) ) );
        }
    }


    /**
     * Starts the agents whose schedule was due since the last call of the command.
     *
     * Schedules due during late or skipped calls are caught up for one hour, each agent runs once at most.
     * Runs missed while the agent is busy or the daily limit is reached aren't caught up.
     *
     * @param string|null $tenant Tenant ID or NULL for all tenants
     */
    protected function schedules( ?string $tenant ) : void
    {
        $now = now();
        $key = 'cms:agents:schedules:' . ( $tenant ?? '*' );
        $min = $now->copy()->startOfMinute()->subMinutes( self::CATCHUP );
        $checked = Cache::get( $key );

        $last = is_string( $checked )
            ? Carbon::parse( $checked )->max( $min )
            : $now->copy()->startOfMinute()->subMinutes( Dispatcher::interval() );

        $agents = Agent::withoutTenancy()
            ->when( $tenant !== null, fn( Builder $q ) => $q->where( 'tenant_id', $tenant ) )
            ->active()
            ->whereNotNull( 'schedule' )
            // the job loads the whole agent itself
            ->get( ['id', 'tenant_id', 'status', 'schedule', 'user_id'] )
            ->filter( fn( Agent $agent ) => ( $next = $agent->nextRun( $last ) ) !== null && $next <= $now );

        foreach( $agents as $agent ) {
            $this->safely( $agent->tenant_id, fn() => Tenancy::run( $agent->tenant_id, fn() => Dispatcher::start( $agent, AgentRun::SCHEDULE ) ) );
        }

        // the next call starts the agents due after this one
        // without expiry, the window after longer outages is limited by CATCHUP
        Cache::forever( $key, $now->toIso8601String() );
    }


    /**
     * Executes the callback and logs errors, so one tenant can't block the others.
     *
     * Busy agents and reached daily limits aren't errors, the agents are started later or skipped.
     *
     * @param string $tenant Tenant ID
     * @param \Closure(): mixed $fn Callback
     */
    protected function safely( string $tenant, \Closure $fn ) : void
    {
        try {
            $fn();
        } catch( Exception $e ) {
            // the agent is busy or the daily limit is reached
        } catch( \Throwable $e ) {
            Log::error( 'Starting agents failed', ['tenant' => $tenant, 'message' => $e->getMessage()] );
            $this->error( $e->getMessage() );
        }
    }
}
