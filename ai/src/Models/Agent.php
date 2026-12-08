<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Models;

use Aimeos\Cms\Agents\Dispatcher;
use Aimeos\Cms\Concerns\Connection;
use Aimeos\Cms\Concerns\HasUuids;
use Aimeos\Cms\Concerns\Tenancy;
use Aimeos\Cms\Exception;
use Aimeos\Cms\Permission;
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
use Illuminate\Support\Str;


/**
 * Tenant-scoped AI agent running instructions on a schedule, after content changes or on demand.
 *
 * @property string $id
 * @property string $tenant_id
 * @property bool $status
 * @property string $name
 * @property string $instructions
 * @property string $prompt
 * @property bool $publish
 * @property string|null $schedule
 * @property list<string> $events
 * @property string|null $parent_id
 * @property-read \Illuminate\Support\Carbon|null $next_run_at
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

    /**
     * Number of scheduled runs checked for the minimum interval.
     */
    private const SAMPLES = 50;

    /**
     * Fixed start of the checked runs, so the result doesn't depend on the current date.
     */
    private const SAMPLESTART = '2026-01-01 00:00:00';


    protected $table = 'cms_agents';

    protected $attributes = [
        'status' => 0,
        'instructions' => '',
        'publish' => false,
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
        'instructions',
        'prompt',
        'publish',
        'schedule',
        'events',
        'parent_id',
    ];


    /**
     * Validates the agent before saving.
     */
    protected static function booted() : void
    {
        static::saving( fn( self $agent ) => $agent->validate() );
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
     * to do what they aren't allowed to. Publishing is switched off if the owner can't publish.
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

        if( $this->publish && !Permission::can( 'page:publish', $user ) ) {
            $this->publish = false;
        }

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

        // pages deleted later only stop triggering the agent
        if( ( $parentId = $this->parent_id ) !== null && $this->isDirty( 'parent_id' )
            && ( !Str::isUuid( $parentId ) || !PageView::whereKey( $parentId )->exists() )
        ) {
            throw new Exception( __( 'Page not found' ) );
        }

        // agents saved before the minimum interval was raised can still be changed and switched off
        if( ( $schedule = (string) $this->schedule ) === '' || !$this->isDirty( 'schedule' ) && !( $this->isDirty( 'status' ) && $this->status ) ) {
            return;
        }

        if( !CronExpression::isValidExpression( $schedule ) ) {
            throw new Exception( __( 'Invalid schedule ":schedule"', ['schedule' => $schedule] ) );
        }

        $min = Dispatcher::mininterval();
        // a fixed start finds short intervals of schedules running only at some hours or days, too
        $dates = ( new CronExpression( $schedule ) )->getMultipleRunDates( self::SAMPLES, self::SAMPLESTART, false, true );

        // valid expressions like "0 0 30 2 *" are never due
        if( count( $dates ) < 2 ) {
            throw new Exception( __( 'Invalid schedule ":schedule"', ['schedule' => $schedule] ) );
        }

        for( $i = 1; $i < count( $dates ); $i++ )
        {
            if( $dates[$i]->getTimestamp() - $dates[$i - 1]->getTimestamp() < $min * 60 ) {
                throw new Exception( __( 'Agents can run every :min minutes at most', ['min' => $min] ) );
            }
        }
    }


    /**
     * @return array<string, string>
     */
    protected function casts() : array
    {
        return [
            'status' => 'boolean',
            'publish' => 'boolean',
            'events' => 'array',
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
     * Returns the time of the next scheduled run if the agent is active.
     *
     * @return Attribute<\Illuminate\Support\Carbon|null, never>
     */
    protected function nextRunAt() : Attribute
    {
        return Attribute::get( fn() => $this->status && $this->schedule ? $this->nextRun() : null );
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
        return Attribute::get( fn() => $this->latestRun?->status );
    }
}
