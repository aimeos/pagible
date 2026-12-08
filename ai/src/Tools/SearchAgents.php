<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Tools;

use Aimeos\Cms\Agents\Manager;
use Aimeos\Cms\Models\Agent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Request;


#[IsReadOnly]
#[Name('search-agents')]
#[Title('List the AI agents')]
#[Description('Lists the AI agents of the site with their schedule, triggering events, status and the result of the last run. Use get-agent for the instructions, prompt and run history.')]
class SearchAgents extends Tool
{
    protected const PERMISSIONS = ['agent:view'];


    /**
     * Get the tool's input schema.
     *
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public function schema( JsonSchema $schema ) : array
    {
        return [];
    }


    /**
     * Handle the tool request.
     */
    protected function run( Request $request ) : ResponseFactory
    {
        $agents = Manager::search()->map( fn( Agent $agent ) => $agent->only( [
            'id', 'status', 'name', 'publish', 'schedule', 'events', 'parent_id', 'next_run_at', 'last_run_at', 'last_status', 'editor', 'busy',
        ] ) );

        return Response::structured( ['agents' => $agents->all()] );
    }
}
