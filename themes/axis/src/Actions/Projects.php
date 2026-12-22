<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Actions;

use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\PageStatus;
use Aimeos\Cms\Permission;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;


/**
 * Lists the project detail pages below a parent page with an optional typology filter.
 */
class Projects
{
    /** @var list<string> Supported sort orders */
    public const SORTS = ['_lft', '-year', 'year'];


    public function __invoke( Request $request, PageView $page, object $item ) : object
    {
        $editor = Permission::previews( $request->user() );
        $limit = min( 100, max( 1, (int) ( $item->data->limit ?? 12 ) ) );
        $value = ( $item->data->filters ?? false ) ? $request->query( 'typology' ) : null;

        $all = $this->projects( $page, $item, $editor );
        $options = $this->options( $all );
        $typology = is_string( $value ) && in_array( $value, $options, true ) ? $value : '';

        $list = $typology !== '' ? $all->filter( fn( $project ) => ( $project->data->typology ?? null ) === $typology ) : $all;
        $list = $this->sort( $list, (string) ( $item->data->order ?? '_lft' ) );
        // the featured layout shows the projects of the first page as slideshow
        $pageNo = ( $item->data->layout ?? null ) === 'feature' ? 1 : max( 1, $request->integer( 'p' ) );

        $result = new LengthAwarePaginator( $list->forPage( $pageNo, $limit )->values(), $list->count(), $limit, $pageNo, [
            'path' => $request->url(),
            'pageName' => 'p',
        ] );
        $result->appends( array_filter( ['typology' => $typology] ) );

        $request->attributes->set( 'cms.pagination', $result->currentPage() );
        $this->files( $result->getCollection() );

        return (object) [
            'items' => $result,
            'typology' => $typology,
            'options' => $options,
            'total' => $all->count(),
        ];
    }


    /**
     * Returns the translated labels of the project typologies and states.
     *
     * @return array<string, array<string, string>> Labels by value for "typology" and "status"
     */
    public static function labels() : array
    {
        return [
            'typology' => [
                'residential' => __( 'Residential' ),
                'cultural' => __( 'Culture & education' ),
                'commercial' => __( 'Office & commercial' ),
                'public' => __( 'Public & civic' ),
                'interior' => __( 'Interior' ),
                'landscape' => __( 'Landscape & urban design' ),
            ],
            'status' => [
                'completed' => __( 'Completed' ),
                'construction' => __( 'Under construction' ),
                'competition' => __( 'Competition' ),
                'concept' => __( 'Concept' ),
            ],
        ];
    }


    /**
     * Adds the first photo of each project as "file" property.
     *
     * @param Collection<int, \stdClass> $projects
     */
    protected function files( Collection $projects ) : void
    {
        $id = fn( \stdClass $project ) => data_get( $project->data, 'files.0.id' );
        $ids = $projects->map( $id )->filter( fn( $id ) => is_string( $id ) )->unique()->values()->all();

        $files = $ids
            ? File::whereIn( 'cms_files.id', $ids )->get( ['cms_files.id', 'cms_files.tenant_id', 'disk', 'name', 'mime', 'path', 'previews', 'description', 'focus'] )->keyBy( 'id' )
            : collect();

        $projects->each( fn( $project ) => $project->file = $files->get( $id( $project ) ) );
    }


    /**
     * Returns the known typologies used by the projects in the order of the labels.
     *
     * @param Collection<int, \stdClass> $projects
     * @return array<int, string>
     */
    protected function options( Collection $projects ) : array
    {
        $used = $projects->map( fn( $project ) => $project->data->typology ?? null )->unique()->all();

        return array_values( array_intersect( array_keys( self::labels()['typology'] ), $used ) );
    }


    /**
     * Returns the project pages with their project element data.
     *
     * Projects are filtered and sorted by their element data, so all projects below the parent page are fetched.
     *
     * @return Collection<int, \stdClass>
     */
    protected function projects( PageView $page, object $item, bool $editor ) : Collection
    {
        $with = $editor ? ['latest' => fn( $query ) => $query->select( 'id', 'tenant_id', 'versionable_id', 'aux' )] : [];
        $builder = PageView::where( 'type', 'project' )->with( $with );

        if( $pid = $item->data->{'parent-page'}->value ?? null ) {
            $builder->whereDescendantOf( $pid );
        } else {
            $builder->where( 'domain', (string) $page->domain );
        }

        if( $editor ) {
            $builder->whereLatest( ['status' => PageStatus::reachable()] );
        } else {
            $builder->whereIn( 'status', PageStatus::reachable() );
        }

        // list the projects in the language of the current page, see "cms.locales-mode"
        $page->localize( $builder );

        /** @var Collection<int, \stdClass> $list */
        $list = $builder->get( ['id', 'tenant_id', 'type', 'path', 'domain', 'content', 'created_at', 'latest_id', '_lft', 'status'] )
            ->toBase()->map( function( $item ) use ( $editor ) {
                /** @var PageView $item */
                $content = $editor ? ( $item->latest?->aux->content ?? $item->content ) : $item->content;
                $element = collect( (array) $content )->first( fn( $element ) => ( $element->type ?? null ) === 'axis::project' );
                $data = (object) data_get( $element, 'data', [] );

                return is_string( $data->name ?? null ) && trim( $data->name ) !== ''
                    ? (object) ['page' => $item, 'data' => $data, 'file' => null]
                    : null;
            } )
            ->filter()->values();

        return $list;
    }


    /**
     * Returns the projects in the given order.
     *
     * @param Collection<int, \stdClass> $projects
     * @return Collection<int, \stdClass>
     */
    protected function sort( Collection $projects, string $sort ) : Collection
    {
        if( !in_array( $sort, self::SORTS, true ) || $sort === '_lft' ) {
            return $projects->sortBy( fn( $project ) => $project->page->_lft )->values();
        }

        // projects without year are listed last, ties keep the page tree order
        $desc = str_starts_with( $sort, '-' );

        return $projects->sort( function( $a, $b ) use ( $desc ) {
            $ya = is_numeric( $a->data->year ?? null ) ? (int) $a->data->year : null;
            $yb = is_numeric( $b->data->year ?? null ) ? (int) $b->data->year : null;

            if( $ya === $yb ) {
                return $a->page->_lft <=> $b->page->_lft;
            }

            return match( true ) {
                $ya === null => 1,
                $yb === null => -1,
                default => $desc ? $yb <=> $ya : $ya <=> $yb,
            };
        } )->values();
    }
}
