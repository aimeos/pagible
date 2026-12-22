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
 * Lists the vehicle detail pages below a parent page with optional filters.
 */
class Vehicles
{
    /** @var list<string> Supported sort orders */
    public const SORTS = ['_lft', '-created_at', 'price', '-price', 'mileage'];


    public function __invoke( Request $request, PageView $page, object $item ) : object
    {
        $editor = Permission::previews( $request->user() );
        $enabled = (bool) ( $item->data->filters ?? false );
        $limit = min( 100, max( 1, (int) ( $item->data->limit ?? 12 ) ) );
        $query = fn( string $key ) => $enabled && is_string( $value = $request->query( $key ) ) ? trim( $value ) : '';

        $all = $this->vehicles( $page, $item, $editor );
        $options = (object) [
            'make' => $this->options( $all, 'make' ),
            'body' => $this->options( $all, 'body' ),
            'fuel' => $this->options( $all, 'fuel' ),
        ];

        $sort = $query( 'sort' );
        $price = $query( 'price' );
        $filters = (object) [
            'make' => in_array( $make = $query( 'make' ), $options->make, true ) ? $make : '',
            'body' => in_array( $body = $query( 'body' ), $options->body, true ) ? $body : '',
            'fuel' => in_array( $fuel = $query( 'fuel' ), $options->fuel, true ) ? $fuel : '',
            'price' => ctype_digit( $price ) && (int) $price > 0 ? (int) $price : null,
            'sort' => in_array( $sort, self::SORTS, true ) ? $sort : '',
        ];

        $list = $all->filter( fn( $vehicle ) => ( $filters->make === '' || $vehicle->data->make === $filters->make )
            && ( $filters->body === '' || ( $vehicle->data->body ?? null ) === $filters->body )
            && ( $filters->fuel === '' || ( $vehicle->data->fuel ?? null ) === $filters->fuel )
            && ( $filters->price === null || (float) $vehicle->data->price <= $filters->price )
        );

        $list = $this->sort( $list, $filters->sort ?: (string) ( $item->data->order ?? '_lft' ) );
        $pageNo = max( 1, $request->integer( 'p' ) );

        $result = new LengthAwarePaginator( $list->forPage( $pageNo, $limit )->values(), $list->count(), $limit, $pageNo, [
            'path' => $request->url(),
            'pageName' => 'p',
        ] );
        $result->appends( array_filter( (array) $filters, fn( $value ) => $value !== null && $value !== '' ) );

        $request->attributes->set( 'cms.pagination', $result->currentPage() );
        $this->files( $result->getCollection() );

        return (object) [
            'items' => $result,
            'filters' => $filters,
            'options' => $options,
            'currency' => $all->first()->data->currency ?? 'EUR',
        ];
    }


    /**
     * Returns the translated labels of the vehicle body types, fuels and transmissions.
     *
     * @return array<string, array<string, string>> Labels by value for "body", "fuel" and "transmission"
     */
    public static function labels() : array
    {
        return [
            'body' => [
                'saloon' => __( 'Saloon car' ),
                'estate' => __( 'Estate car' ),
                'suv' => __( 'SUV' ),
                'coupe' => __( 'Coupé' ),
                'convertible' => __( 'Convertible' ),
                'hatchback' => __( 'Hatchback' ),
                'van' => __( 'Van' ),
            ],
            'fuel' => [
                'petrol' => __( 'Petrol' ),
                'diesel' => __( 'Diesel' ),
                'hybrid' => __( 'Hybrid' ),
                'plugin' => __( 'Plug-in hybrid' ),
                'electric' => __( 'Electric' ),
            ],
            'transmission' => [
                'automatic' => __( 'Automatic' ),
                'manual' => __( 'Manual' ),
            ],
        ];
    }


    /**
     * Adds the first photo of each vehicle as "file" property.
     *
     * @param Collection<int, \stdClass> $vehicles
     */
    protected function files( Collection $vehicles ) : void
    {
        $id = fn( \stdClass $vehicle ) => data_get( $vehicle->data, 'files.0.id' );
        $ids = $vehicles->map( $id )->filter( fn( $id ) => is_string( $id ) )->unique()->values()->all();

        $files = $ids
            ? File::whereIn( 'cms_files.id', $ids )->get( ['cms_files.id', 'cms_files.tenant_id', 'disk', 'name', 'mime', 'path', 'previews', 'description', 'focus'] )->keyBy( 'id' )
            : collect();

        $vehicles->each( fn( $vehicle ) => $vehicle->file = $files->get( $id( $vehicle ) ) );
    }


    /**
     * Returns the sorted distinct values of the vehicle property.
     *
     * @param Collection<int, \stdClass> $vehicles
     * @return array<int, string>
     */
    protected function options( Collection $vehicles, string $key ) : array
    {
        return $vehicles->map( fn( $vehicle ) => $vehicle->data->{$key} ?? null )
            ->filter( fn( $value ) => is_string( $value ) && $value !== '' )
            ->unique()->sort( SORT_NATURAL | SORT_FLAG_CASE )->values()->all();
    }


    /**
     * Returns the vehicles in the given order.
     *
     * @param Collection<int, \stdClass> $vehicles
     * @return Collection<int, \stdClass>
     */
    protected function sort( Collection $vehicles, string $sort ) : Collection
    {
        $key = ltrim( $sort, '-' );

        return $vehicles->sortBy( fn( $vehicle ) => match( $key ) {
            'price' => (float) $vehicle->data->price,
            'mileage' => (float) ( $vehicle->data->mileage ?? 0 ),
            'created_at' => $vehicle->page->created_at?->getTimestamp(),
            default => $vehicle->page->_lft,
        }, SORT_REGULAR, str_starts_with( $sort, '-' ) )->values();
    }


    /**
     * Returns the vehicle pages with their vehicle element data.
     *
     * Vehicles are filtered and sorted by their element data, so all vehicles below the parent page are fetched.
     *
     * @return Collection<int, \stdClass>
     */
    protected function vehicles( PageView $page, object $item, bool $editor ) : Collection
    {
        $with = $editor ? ['latest' => fn( $query ) => $query->select( 'id', 'tenant_id', 'versionable_id', 'aux' )] : [];
        $builder = PageView::where( 'type', 'vehicle' )->with( $with );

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

        // list the vehicles in the language of the current page, see "cms.locales-mode"
        $page->localize( $builder );

        /** @var Collection<int, \stdClass> $list */
        $list = $builder->get( ['id', 'tenant_id', 'type', 'path', 'domain', 'content', 'created_at', 'latest_id', '_lft', 'status'] )
            ->toBase()->map( function( $item ) use ( $editor ) {
                /** @var PageView $item */
                $content = $editor ? ( $item->latest?->aux->content ?? $item->content ) : $item->content;
                $element = collect( (array) $content )->first( fn( $element ) => ( $element->type ?? null ) === 'drive::vehicle' );
                $data = (object) data_get( $element, 'data', [] );

                return is_string( $data->make ?? null ) && trim( $data->make ) !== '' && is_numeric( $data->price ?? null )
                    ? (object) ['page' => $item, 'data' => $data, 'file' => null]
                    : null;
            } )
            ->filter()->values();

        return $list;
    }
}
