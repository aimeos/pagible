<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Tools;

use Aimeos\Cms\Facades\Pages;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Response;
use Laravel\Mcp\Request;


#[Name('copy-page')]
#[Title('Copy a page with its sub-pages')]
#[Description('Copies a page and all its sub-pages including all language variants to a new position in the page tree. You can place the copy before a sibling, append it to a parent, or make it a root page. Element IDs stay the same, so translations of the copy stay in sync. Paths already in use get the language code appended. Returns the copied page in its source language as a JSON object.')]
class CopyPage extends Tool
{
    protected const PERMISSIONS = ['page:add'];


    /**
     * Handle the tool request.
     */
    protected function run( Request $request ) : \Laravel\Mcp\ResponseFactory
    {
        $v = $request->validate([
            'id' => 'required|string|max:36',
            'parent_id' => 'string|max:36',
            'before_id' => 'string|max:36',
        ], [
            'id.required' => 'You must specify the ID of the page to copy.',
        ] );

        // uses the same limit and key as @throttle(name: "cms-copy") in the GraphQL API
        $limiter = RateLimiter::limiter( 'cms-copy' ) ?? throw new \LogicException( 'Rate limiter "cms-copy" is missing' );
        $limit = $limiter( request() );
        $key = sha1( 'cms-copy' . $limit->key );

        if( RateLimiter::tooManyAttempts( $key, $limit->maxAttempts ) ) {
            throw new \Aimeos\Cms\Exception( __( 'Too many copies, try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn( $key )] ) );
        }

        RateLimiter::hit( $key, $limit->decaySeconds );
        $page = Pages::copy( $v['id'], $request->user(), ref: $v['before_id'] ?? null, parent: $v['parent_id'] ?? null );

        return Response::structured( Presenter::item( $page, true ) );
    }


    /**
     * Get the tool's input schema.
     *
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public function schema( JsonSchema $schema ) : array
    {
        return [
            'id' => $schema->string()
                ->description( 'The UUID of the page to copy.' )
                ->required(),
            'parent_id' => $schema->string()
                ->description( 'ID of the parent page the copy is appended to. Omit to copy as root page unless before_id is set.' ),
            'before_id' => $schema->string()
                ->description( 'ID of a sibling page the copy is inserted before. Takes priority over parent_id positioning.' ),
        ];
    }
}
