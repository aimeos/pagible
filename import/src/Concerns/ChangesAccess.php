<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Permission;


/**
 * Restricts the imported pages to the access values of the source records.
 *
 * The access values of all restricted pages are loaded once. Used by Commands.
 */
trait ChangesAccess
{
    /** @var array<string, array<int, string>>|null Sorted access values of the restricted pages by page ID, loaded once */
    protected ?array $accessValues = null;


    /**
     * Resets the access values of a previous run of the command, so they are loaded again.
     */
    protected function resetAccess(): void
    {
        $this->accessValues = null;
    }


    /**
     * Returns the access values of the page, the ones of all restricted pages are loaded once.
     *
     * @return array<int, string>|null Sorted access values or NULL if the page isn't restricted
     */
    protected function pageAccess( string $id ): ?array
    {
        $this->accessValues ??= PageAccess::get( ['page_id', 'value'] )->groupBy( 'page_id' )
            ->map( fn( $rules ) => (array) PageAccess::values( $rules ) )->all();

        return $this->accessValues[$id] ?? null;
    }


    /**
     * Restricts the page to the access values or makes it public again.
     *
     * @param array<int, string>|null $values Sorted access values or NULL to remove the restriction
     */
    protected function changeAccess( string $id, ?array $values ): void
    {
        // the access values of the other pages are loaded before, otherwise they would never be loaded after updating this one
        $this->pageAccess( $id );

        Permission::system( fn() => PageAccess::set( [$id], $values ) );

        if( $values !== null ) {
            $this->accessValues[$id] = $values;
        } else {
            unset( $this->accessValues[$id] );
        }
    }
}
