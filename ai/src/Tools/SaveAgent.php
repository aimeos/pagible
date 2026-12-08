<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Tools;

use Aimeos\Cms\Agents\Manager;
use Aimeos\Cms\Exceptions\PermissionException;
use Aimeos\Cms\Models\Agent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Request;


#[Name('save-agent')]
#[Title('Add or update an AI agent')]
#[Description('Adds an AI agent or updates the agent passed by ID. Agents run a prompt as task on a cron schedule, after content changes (events) or when started by run-agent. You become the editor the agent acts as, with your permissions.
Changes of agents are saved as drafts by the editor "AI draft" unless "publish" is enabled, then agents can publish the pages and elements they changed themselves. Omitted fields of existing agents are kept.')]
class SaveAgent extends Tool
{
    protected const PERMISSIONS = ['agent:save'];


    /**
     * Get the tool's input schema.
     *
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public function schema( JsonSchema $schema ) : array
    {
        return [
            'id' => $schema->string()
                ->description( 'UUID of the agent to update, omit to add a new agent.' ),
            'name' => $schema->string()
                ->description( 'Name of the agent, required for new agents.' ),
            'prompt' => $schema->string()
                ->description( 'Task the agent performs in each run, required for new agents.' ),
            'instructions' => $schema->string()
                ->description( 'Additional instructions, e.g. the role, tone or rules of the agent.' ),
            'status' => $schema->boolean()
                ->description( 'Enables the scheduled and event triggered runs.' ),
            'publish' => $schema->boolean()
                ->description( 'Allows the agent to publish the pages and elements it changed itself. Requires the permission to publish pages.' ),
            'schedule' => $schema->string()
                ->nullable()
                ->description( 'Cron expression of the scheduled runs in the server time zone, e.g. "0 6 * * 1" for Mondays at 6:00, or null for none.' ),
            'events' => $schema->array()
                ->items( $schema->string()->enum( Agent::EVENTS ) )
                ->description( 'Content changes triggering the agent, e.g. ["page.published"]. The changed items are passed to the run.' ),
            'parent_id' => $schema->string()
                ->nullable()
                ->description( 'UUID of the page whose subtree changes trigger the agent, only page events are used then. Null for all items.' ),
        ];
    }


    /**
     * Handle the tool request.
     */
    protected function run( Request $request ) : ResponseFactory
    {
        $v = $request->validate( [
            'id' => 'nullable|string|max:36',
            'name' => 'string|max:100',
            'prompt' => 'string|max:10000',
            'instructions' => 'nullable|string|max:10000',
            'status' => 'boolean',
            'publish' => 'boolean',
            'schedule' => 'nullable|string|max:100',
            'events' => 'array|max:20',
            'events.*' => 'string|max:30',
            'parent_id' => 'nullable|string|max:36',
        ] );

        $input = Arr::except( $v, 'id' );
        $agent = Manager::save( $v['id'] ?? null, $input, $request->user() ?? throw new PermissionException( 'Insufficient permissions' ) );

        return Response::structured( $agent->toArray() );
    }
}
