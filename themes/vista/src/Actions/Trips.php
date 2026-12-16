<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Actions;

use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\Permission;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;


/**
 * Lists the trip pages below a parent page with their cover photo.
 */
class Trips
{
    /** @var int Number of trips shown at once */
    public const LIMIT = 24;

    /** @var list<string> Supported sort orders */
    public const SORTS = ['-date', 'date', '_lft'];


    /**
     * Returns the trips with cover photo, place, date and number of photos.
     *
     * @return LengthAwarePaginator<int, \stdClass>
     */
    public function __invoke( Request $request, PageView $page, object $item ) : LengthAwarePaginator
    {
        $editor = Permission::previews( $request->user() );
        $trips = $this->trips( $page, (string) $page->id, (string) ( $item->data->order ?? '' ), $editor );

        // trips without photos are hidden, editors get them to see a note why
        $trips = $editor ? $trips : $trips->filter( fn( $trip ) => $trip->fileId )->values();

        $pageNo = max( 1, $request->integer( 'p' ) );
        $pages = new LengthAwarePaginator( $trips->forPage( $pageNo, self::LIMIT )->values(), $trips->count(), self::LIMIT, $pageNo, [
            'path' => $request->url(),
            'pageName' => 'p',
        ] );

        $request->attributes->set( 'cms.pagination', $pages->currentPage() );

        $this->media( $pages->getCollection() );

        $ids = $pages->getCollection()->pluck( 'fileId' )->filter( fn( $id ) => is_string( $id ) )->unique()->values()->all();
        $files = $ids
            ? File::whereIn( 'cms_files.id', $ids )->get( ['cms_files.id', 'cms_files.tenant_id', 'disk', 'name', 'mime', 'path', 'previews', 'description'] )->keyBy( 'id' )
            : collect();

        // videos without poster can't be shown as cover photo
        $pages->getCollection()->each( fn( $trip ) => $trip->file = ( $file = $files->get( $trip->fileId ) )
            && ( str_starts_with( (string) $file->mime, 'image/' ) || !empty( (array) $file->previews ) ) ? $file : null
        );

        return $pages;
    }


    /**
     * Returns the subpages of the parent page as trips without their cover files.
     *
     * @param PageView $page Current page whose language is used
     * @param string $parentId ID of the page whose subpages are listed
     * @param string $sort Sort order from SORTS, latest trips first if unknown
     * @param bool $editor TRUE to use the latest drafts of the subpages
     * @return Collection<int, \stdClass> Trips in the given order
     */
    public function trips( PageView $page, string $parentId, string $sort, bool $editor ) : Collection
    {
        $sort = in_array( $sort, self::SORTS, true ) ? $sort : self::SORTS[0];

        // list the trips in the language of the current page, see "cms.translate.fallback"
        $page->localize( $builder = PageView::query() );
        $builder->active()->where( 'parent_id', $parentId )
            ->select( ['id', 'tenant_id', 'lang', 'path', 'name', 'domain', 'content', 'created_at', 'latest_id', '_lft'] );

        /** @var Collection<int, PageView> $list */
        $list = $builder->with( $editor ? ['latest' => fn( $q ) => $q->select( [...Version::AUX_COLUMNS, 'data'] )] : [] )
            ->orderBy( '_lft' )
            ->get()->toBase();

        $trips = $list->map( fn( $trip ) => $this->trip( $trip, $editor ) )->filter();

        // trips without travel date are sorted by the day their page has been created
        return $sort === '_lft' ? $trips->values() : $trips->sortBy(
            fn( $trip ) => $trip->date ?: substr( (string) $trip->page->created_at, 0, 10 ), SORT_STRING, $sort[0] === '-'
        )->values();
    }


    /**
     * Counts the photos and videos of the trips and uses a photo as cover if there's no trip cover.
     *
     * @param Collection<int, \stdClass> $trips Trips of the current page
     */
    protected function media( Collection $trips ) : void
    {
        $ids = $trips->pluck( 'files' )->flatten()->unique()->values();
        $mimes = $ids->chunk( 500 )->reduce( fn( array $map, Collection $chunk ) => $map
            + File::whereIn( 'cms_files.id', $chunk->all() )->pluck( 'cms_files.mime', 'cms_files.id' )->all(), [] );

        foreach( $trips as $trip )
        {
            $photos = array_values( array_filter( $trip->files, fn( $id ) => !str_starts_with( (string) ( $mimes[$id] ?? '' ), 'video/' ) ) );

            $trip->photos = count( $photos );
            $trip->videos = count( $trip->files ) - $trip->photos;
            $trip->fileId = $trip->cover ? $trip->fileId : ( $photos[0] ?? $trip->fileId );
        }
    }


    /**
     * Returns the overview data of a trip page.
     *
     * The cover photo, place and date are taken from the first trip cover,
     * the first photo or video of the page is used as cover if there's no trip cover.
     * Pages without trip cover and photos (e.g. imprint) aren't trips.
     */
    protected function trip( PageView $trip, bool $editor ) : ?\stdClass
    {
        $content = $editor && $trip->latest instanceof Version ? ( $trip->latest->aux->content ?? $trip->content ) : $trip->content;
        $elements = collect( (array) $content );

        $cover = $elements->first( fn( $el ) => ( $el->type ?? null ) === 'vista::cover' );
        $photos = $elements->filter( fn( $el ) => ( $el->type ?? null ) === 'vista::photos' )
            ->flatMap( fn( $el ) => (array) ( $el->data->files ?? [] ) )
            ->map( fn( $file ) => $file->id ?? null )
            ->filter( fn( $id ) => is_string( $id ) )
            ->values();

        if( !$cover && !$elements->contains( fn( $el ) => ( $el->type ?? null ) === 'vista::photos' ) ) {
            return null;
        }

        return (object) [
            'page' => $trip,
            'fileId' => ( $own = is_string( $id = $cover->data->file->id ?? null ) ) ? $id : $photos->first(),
            'file' => null,
            'cover' => $own,
            'files' => $photos->all(),
            'place' => $cover->data->place ?? null,
            'date' => is_string( $date = $cover->data->date ?? null ) ? $date : null,
            'photos' => $photos->count(),
            'videos' => 0,
        ];
    }
}
