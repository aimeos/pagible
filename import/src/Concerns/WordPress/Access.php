<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\WordPress;

use Aimeos\Cms\Access as CmsAccess;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Permission;


/**
 * Restricts the pages of private WordPress posts to the Pagible access values of the roles which can read private posts.
 *
 * @phpstan-import-type WpPost from \Aimeos\Cms\Import\WordPress\Reader
 */
trait Access
{
    /** @var array<string, string> Pagible access values by WordPress role from the --role option */
    protected array $roles = [];
    /** @var array<int, string>|string|null Access values of the pages of private posts or why they can't be restricted */
    protected array|string|null $privateAccess = null;


    /**
     * Returns the access values of the pages of private posts or why the pages can't be restricted.
     *
     * WordPress shows private posts to the users of the roles with the "read_private_posts" capability, which are
     * mapped to Pagible access values by the --role option. Roles which don't exist in Pagible are skipped.
     *
     * @return array<int, string>|string Sorted access values or the reason why the pages are disabled instead
     */
    protected function privateAccess(): array|string
    {
        if( $this->privateAccess !== null ) {
            return $this->privateAccess;
        }

        if( !Permission::has( 'access:view' ) ) {
            return $this->privateAccess = "frontend access restrictions aren't set up in Pagible, see Access::using()";
        }

        $roles = $this->reader->privateRoles();
        $values = app( CmsAccess::class )->known( array_unique( array_map( fn( $role ) => $this->roles[$role] ?? $role, $roles ) ) );

        if( !$values ) {
            return $this->privateAccess = 'the roles "' . implode( '", "', $roles ) . '" don\'t exist in Pagible, use --role=<wprole>:<value>';
        }

        return $this->privateAccess = CmsAccess::normalize( $values );
    }


    /**
     * Restricts the page of a private post to the roles which can read private posts.
     *
     * Pages of posts which aren't private any more become public again if they are restricted to the same roles,
     * other access restrictions set in Pagible are kept. The access values of all restricted pages are loaded once,
     * so unchanged access doesn't cause any query.
     *
     * @param WpPost $post
     */
    protected function setAccess( PageView $page, object $post ): void
    {
        // pages can only be restricted to the roles if access restrictions are set up
        if( !is_array( $private = $this->privateAccess() ) ) {
            return;
        }

        $access = $post->post_status === 'private' ? $private : null;
        $id = (string) $page->id;
        $current = $this->pageAccess( $id );

        if( $current === $access || $access === null && $current !== $private ) {
            return;
        }

        $this->changeAccess( $id, $access );

        if( $access !== null ) {
            $this->warn( "  Restricted [{$post->ID}] {$post->post_title} to " . implode( ', ', $access ) . ' because it is private' );
        }
    }
}
