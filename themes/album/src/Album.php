<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms;

use Aimeos\Cms\Models\PageView;
use Illuminate\Support\Collection;


/**
 * Helpers shared by the elements of the Album theme.
 */
class Album
{
    /**
     * Returns the pages of a photo book followed by one page for each photo of its photo list.
     *
     * Photo pages are framed, the first and the last page of the book are full bleed if they are photo pages.
     * The photo list is sorted naturally by file name if the book is ordered by "name" and the files are passed.
     *
     * @param object|null $data Data of the photo book element
     * @param Collection<array-key, covariant object>|null $files Files of the page keyed by ID
     * @return Collection<int, object> Book pages with "layout" and "file" or "text" properties
     */
    public static function leaves( ?object $data, ?Collection $files = null ) : Collection
    {
        $pages = collect( (array) ( $data->pages ?? [] ) )->filter( fn( $leaf ) => is_object( $leaf ) )->values();
        $photos = collect( (array) ( $data->files ?? [] ) )->filter( fn( $file ) => is_string( $file->id ?? null ) )->values();

        if( $files && ( $data->order ?? null ) === 'name' ) {
            $photos = $photos->sortBy( fn( $file ) => (string) cms( $files->get( $file->id ), 'name' ), SORT_NATURAL | SORT_FLAG_CASE )->values();
        }

        $first = $pages->count();
        $last = $first + $photos->count() - 1;

        return $pages->concat( $photos->map( fn( $file, $idx ) => (object) [
            'layout' => in_array( $first + $idx, [0, $last], true ) ? 'full' : 'framed',
            'file' => $file,
        ] ) )->values();
    }


    /**
     * Returns the file references of all photos in the photo books of the page.
     *
     * @param PageView $page Current page
     * @param Collection<array-key, covariant object> $files Files of the page keyed by ID
     * @return Collection<int, object> File references with "id" property in reading order
     */
    public static function photos( PageView $page, Collection $files ) : Collection
    {
        return collect( (array) cms( $page, 'content' ) )
            ->filter( fn( $el ) => ( $el->type ?? null ) === 'album::book' )
            ->flatMap( fn( $el ) => self::leaves( $el->data ?? null, $files )->pluck( 'file' ) )
            ->filter( fn( $file ) => is_string( $file->id ?? null ) )
            ->values();
    }


    /**
     * Returns if the page has access restrictions.
     *
     * The editor preview doesn't load the access flag of the page, then the access rules are queried.
     *
     * @param PageView $page Current page
     * @return bool TRUE if the page is only visible to invited guests
     */
    public static function private( PageView $page ) : bool
    {
        return array_key_exists( 'access_exists', $page->getAttributes() ) ? $page->access_exists : $page->access()->exists();
    }


    /**
     * Returns the link for access requests from the owner settings.
     *
     * @param PageView $page Current page
     * @return string Request link, mail link to the owner email address if empty or empty string
     */
    public static function request( PageView $page ) : string
    {
        $owner = cmsconfig( $page, 'album::owner.data' );
        $email = (string) ( $owner->email ?? '' );

        return cmslink( ( $owner->request ?? null ) ?: ( $email !== '' ? 'mailto:' . $email : null ) );
    }
}
