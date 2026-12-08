<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Agents;

use Aimeos\Prisma\Tools\Adapter\Adapter;
use Aimeos\Prisma\Tools\Adapter\Decorator;


/**
 * Doesn't record the versions created by copying pages as changes of the running agent.
 *
 * Copies contain the latest versions of the copied pages, which can be unpublished drafts of other
 * editors, so agents can't publish them. Copies stay drafts which editors review before publishing.
 */
final class Copied extends Decorator
{
    /**
     * Copies the pages without recording the new versions.
     *
     * @param array<string, mixed> $arguments Tool arguments
     * @return string Tool result
     */
    public function __invoke( array $arguments ) : string
    {
        if( !app()->bound( Changes::class ) ) {
            return parent::__invoke( $arguments );
        }

        return app( Changes::class )->ignore( fn() => parent::__invoke( $arguments ) );
    }


    /**
     * Copies don't run concurrently, so changes of other tools are recorded.
     */
    public function isConcurrent() : bool
    {
        return false;
    }


    /**
     * Wraps the copy tools in the list of tools.
     *
     * @param array<int, string|Adapter> $tools MCP tool classes, provider tool names and Prisma tools
     * @return array<int, string|Adapter> Tools with the wrapped copy tools
     */
    public static function wrap( array $tools ) : array
    {
        return array_map( fn( $tool ) => $tool instanceof Adapter && $tool->name() === 'copy-page' ? new self( $tool ) : $tool, $tools );
    }
}
