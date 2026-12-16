<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Actions;

use Aimeos\Cms\Models\PageView;
use Illuminate\Http\Request;


/**
 * Returns the position of a photo book on the shelf for chapter openers.
 */
class Chapter
{
    /**
     * Returns the position of the current page among the photo book pages of its parent.
     *
     * @return int|null Position starting at 1 or NULL if the page isn't a book on the shelf
     */
    public function __invoke( Request $request, PageView $page, object $item ) : ?int
    {
        if( !( $parentId = $page->parent_id ) ) {
            return null;
        }

        // the shelf hides books without photos, so they don't count
        $pos = ( new Shelf() )->books( $request, $page, (string) $parentId )
            ->filter( fn( $book ) => $book->fileId )->values()
            ->search( fn( $book ) => $book->page->id === $page->id );

        return $pos === false ? null : $pos + 1;
    }
}
