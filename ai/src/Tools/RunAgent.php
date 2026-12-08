<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Tools;

use Aimeos\Cms\Agents\Manager;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Request;


#[Name('run-agent')]
#[Title('Start an AI agent now')]
#[Description('Starts the AI agent passed by ID now, also if it\'s switched off. The agent runs in the background as the editor who saved it last; use get-agent with runs to check the result. Fails if the agent is already running or the daily run limit is reached.')]
class RunAgent extends Tool
{
    protected const PERMISSIONS = ['agent:run'];


    /**
     * Get the tool's input schema.
     *
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public function schema( JsonSchema $schema ) : array
    {
        return [
            'id' => $schema->string()
                ->description( 'The UUID of the agent to start.' )
                ->required(),
        ];
    }


    /**
     * Handle the tool request.
     */
    protected function run( Request $request ) : ResponseFactory
    {
        $v = $request->validate( [
            'id' => 'required|string|max:36',
        ], [
            'id.required' => 'You must specify the ID of the agent to start.',
        ] );

        return Response::structured( Manager::run( $v['id'], $request->user() )->toArray() );
    }
}
