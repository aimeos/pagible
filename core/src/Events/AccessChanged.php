<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;


/**
 * Announces pages whose access restrictions have changed after commit.
 *
 * Dispatched by PageAccess::set().
 */
final class AccessChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;


    /**
     * @param string $tenant Tenant ID of the pages
     * @param list<string> $pages IDs of the pages whose access restrictions have changed
     * @param list<string>|null $access New access values, NULL for public pages, an empty list for all logged-in users
     * @param string $editor Name of the editor who changed the access
     */
    public function __construct(
        public readonly string $tenant,
        public readonly array $pages,
        public readonly ?array $access,
        public readonly string $editor,
    )
    {
    }
}
