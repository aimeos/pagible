<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Events;

use Aimeos\Cms\ContentType;
use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Tenancy;
use Illuminate\Support\Collection;


/**
 * Pages, elements or files are about to be changed.
 *
 * Dispatched within the database transaction, so listeners can reject the action for all
 * items of the call by throwing an exception. The listeners must not be queued because nothing has been changed yet.
 * Large numbers of elements and files are changed in several steps with one event each. Use the events dispatched
 * after the transaction is committed or Change::listen() for reacting to changed items.
 *
 * @phpstan-consistent-constructor
 */
abstract class Pending
{
    /**
     * @param string $contentType Content type: 'page', 'element' or 'file'
     * @param list<string> $ids IDs of the items, the subpages changed with the pages aren't included
     * @param string $editor Name of the editor
     * @param string $tenant Tenant ID
     * @param string|null $lang Language if only the page variants in that language are changed, NULL for whole pages, elements and files
     */
    public function __construct(
        public readonly string $contentType,
        public readonly array $ids,
        public readonly string $editor,
        public readonly string $tenant,
        public readonly ?string $lang = null,
    ) {}


    /**
     * Dispatches the event, called within the transaction before the items are changed.
     *
     * @param Collection<int, covariant Base> $items Items of one type, no event is dispatched if there are none
     * @param string $editor Name of the editor
     * @param string|null $lang Language if only the page variants in that language are changed
     */
    public static function announce( Collection $items, string $editor, ?string $lang = null ) : void
    {
        if( $item = $items->first() ) {
            event( new static( $item::PERM, self::ids( $items ), $editor, Tenancy::value(), $lang ) );
        }
    }


    /**
     * Returns the type of the changed content.
     */
    public function type() : ContentType
    {
        return ContentType::from( $this->contentType );
    }


    /**
     * Returns the IDs of the items.
     *
     * @param Collection<int, covariant Base> $items Items of one type
     * @return list<string> Item IDs
     */
    protected static function ids( Collection $items ) : array
    {
        return array_values( $items->map( fn( Base $item ) => (string) $item->id )->all() );
    }
}
