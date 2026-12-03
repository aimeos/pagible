<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Typo3;

use Illuminate\Support\Collection;


/**
 * Fetches and keeps the file references and the Bootstrap Package items of the TYPO3 content records.
 */
class ContentRefs
{
    /** @var array{table: string, columns: array<int, string>, fields: array<int, string>} Item table, extra columns and file fields of the carousel variants */
    protected const CAROUSEL = ['table' => 'tx_bootstrappackage_carousel_item', 'columns' => ['link', 'item_type', 'button_text', 'header_layout'], 'fields' => ['image', 'background_image']];

    /** @var array<string, array{table: string, columns: array<int, string>, fields: array<int, string>}> Item tables, their extra columns and file fields of the Bootstrap Package elements by CType */
    public const ITEMS = [
        'carousel' => self::CAROUSEL,
        'carousel_small' => self::CAROUSEL,
        'carousel_fullscreen' => self::CAROUSEL,
        'accordion' => ['table' => 'tx_bootstrappackage_accordion_item', 'columns' => [], 'fields' => ['media']],
        'tab' => ['table' => 'tx_bootstrappackage_tab_item', 'columns' => [], 'fields' => ['media']],
        'card_group' => ['table' => 'tx_bootstrappackage_card_group_item', 'columns' => ['subheader', 'link'], 'fields' => ['image']],
        'timeline' => ['table' => 'tx_bootstrappackage_timeline_item', 'columns' => ['date'], 'fields' => ['image']],
        'icon_group' => ['table' => 'tx_bootstrappackage_icon_group_item', 'columns' => ['subheader', 'link', 'icon'], 'fields' => ['icon_file']],
    ];

    /** @var array<int, string> Fields of the tt_content records with files */
    protected const FIELDS = ['image', 'media', 'assets', 'icon_file'];

    /** @var Collection<int|string, mixed> sys_file_reference records of the prefetched content elements grouped by content UID */
    protected Collection $refs;

    /** @var array<string, Collection<int|string, mixed>> Items of the prefetched Bootstrap Package elements grouped by item table and content UID */
    protected array $items;

    /** @var array<string, Collection<int|string, mixed>> sys_file_reference records of the prefetched items grouped by item table and item UID */
    protected array $itemRefs;

    /** @var array<int, bool> UIDs of the prefetched content elements */
    protected array $prefetched = [];

    /** @var array<int, bool> UIDs of the content elements passed to prefetch() last */
    protected array $current = [];

    /** @var array<int, bool> UIDs of the content elements of the upcoming pages passed to ahead() last */
    protected array $ahead = [];


    /**
     * Initializes the cache.
     *
     * @param Reader $reader Reads the file references and the items of the Bootstrap Package elements
     */
    public function __construct( protected Reader $reader )
    {
        $this->refs = Collection::make();
        $this->items = $this->itemRefs = array_fill_keys( array_column( self::ITEMS, 'table' ), Collection::make() );
    }


    /**
     * Fetches the file references and the Bootstrap Package items of the content records at once.
     *
     * Data of records prefetched before, e.g. the ones for all languages or the ones of the
     * upcoming pages, isn't fetched again. The data of the records is kept until ahead() is
     * called again.
     *
     * @param iterable<object> $records TYPO3 content records
     */
    public function prefetch( iterable $records ): void
    {
        $this->current = $this->load( $records );
    }


    /**
     * Fetches the file references and the Bootstrap Package items of the content records of the upcoming pages at once.
     *
     * Only the data of these records and of the records passed to prefetch() last is kept, so prefetch() doesn't fetch it per page.
     *
     * @param iterable<object> $records TYPO3 content records of the upcoming pages
     * @return Collection<int, mixed> sys_file_reference records of the content records including the ones of their Bootstrap Package items
     */
    public function ahead( iterable $records ): Collection
    {
        $this->ahead = $this->load( $records );
        $this->prune( array_keys( $this->ahead + $this->current ) );

        return $this->referencesOf( $this->ahead );
    }


    /**
     * Returns the file references of the prefetched content records including the ones of their Bootstrap Package items.
     *
     * @return Collection<int, mixed> sys_file_reference records with their sys_file record in the "sys_file" property
     */
    public function references(): Collection
    {
        return $this->referencesOf( $this->current );
    }


    /**
     * Returns the HTML texts of the content records including the ones of their prefetched Bootstrap Package items.
     *
     * @param iterable<object> $records Content records passed to prefetch() or ahead() before
     * @return array<int, string> HTML texts
     */
    public function texts( iterable $records ): array
    {
        $texts = [];

        foreach( $records as $record )
        {
            $texts[] = (string) ( $record->bodytext ?? '' );

            foreach( $this->items( $record ) as $item ) {
                $texts[] = (string) ( $item->bodytext ?? '' );
            }
        }

        return $texts;
    }


    /**
     * Returns the items of the Bootstrap Package element in their order.
     *
     * @return Collection<int, mixed> Items
     */
    public function items( object $record ): Collection
    {
        $table = self::ITEMS[(string) ( $record->CType ?? '' )]['table'] ?? '';
        return self::listOf( ( $this->items[$table] ?? Collection::make() )->get( (int) ( $record->uid ?? 0 ) ) );
    }


    /**
     * Returns the file references of the item of the Bootstrap Package element in their order.
     *
     * @return Collection<int, mixed> sys_file_reference records
     */
    public function itemRefs( object $record, object $item ): Collection
    {
        $table = self::ITEMS[(string) ( $record->CType ?? '' )]['table'] ?? '';
        return self::listOf( ( $this->itemRefs[$table] ?? Collection::make() )->get( (int) ( $item->uid ?? 0 ) ) );
    }


    /**
     * Returns the file references of the content record in their order, fetched if the record wasn't prefetched.
     *
     * @return Collection<int, mixed> sys_file_reference records of all fields of the tt_content record
     */
    public function refs( object $record ): Collection
    {
        $uid = (int) ( $record->uid ?? 0 );
        return self::listOf( isset( $this->prefetched[$uid] ) ? $this->refs->get( $uid ) : $this->reader->references( 'tt_content', self::FIELDS, [$uid] )->get( $uid ) );
    }


    /**
     * Returns the grouped records as list.
     *
     * @param mixed $records Collection or array of records or NULL if there are none
     * @return Collection<int, mixed> Records
     */
    protected static function listOf( mixed $records ): Collection
    {
        return $records instanceof Collection ? $records->values() : Collection::make( is_array( $records ) ? array_values( $records ) : [] );
    }


    /**
     * Fetches the file references and the Bootstrap Package items of the records which aren't prefetched yet.
     *
     * @param iterable<object> $records TYPO3 content records
     * @return array<int, bool> UIDs of the content records
     */
    protected function load( iterable $records ): array
    {
        $uids = $missing = $types = [];

        foreach( $records as $record )
        {
            $uids[$uid = (int) ( $record->uid ?? 0 )] = true;

            if( !isset( $this->prefetched[$uid] ) )
            {
                $this->prefetched[$uid] = true;
                $missing[] = $uid;
                $types[(string) ( $record->CType ?? '' )][] = $uid;
            }
        }

        // the data of the content records passed before is only discarded by prune()
        if( $missing === [] ) {
            return $uids;
        }

        $this->refs = $this->refs->union( $this->reader->references( 'tt_content', self::FIELDS, $missing ) );
        $tables = [];

        // the items of the content types sharing a table, e.g. all carousel variants, are fetched at once
        foreach( $types as $type => $list )
        {
            if( isset( self::ITEMS[$type] ) ) {
                $tables[self::ITEMS[$type]['table']] = [...$tables[self::ITEMS[$type]['table']] ?? [], ...$list];
            }
        }

        foreach( self::ITEMS as $config )
        {
            if( !( $list = $tables[$table = $config['table']] ?? null ) ) {
                continue;
            }

            $items = $this->reader->items( $table, $list, $config['columns'] );
            $refs = ( $new = $this->itemUids( $items ) ) ? $this->reader->references( $table, $config['fields'], $new ) : [];

            $this->items[$table] = $this->items[$table]->union( $items );
            $this->itemRefs[$table] = $this->itemRefs[$table]->union( $refs );
            unset( $tables[$table] );
        }

        return $uids;
    }


    /**
     * Discards the data of the content records which aren't kept.
     *
     * @param array<int, int> $keep UIDs of the content records whose data is kept
     */
    protected function prune( array $keep ): void
    {
        $this->refs = $this->refs->only( $keep );

        foreach( $this->items as $table => $items )
        {
            $this->items[$table] = $items->only( $keep );
            $this->itemRefs[$table] = $this->itemRefs[$table]->only( $this->itemUids( $this->items[$table] ) );
        }

        $this->prefetched = array_fill_keys( $keep, true );
    }


    /**
     * Returns the file references of the content records including the ones of their Bootstrap Package items.
     *
     * @param array<int, bool> $uids UIDs of the prefetched content records
     * @return Collection<int, mixed> sys_file_reference records with their sys_file record in the "sys_file" property
     */
    protected function referencesOf( array $uids ): Collection
    {
        $keys = array_keys( $uids );
        $refs = $this->refs->only( $keys )->flatten( 1 );

        foreach( $this->items as $table => $items ) {
            $refs = $refs->concat( $this->itemRefs[$table]->only( $this->itemUids( $items->only( $keys ) ) )->flatten( 1 ) );
        }

        return $refs;
    }


    /**
     * Returns the UIDs of the Bootstrap Package items.
     *
     * @param Collection<int|string, mixed> $items Items grouped by content UID
     * @return array<int, int> Item UIDs
     */
    protected function itemUids( Collection $items ): array
    {
        return $items->flatten( 1 )->map( fn( $item ) => (int) ( $item->uid ?? 0 ) )->all();
    }
}
