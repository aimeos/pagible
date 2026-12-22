<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Actions;

use Aimeos\Cms\Album;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\Permission;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;


/**
 * Lists the photo book pages below a parent page as books on the shelf.
 */
class Shelf
{
    /** @var list<string> Cloth colors used in turn for books without a color */
    public const COLORS = ['oxblood', 'navy', 'linen', 'forest', 'slate'];

    /** @var list<string> Supported sort orders */
    public const SORTS = ['_lft', '-created_at', 'created_at'];


    /**
     * Returns the photo books with cover photo, subtitle, number of pages, cloth color and access state.
     *
     * @return LengthAwarePaginator<int, \stdClass>
     */
    public function __invoke( Request $request, PageView $page, object $item ) : LengthAwarePaginator
    {
        $sort = (string) ( $item->data->order ?? '' );
        $limit = min( 100, max( 1, (int) ( $item->data->limit ?? 24 ) ) );
        $editor = Permission::previews( $request->user() );
        $books = $this->books( $request, $page, (string) ( $item->data->{'parent-page'}->value ?? $page->id ), $sort );

        // books without photos are hidden, editors get them to see a note why
        $books = $editor ? $books : $books->filter( fn( $book ) => $book->fileId )->values();

        $pageNo = max( 1, $request->integer( 'p' ) );
        $pages = new LengthAwarePaginator( $books->forPage( $pageNo, $limit )->values(), $books->count(), $limit, $pageNo, [
            'path' => $request->url(),
            'pageName' => 'p',
        ] );

        $request->attributes->set( 'cms.pagination', $pages->currentPage() );
        $books = $pages->getCollection();
        $this->covers( $books, $editor );

        $ids = $books->pluck( 'fileId' )->filter( fn( $id ) => is_string( $id ) )->unique()->values()->all();
        $files = $ids
            ? File::whereIn( 'cms_files.id', $ids )->get( ['cms_files.id', 'cms_files.tenant_id', 'disk', 'name', 'mime', 'path', 'previews', 'description', 'focus'] )->keyBy( 'id' )
            : collect();

        $books->each( fn( $book ) => $book->file = $files->get( $book->fileId ) );

        return $pages;
    }


    /**
     * Returns the subpages containing a photo book without their cover files.
     *
     * @param Request $request Current request
     * @param PageView $page Current page whose language is used
     * @param string $parentId ID of the page whose subpages are listed
     * @param string $sort Sort order from SORTS, position in the page tree if unknown
     * @return Collection<int, \stdClass> Books in the given order
     */
    public function books( Request $request, PageView $page, string $parentId, string $sort = '_lft' ) : Collection
    {
        $sort = in_array( $sort, self::SORTS, true ) ? $sort : '_lft';
        $editor = Permission::previews( $request->user() );

        // list the books in the language of the current page, see "cms.translate.fallback"
        $page->localize( $builder = PageView::query() );
        $builder->active()->where( 'parent_id', $parentId );

        // invite only books stay on the shelf with a lock badge, their pages ask visitors to sign in
        $builder->select( ['id', 'tenant_id', 'lang', 'path', 'name', 'domain', 'content', 'created_at', 'latest_id', '_lft'] );
        PageAccess::exists( $builder, 'access_exists' );

        // subpages count as books if they contain a photo book, so all subpages are fetched
        /** @var Collection<int, PageView> $list */
        $list = $builder->with( $editor ? ['latest' => fn( $q ) => $q->select( [...Version::AUX_COLUMNS, 'data'] )] : [] )
            ->orderBy( ltrim( $sort, '-' ), $sort[0] === '-' ? 'desc' : 'asc' )
            ->get()->toBase();

        return $list->map( fn( $book ) => $this->book( $book, $editor ) )->filter()->values()
            ->map( function( $book, $idx ) {
                $book->color ??= self::COLORS[$idx % count( self::COLORS )];
                return $book;
            } );
    }


    /**
     * Returns the shelf data of a subpage or NULL if it doesn't contain a photo book.
     */
    protected function book( PageView $book, bool $editor ) : ?\stdClass
    {
        $content = $editor && $book->latest instanceof Version ? ( $book->latest->aux->content ?? $book->content ) : $book->content;
        $elements = collect( (array) $content );
        $albums = $elements->filter( fn( $el ) => ( $el->type ?? null ) === 'album::book' );

        if( $albums->isEmpty() ) {
            return null;
        }

        $chapter = $elements->first( fn( $el ) => ( $el->type ?? null ) === 'album::chapter' );
        $leaves = $albums->flatMap( fn( $el ) => Album::leaves( $el->data ?? null ) );
        $color = $albums->map( fn( $el ) => $el->data->color ?? null )->filter()->first();

        return (object) [
            'page' => $book,
            'subtitle' => $chapter->data->date ?? null,
            'fileId' => $chapter->data->file->id ?? $leaves->map( fn( $leaf ) => $leaf->file->id ?? null )->filter()->first(),
            'albums' => isset( $chapter->data->file->id ) ? collect() : $albums->map( fn( $el ) => $el->data ?? null )->filter()->values(),
            'file' => null,
            'pages' => $leaves->count(),
            'color' => in_array( $color, self::COLORS, true ) ? $color : null,
            'private' => (bool) $book->access_exists,
        ];
    }


    /**
     * Uses the first photo as cover if the photo list of a book without chapter photo is sorted by file name.
     *
     * @param Collection<int, \stdClass> $books Books of the current shelf page
     * @param bool $editor TRUE if the file names of the latest versions are used
     */
    protected function covers( Collection $books, bool $editor ) : void
    {
        $sorted = $books->filter( fn( $book ) => $book->albums->contains( fn( $data ) => ( $data->order ?? null ) === 'name' ) );
        $ids = [];

        foreach( $sorted as $book ) {
            foreach( $book->albums as $data ) {
                foreach( (array) ( $data->files ?? [] ) as $file ) {
                    is_string( $id = $file->id ?? null ) && $ids[$id] = $id;
                }
            }
        }

        if( !$ids ) {
            return;
        }

        $files = File::whereIn( 'cms_files.id', array_values( $ids ) )
            ->with( $editor ? ['latest' => fn( $q ) => $q->select( [...Version::AUX_COLUMNS, 'data'] )] : [] )
            ->get( ['cms_files.id', 'name', 'latest_id'] )->keyBy( 'id' )->toBase();

        foreach( $sorted as $book )
        {
            $book->fileId = null;

            foreach( $book->albums as $data )
            {
                if( $id = Album::leaves( $data, $files )->map( fn( $leaf ) => $leaf->file->id ?? null )->filter()->first() ) {
                    $book->fileId = $id;
                    break;
                }
            }
        }
    }
}
