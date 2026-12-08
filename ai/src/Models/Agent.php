<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Models;

use Aimeos\Cms\Agents\Collector;
use Aimeos\Cms\Concerns\Connection;
use Aimeos\Cms\Concerns\HasUuids;
use Aimeos\Cms\Concerns\Tenancy;
use Aimeos\Cms\Exception;
use Aimeos\Cms\Utils;
use Cron\CronExpression;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;


/**
 * Tenant-scoped AI agent running a prompt on a schedule, after content changes or on demand.
 *
 * @property string $id
 * @property string $tenant_id
 * @property bool $status
 * @property string $name
 * @property string $prompt
 * @property string|null $schedule
 * @property list<string> $events
 * @property \Illuminate\Support\Carbon|null $next_run_at Next due time of the schedule, set when saving and by the "cms:agents" command
 * @property-read \Illuminate\Support\Carbon|null $last_run_at
 * @property-read string|null $last_status
 * @property-read bool $busy
 * @property string $user_id
 * @property string $user_type
 * @property string $guard
 * @property string $editor
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read AgentRun|null $latestRun
 * @method static \Illuminate\Database\Eloquent\Builder<static> withoutTenancy()
 * @method static \Illuminate\Database\Eloquent\Builder<static> active()
 */
class Agent extends Model
{
    use Connection;
    use HasUuids;
    use Tenancy;

    /**
     * Content changes which can trigger agents.
     */
    public const EVENTS = [
        'page.added', 'page.saved', 'page.published', 'page.moved', 'page.dropped', 'page.restored',
        'element.added', 'element.saved', 'element.published', 'element.dropped', 'element.restored',
        'file.added', 'file.saved', 'file.published', 'file.dropped', 'file.restored',
    ];


    protected $table = 'cms_agents';

    protected $attributes = [
        'status' => 0,
        'events' => '[]',
    ];

    protected $hidden = [
        'tenant_id',
        'user_id',
        'user_type',
        'guard',
    ];

    protected $fillable = [
        'status',
        'name',
        'prompt',
        'schedule',
        'events',
    ];


    /**
     * Validates the agent and updates the next run before saving, drops the collected changes it doesn't listen to anymore.
     */
    protected static function booted() : void
    {
        static::saving( function( self $agent ) {
            $agent->validate();

            if( $agent->isDirty( ['status', 'schedule'] ) ) {
                $agent->next_run_at = $agent->status && $agent->schedule ? $agent->nextRun() : null;
            }
        } );

        static::saved( function( self $agent ) {
            // changes were checked against the permissions of the previous owner, see AgentListener::trusted()
            if( $agent->wasChanged( ['status', 'events', 'user_id', 'user_type'] ) ) {
                Collector::drop( $agent );
            }
        } );
    }


    /**
     * Returns the owner the agent acts as.
     *
     * @return Authenticatable|null User or NULL if the user or the user provider of the guard doesn't exist anymore
     */
    public function findOwner() : ?Authenticatable
    {
        $provider = Auth::createUserProvider( config( "auth.guards.{$this->guard}.provider" ) );
        $user = $provider?->retrieveById( $this->user_id );

        // guards without own provider (e.g. Sanctum) may load another model
        return $user && get_class( $user ) === $this->user_type ? $user : null;
    }


    /**
     * Returns the latest run of the agent, which is the running one if the agent is busy.
     *
     * Agents run one at a time, so the order of creation is also the order the runs finished.
     * Eager loading limits the runs per agent by a window function, ofMany() would use MAX() on
     * the UUID key which isn't supported by PostgreSQL and SQL Server.
     *
     * @return HasOne<AgentRun, $this>
     */
    public function latestRun() : HasOne
    {
        return $this->hasOne( AgentRun::class )->orderByDesc( 'created_at' )->orderByDesc( 'id' )->limit( 1 );
    }


    /**
     * Returns the next time the schedule is due.
     *
     * @param \DateTimeInterface|null $after Time after which the run is due, now by default
     * @return Carbon|null Next run time or NULL if the schedule is invalid or never due, e.g. on February 30th
     */
    public function nextRun( ?\DateTimeInterface $after = null ) : ?Carbon
    {
        $tz = (string) config( 'app.timezone' );

        try {
            $date = ( new CronExpression( (string) $this->schedule ) )->getNextRunDate( $after ?? now(), 0, false, $tz );
        } catch( \RuntimeException | \InvalidArgumentException $e ) {
            // impossible or, if stored without validation, invalid expressions
            return null;
        }

        return Carbon::instance( $date );
    }


    /**
     * Sets the user the agent runs as, the user saving the agent.
     *
     * Agents act with the permissions of their owner, so editors can't use agents saved by others
     * to do what they aren't allowed to.
     *
     * @param Authenticatable $user User saving the agent
     * @param string|null $guard Authentication guard of the user, the default guard if NULL
     * @return static Agent for method chaining
     */
    public function owner( Authenticatable $user, ?string $guard = null ) : static
    {
        $this->user_id = (string) $user->getAuthIdentifier();
        $this->user_type = get_class( $user );
        $this->guard = $guard ?? Auth::getDefaultDriver();
        $this->editor = Utils::editor( $user );

        return $this;
    }


    /**
     * Limits the query to the active agents, the status is stored as small integer.
     *
     * @param Builder<static> $query
     */
    public function scopeActive( Builder $query ) : void
    {
        $query->where( 'status', 1 );
    }


    /**
     * Returns the runs of the agent.
     *
     * @return HasMany<AgentRun, $this>
     */
    public function runs() : HasMany
    {
        return $this->hasMany( AgentRun::class );
    }


    /**
     * Validates the agent before saving.
     *
     * @throws Exception If the agent is invalid
     */
    public function validate() : void
    {
        if( empty( $this->user_id ) || empty( $this->user_type ) || empty( $this->guard ) ) {
            throw new Exception( __( 'Agent has no owner' ) );
        }

        if( trim( (string) $this->name ) === '' || trim( (string) $this->prompt ) === '' ) {
            throw new Exception( __( 'Agent name and prompt are required' ) );
        }

        if( $unknown = array_diff( (array) $this->events, self::EVENTS ) ) {
            throw new Exception( __( 'Unknown agent events: :events', ['events' => implode( ', ', $unknown )] ) );
        }

        // valid expressions like "0 0 30 2 *" are never due
        if( ( $schedule = (string) $this->schedule ) !== '' && $this->isDirty( 'schedule' )
            && ( !CronExpression::isValidExpression( $schedule ) || !$this->nextRun() )
        ) {
            throw new Exception( __( 'Invalid schedule ":schedule"', ['schedule' => $schedule] ) );
        }
    }


    /**
     * @return array<string, string>
     */
    protected function casts() : array
    {
        return [
            'status' => 'boolean',
            'events' => 'array',
            'next_run_at' => 'datetime',
        ];
    }


    /**
     * Tests if the agent is running.
     *
     * @return Attribute<bool, never>
     */
    protected function busy() : Attribute
    {
        return Attribute::get( fn() => $this->latestRun?->status === AgentRun::RUNNING );
    }


    /**
     * Returns the time the latest run started.
     *
     * @return Attribute<\Illuminate\Support\Carbon|null, never>
     */
    protected function lastRunAt() : Attribute
    {
        return Attribute::get( fn() => $this->latestRun?->created_at );
    }


    /**
     * Returns the status of the latest run, running, done or failed.
     *
     * @return Attribute<string|null, never>
     */
    protected function lastStatus() : Attribute
    {
        return Attribute::get( fn() => $this->latestRun?->statusName() );
    }
}
