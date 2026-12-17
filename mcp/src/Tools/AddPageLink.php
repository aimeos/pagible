<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Tools;

use Aimeos\Cms\Links;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Response;
use Laravel\Mcp\Request;


#[Name('add-page-link')]
#[Title('Create a temporary page access link')]
#[Description('Creates a temporary signed link granting visitors without an account access to a restricted page and optionally all its sub-pages, including the ones created or moved below it later. Returns the absolute URL which must be shared with the visitors. The link is valid for the given number of days; all links can only be revoked together in the admin panel.')]
class AddPageLink extends Tool
{
    protected const PERMISSIONS = ['page:access'];


    /**
     * Handle the tool request.
     */
    protected function run( Request $request ) : \Laravel\Mcp\ResponseFactory
    {
        $v = $request->validate([
            'id' => 'required|string|max:36',
            'lang' => 'nullable|string|cms_lang',
            'descendants' => 'boolean',
            'days' => 'nullable|integer|min:1',
        ], [
            'id.required' => 'You must specify the ID of the page.',
        ] );

        $url = Links::create( $v['id'], $v['lang'] ?? null, (bool) ( $v['descendants'] ?? false ),
            $v['days'] ?? null, $request->user() );

        return Response::structured( ['url' => $url] );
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
                ->description('UUID of the page the link grants access to.')
                ->required(),
            'lang' => $schema->string()
                ->description('ISO language code of the page variant the link opens, e.g. "en" or "pt-BR". Omit for the source language of the page.'),
            'descendants' => $schema->boolean()
                ->description('Also grant access to all sub-pages of the page.')
                ->default( false ),
            'days' => $schema->integer()
                ->min( 1 )
                ->description('Number of days the link is valid. Omit for 7 days, at most 30 days by default.'),
        ];
    }
}
