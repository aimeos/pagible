<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;


/**
 * Saves the pending versions of the imported pages like drafts and scheduled publications.
 */
trait PendingVersions
{
    /** @var array<string, int>|null IDs of the page variants with pending versions of previous imports */
    protected ?array $pendingVariants = null;


    /**
     * Resets the pending versions of a previous run of the command, so they are fetched again.
     */
    protected function resetVersions(): void
    {
        $this->pendingVariants = null;
    }


    /**
     * Replaces the pending versions of previous imports by the given versions unless they are the same.
     *
     * @param array<int, array{0: array<string, mixed>, 1: array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds?: array<int, string>, meta?: array<string, mixed>}, 2: int|null}> $versions Page data, content and publication timestamps
     */
    protected function saveVersions( PageView $page, array $versions ): void
    {
        // the pending versions are only fetched for pages which have some
        if( !$versions && !isset( $this->pendingVariants()[(string) $page->variant_id] ) ) {
            return;
        }

        $aux = fn( array $content ) => Pages::aux( $content['elements'], $content['meta'] ?? [] );
        $latest = fn( mixed $id ) => PageVariant::whereKey( $page->variant_id )->toBase()->update( ['latest_id' => $id] );
        $existing = $page->versions()->where( 'published', false )->where( 'editor', $this->editor )
            ->reorder()->orderBy( 'created_at' )->orderBy( 'id' )->get();

        $same = $existing->count() === count( $versions ) && $existing->values()->every( function( $version, $idx ) use ( $versions, $aux ) {
            [$data, $content, $at] = $versions[$idx];
            return Pages::same( $version, $data, $aux( $content ), $at ? date( 'Y-m-d H:i:s', $at ) : null );
        } );

        if( $same )
        {
            // e.g. after publishing a new version, but a newer draft saved in Pagible by another editor stays the latest version,
            // a latest version ID pointing to a missing version is repaired
            if( ( $last = $existing->last() ) && $page->latest_id !== $last->id && ( $page->latest_id === null
                || ( $current = Version::whereKey( $page->latest_id )->toBase()->first( ['editor'] ) ) === null || $current->editor === $this->editor )
            ) {
                $latest( $last->id );
            }

            return;
        }

        // versions have no delete hooks and their file and element relations are removed by the database
        if( $existing->isNotEmpty() ) {
            Version::whereKey( $existing->modelKeys() )->delete();
        }

        foreach( $versions as $idx => [$data, $content, $at] )
        {
            // only the last version is stored as latest version of the page
            Pages::version( $page, $data, $aux( $content ), $content['fileIds'], $content['elementIds'] ?? [], (string) $page->lang, $this->editor,
                $at ? date( 'Y-m-d H:i:s', $at ) : null, $idx === array_key_last( $versions ) );
        }

        // the latest version ID mustn't point to a deleted version, so it's NULL if the page has no published version
        if( !$versions && $existing->contains( 'id', $page->latest_id ) )
        {
            $latest( $id = $page->versions()->where( 'published', true )->value( 'id' ) );
            $page->latest_id = $id;
        }

        // pages saved again by the same run must find their pending versions or skip the query if they have none
        if( $this->pendingVariants !== null && $versions ) {
            $this->pendingVariants[(string) $page->variant_id] ??= count( $this->pendingVariants );
        } elseif( $this->pendingVariants !== null ) {
            unset( $this->pendingVariants[(string) $page->variant_id] );
        }
    }


    /**
     * Returns the IDs of the page variants with pending versions of previous imports.
     *
     * They are fetched once so pages without drafts or scheduled versions don't need a query each.
     *
     * @return array<string, int> Positions by page variant ID
     */
    protected function pendingVariants(): array
    {
        return $this->pendingVariants ??= Version::where( 'versionable_type', PageVariant::class )->where( 'published', false )
            ->where( 'editor', $this->editor )->distinct()->pluck( 'versionable_id' )->map( strval( ... ) )->flip()->all();
    }
}
