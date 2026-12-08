<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Tools;

use Aimeos\Cms\Agents\Manager;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Request;


#[IsDestructive]
#[Name('drop-agent')]
#[Title('Delete AI agents')]
#[Description('Deletes up to 100 AI agents by ID including their run history. This can\'t be undone, use save-agent with status false to switch an agent off instead.')]
class DropAgent extends Tool
{
    protected const PERMISSIONS = ['agent:drop'];


    /**
     * Get the tool's input schema.
     *
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public function schema( JsonSchema $schema ) : array
    {
        return [
            'id' => $schema->array()
                ->items( $schema->string() )
                ->min( 1 )
                ->max( 100 )
                ->description( 'One to 100 agent UUIDs.' )
                ->required(),
        ];
    }


    /**
     * Handle the tool request.
     */
    protected function run( Request $request ) : ResponseFactory
    {
        $v = $request->validate( [
            'id' => 'required|array|min:1|max:100',
            'id.*' => 'string|max:36',
        ], [
            'id.required' => 'You must specify one or more agent IDs.',
        ] );

        return Response::structured( ['deleted' => Manager::drop( $v['id'] )] );
    }
}
