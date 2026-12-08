<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Agents\Collector;
use Aimeos\Cms\Agents\Dispatcher;
use Aimeos\Cms\Concerns\Tenants;
use Aimeos\Cms\Exception;
use Aimeos\Cms\Models\Agent;
use Aimeos\Cms\Models\AgentRun;
use Aimeos\Cms\Scopes\Tenancy as TenancyScope;
use Aimeos\Cms\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;


/**
 * Starts the scheduled agents and the agents triggered by changes.
 */
class Agents extends Command
{
    use Tenants;


    /**
     * Maximum minutes runs missed by a stopped or delayed scheduler are caught up.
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
        if( now()->minute < self::interval() ) {
            $this->lost( $tenant );
        }

        $this->schedules( $tenant );
        $this->changes( $tenant );

        return self::SUCCESS;
    }


    /**
     * Returns the minutes between the calls of the "cms:agents" command.
     *
     * The value is rounded down to a divisor of 60, otherwise the cron expression running every n minutes
     * has a shorter gap at the full hour than between the other calls.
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
     * Starts the agents whose collected changes are ready.
     *
     * Running agents collect further changes, see Collector::ready().
     *
     * @param string|null $tenant Tenant ID or NULL for all tenants
     */
    protected function changes( ?string $tenant ) : void
    {
        // saving or switching off agents drops the changes they don't listen to anymore
        $this->start( $this->agents( $tenant )->whereIn( 'id', Collector::ready( $tenant ) )->get(), AgentRun::EVENT );
    }


    /**
     * Fails the lost runs, also of inactive or manual-only agents which aren't started anymore.
     *
     * @param string|null $tenant Tenant ID or NULL for all tenants
     */
    protected function lost( ?string $tenant ) : void
    {
        $runs = AgentRun::withoutTenancy()
            ->when( $tenant !== null, fn( Builder $q ) => $q->where( 'tenant_id', $tenant ) )
            ->where( 'status', AgentRun::RUNNING )
            ->where( 'created_at', '<', Dispatcher::lostBefore() )
            ->get( ['id', 'tenant_id', 'agent_id'] );

        foreach( $runs as $run )
        {
            try {
                Tenancy::run( $run->tenant_id, fn() => Dispatcher::failed( $run, __( 'The agent run was lost' ) ) );
            } catch( \Throwable $e ) {
                Log::error( 'Failing lost agent runs failed', ['run' => $run->id, 'tenant' => $run->tenant_id, 'message' => $e->getMessage()] );
                $this->error( $e->getMessage() );
            }
        }
    }


    /**
     * Returns the query of the active agents of the tenant or all tenants.
     *
     * Only the columns needed to start the agents are fetched, the job loads the whole agent itself.
     * Running agents are left out, so they aren't tried again every minute.
     *
     * @param string|null $tenant Tenant ID or NULL for all tenants
     * @return Builder<Agent> Agent query
     */
    protected function agents( ?string $tenant ) : Builder
    {
        $before = Dispatcher::lostBefore();

        return Agent::withoutTenancy()
            ->when( $tenant !== null, fn( Builder $q ) => $q->where( 'tenant_id', $tenant ) )
            ->active()
            // busy agents would fail to start, lost runs are failed by the next start
            ->whereDoesntHave( 'runs', fn( Builder $q ) => $q->withoutGlobalScope( TenancyScope::class )
                ->where( 'status', AgentRun::RUNNING )->where( 'created_at', '>=', $before ) )
            // partial models, Dispatcher::start() must only use these columns
            ->select( ['id', 'tenant_id', 'schedule', 'user_id'] );
    }


    /**
     * Starts the agents whose schedule is due.
     *
     * The next run of the due agents is advanced, also if they are busy or the daily limit is reached, so these runs
     * aren't caught up. Runs missed by a stopped or delayed scheduler are started if they were due within CATCHUP minutes.
     *
     * @param string|null $tenant Tenant ID or NULL for all tenants
     */
    protected function schedules( ?string $tenant ) : void
    {
        $due = [];
        $now = now();
        $since = $now->copy()->subMinutes( self::CATCHUP );

        $agents = Agent::withoutTenancy()
            ->when( $tenant !== null, fn( Builder $q ) => $q->where( 'tenant_id', $tenant ) )
            ->active()
            ->where( 'next_run_at', '<=', $now )
            // partial models, Dispatcher::start() must only use these columns
            ->get( ['id', 'tenant_id', 'schedule', 'user_id', 'next_run_at'] );

        foreach( $agents as $agent )
        {
            // NULL for schedules stored without validation, which are invalid or never due
            $next = $agent->nextRun( $now );

            // without touching updated_at which counts the failures, agents saved meanwhile keep their next run
            // and agents advanced by an overlapping command call aren't started twice
            $updated = Agent::withoutTenancy()->whereKey( $agent->id )->where( 'next_run_at', $agent->next_run_at )
                ->toBase()->update( ['next_run_at' => $next] );

            if( $updated && $next && $agent->next_run_at?->gte( $since ) ) {
                $due[] = $agent;
            }
        }

        $this->start( $due, AgentRun::SCHEDULE );
    }


    /**
     * Starts the agents in their tenants and logs errors, so one agent or tenant can't block the others.
     *
     * Busy agents and reached daily limits aren't errors, the agents are started later or skipped.
     *
     * @param iterable<Agent> $agents Agents to start
     * @param string $trigger Trigger of the runs, i.e. "schedule" or "event"
     */
    protected function start( iterable $agents, string $trigger ) : void
    {
        $limited = [];

        foreach( $agents as $agent )
        {
            try {
                // limited tenants are skipped, Dispatcher::start() checks again if the limit is reached meanwhile
                if( $limited[$agent->tenant_id] ??= Tenancy::run( $agent->tenant_id, fn() => Dispatcher::limited() ) ) {
                    continue;
                }

                Tenancy::run( $agent->tenant_id, fn() => Dispatcher::start( $agent, $trigger ) );
            } catch( Exception $e ) {
                // the agent is busy, deleted meanwhile or the daily limit is reached
                Log::debug( 'Agent not started', ['agent' => $agent->id, 'tenant' => $agent->tenant_id, 'message' => $e->getMessage()] );
            } catch( \Throwable $e ) {
                Log::error( 'Starting agents failed', ['agent' => $agent->id, 'tenant' => $agent->tenant_id, 'message' => $e->getMessage()] );
                $this->error( $e->getMessage() );
            }
        }
    }
}
