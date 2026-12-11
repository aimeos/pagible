<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Models;

use Aimeos\Cms\Concerns\Connection;
use Aimeos\Cms\Concerns\HasUuids;
use Aimeos\Cms\Concerns\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Run of an AI agent, created when it's started.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $agent_id
 * @property string|null $user_id
 * @property int $status
 * @property string $trigger
 * @property int $skipped
 * @property list<array{type: string, id: string, path?: string|null, action: string}>|null $items
 * @property list<array{type: string, id: string, path: string|null, action: string}>|null $changes
 * @property string|null $output
 * @property list<array<string, mixed>>|null $steps
 * @property string|null $error
 * @property array<string, mixed>|null $usage
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $finished_at
 * @property-read Agent|null $agent
 * @method static \Illuminate\Database\Eloquent\Builder<static> withoutTenancy()
 */
class AgentRun extends Model
{
    use Connection;
    use HasUuids;
    use MassPrunable;
    use Tenancy;

    public const RUNNING = 0;
    public const DONE = 1;
    public const FAILED = 2;

    public const SCHEDULE = 'schedule';
    public const EVENT = 'event';
    public const MANUAL = 'manual';

    public const UPDATED_AT = null;

    /**
     * TRUE if the details of the run are removed because it didn't act as the current user, not stored.
     */
    public bool $restricted = false;

    /**
     * Names of the statuses returned by the APIs.
     */
    private const STATUSES = [self::RUNNING => 'running', self::DONE => 'done', self::FAILED => 'failed'];


    protected $table = 'cms_agent_runs';

    protected $attributes = [
        'status' => self::RUNNING,
        'skipped' => 0,
    ];

    protected $guarded = ['id'];

    protected $hidden = [
        'tenant_id',
        'user_id',
    ];


    /**
     * Returns the agent of the run.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent() : BelongsTo
    {
        return $this->belongsTo( Agent::class );
    }


    /**
     * Tests if the details of the run are removed because it didn't act as the current user.
     */
    public function isRestricted() : bool
    {
        return $this->restricted;
    }


    /**
     * Returns the name of the status, i.e. "running", "done" or "failed".
     */
    public function statusName() : string
    {
        return self::STATUSES[$this->status] ?? throw new \UnexpectedValueException( sprintf( 'Unknown agent run status "%s"', $this->status ) );
    }


    /**
     * Returns the run as array with the name of the status like the GraphQL API.
     *
     * GraphQL doesn't use toArray(), its schema maps the status by @method(name: "statusName").
     *
     * @return array<string, mixed>
     */
    public function toArray() : array
    {
        return array_replace( parent::toArray(), ['status' => $this->statusName()] );
    }


    /**
     * Returns the runs of all tenants older than "cms.ai.agents.retention" days.
     *
     * @return Builder<static>
     */
    public function prunable() : Builder
    {
        $days = max( 1, (int) config( 'cms.ai.agents.retention', 90 ) );
        return static::withoutTenancy()->where( 'created_at', '<', now()->subDays( $days ) );
    }


    /**
     * @return array<string, string>
     */
    protected function casts() : array
    {
        return [
            'status' => 'integer',
            'skipped' => 'integer',
            'items' => 'array',
            'changes' => 'array',
            'steps' => 'array',
            'usage' => 'array',
            'finished_at' => 'datetime',
        ];
    }
}
