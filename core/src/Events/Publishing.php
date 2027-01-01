<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Events;

use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Tenancy;
use Illuminate\Support\Collection;


/**
 * Versions are about to be published or scheduled.
 *
 * Dispatched when versions are scheduled and again when they go live. Scheduled versions which are rejected then stay
 * scheduled and are tried again by the next run. The elements and files published together with a page or element are
 * announced by their own events, but not before they go live.
 */
final class Publishing extends Pending
{
    /**
     * @param string $contentType Content type: 'page', 'element' or 'file'
     * @param list<string> $ids IDs of the items
     * @param string $editor Name of the editor, for scheduled versions going live the one who scheduled them
     * @param string $tenant Tenant ID
     * @param string|null $lang Language of the page variants, NULL for elements and files
     * @param array<string, string> $versions IDs of the versions to publish by item ID
     * @param string|null $at Date and time if the versions are only scheduled, NULL if they go live now
     */
    public function __construct(
        string $contentType,
        array $ids,
        string $editor,
        string $tenant,
        ?string $lang = null,
        public readonly array $versions = [],
        public readonly ?string $at = null,
    )
    {
        parent::__construct( $contentType, $ids, $editor, $tenant, $lang );
    }


    /**
     * Dispatches the event, called within the transaction before the versions are published or scheduled.
     *
     * @param Collection<int, covariant Base> $items Items of one type and language, no event is dispatched if there are none
     * @param string $editor Name of the editor
     * @param string|null $lang Language of the page variants
     * @param array<string, string> $versions IDs of the versions to publish by item ID
     * @param string|null $at Date and time if the versions are only scheduled
     */
    public static function announce( Collection $items, string $editor, ?string $lang = null, array $versions = [], ?string $at = null ) : void
    {
        if( $item = $items->first() ) {
            event( new self( $item::PERM, self::ids( $items ), $editor, Tenancy::value(), $lang, $versions, $at ) );
        }
    }
}
