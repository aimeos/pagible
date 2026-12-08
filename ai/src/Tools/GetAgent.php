<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Tools;

use Aimeos\Cms\Agents\Manager;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Request;


#[IsReadOnly]
#[Name('get-agent')]
#[Title('Get an AI agent by ID')]
#[Description('Retrieves a single AI agent by its ID including its instructions, prompt, schedule, triggering events and the editor it acts as. Pass "runs" to also get its latest runs, newest first, with status, trigger, times and token usage. The answer, tool calls, changed items and error are only returned for runs which acted as you.')]
class GetAgent extends Tool
{
    protected const PERMISSIONS = ['agent:view'];


    /**
     * Get the tool's input schema.
     *
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public function schema( JsonSchema $schema ) : array
    {
        return [
            'id' => $schema->string()
                ->description( 'The UUID of the agent to retrieve.' )
                ->required(),
            'runs' => $schema->integer()
                ->min( 0 )
                ->max( Manager::MAX_RUNS )
                ->description( 'Maximum number of runs to return, none by default.' )
                ->default( 0 ),
            'offset' => $schema->integer()
                ->min( 0 )
                ->description( 'Number of runs to skip for paging.' )
                ->default( 0 ),
        ];
    }


    /**
     * Handle the tool request.
     */
    protected function run( Request $request ) : ResponseFactory
    {
        $v = $request->validate( [
            'id' => 'required|string|max:36',
            'runs' => 'integer|min:0|max:' . Manager::MAX_RUNS,
            'offset' => 'integer|min:0',
        ], [
            'id.required' => 'You must specify the ID of the agent to retrieve.',
        ] );

        if( !$agent = Manager::get( $v['id'] ) ) {
            return Response::structured( ['error' => 'Agent not found.'] );
        }

        // the latest run loaded by the appended fields contains private fields of other users
        $result = $agent->append( ['last_run_at', 'last_status', 'busy'] )->makeHidden( 'latestRun' )->toArray();

        if( $limit = (int) ( $v['runs'] ?? 0 ) ) {
            $result['runs'] = Manager::runs( $v['id'], $request->user(), $limit, (int) ( $v['offset'] ?? 0 ) )->toArray();
        }

        return Response::structured( $result );
    }
}
