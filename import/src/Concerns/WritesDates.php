<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\DB;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;


/**
 * Sets the creation and modification dates of the imported pages to the ones of the source records.
 *
 * The dates are written together for all pages of a batch. Used by Commands.
 */
trait WritesDates
{
    /** @var array<string, array<string, string>> Creation and modification dates of the source records not written yet by page variant ID */
    protected array $dates = [];


    /**
     * Resets the dates of a previous run of the command which weren't written.
     */
    protected function resetDates(): void
    {
        $this->dates = [];
    }


    /**
     * Sets the creation and last modification dates of the page to the ones of the source record.
     *
     * The dates aren't part of the search index, so they are only written if they differ without
     * loading the variant. They are written together for all pages of the batch before it's committed,
     * which includes the last batch committed at the end of the import.
     *
     * @param string|null $created Creation date of the source record in the format "YYYY-MM-DD HH:MM:SS" or NULL to keep it
     * @param string|null $updated Modification date of the source record in the format "YYYY-MM-DD HH:MM:SS" or NULL to keep it
     */
    protected function sourceDates( PageView $page, ?string $created, ?string $updated = null ): void
    {
        $dates = array_filter( ['created_at' => $created, 'updated_at' => $updated] );
        $dates = array_diff_assoc( $dates, array_filter( [
            'created_at' => $page->created_at?->format( 'Y-m-d H:i:s' ),
            'updated_at' => $page->updated_at?->format( 'Y-m-d H:i:s' ),
        ] ) );

        if( $dates ) {
            $this->dates[$page->variant_id] = $dates + ( $this->dates[$page->variant_id] ?? [] );
        }
    }


    /**
     * Writes the dates of sourceDates() with one query per chunk of variants with the same changed columns.
     */
    protected function writeDates(): void
    {
        $groups = [];

        // rows updated together must contain the same columns
        foreach( $this->dates as $id => $dates )
        {
            ksort( $dates );
            $groups[implode( ',', array_keys( $dates ) )][] = ['id' => (string) $id] + $dates;
        }

        foreach( $groups as $columns => $rows ) {
            DB::updateRows( ( new PageVariant )->getTable(), $rows, explode( ',', $columns ) );
        }

        $this->dates = [];
    }
}
