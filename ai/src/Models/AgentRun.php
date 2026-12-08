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
 * @property string $status
 * @property string $trigger
 * @property int $skipped
 * @property list<array{type: string, id: string, path?: string|null, action: string}>|null $items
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

    public const RUNNING = 'running';
    public const DONE = 'done';
    public const FAILED = 'failed';

    public const SCHEDULE = 'schedule';
    public const EVENT = 'event';
    public const MANUAL = 'manual';

    public const UPDATED_AT = null;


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
            'skipped' => 'integer',
            'items' => 'array',
            'steps' => 'array',
            'usage' => 'array',
            'finished_at' => 'datetime',
        ];
    }
}
