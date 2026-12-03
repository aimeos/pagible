<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\DB;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;
use Illuminate\Support\Collection;


/**
 * Disables the pages of previous imports whose source records aren't imported any more.
 *
 * The pages don't store the IDs of their source records, they are found by their URL paths like by savePage(). Records
 * which were deleted, unpublished, moved out of the imported part of the source or aren't selected any more get no URL
 * path of the current import. Their pages and the variants of their translations are disabled by a new version, so they
 * are enabled again by the next import which renders their records. Only enabled content pages of the import with the
 * same editor, language and domain are disabled, i.e. not the root page, link pages like menus and redirects unless
 * the import replaces them, see vanishedScope(), pages and variants changed in Pagible since or pages of other domains
 * and languages.
 *
 * The class using the trait returns the URL paths of the imported records by importedPaths() and defines why the pages are
 * disabled by the VANISHED_REASON and VANISHED_SOURCE constants.
 */
trait Vanished
{
    /**
     * Disables the pages of previous imports whose source records aren't imported any more and their variants.
     *
     * Pages saved by this import are never disabled. Pages using the URL path of an imported record aren't
     * disabled either, e.g. if their import failed or was skipped this time.
     * The variants, their pages and published versions are fetched for a chunk of pages at once.
     *
     * @param array{lang: string, domain: string}|null $language Language and domain of the pages or NULL for the ones of the imported pages
     */
    protected function disableVanished( ?array $language = null ): void
    {
        $count = 0;

        foreach( $this->vanishedChunks( $language ) as [$chunk, $variants] )
        {
            $all = $variants->flatten( 1 );
            $views = $this->vanishedViews( $all );
            $published = Pages::publishedVersions( $all->pluck( 'id' )->map( strval( ... ) )->all() );

            foreach( $chunk as $page )
            {
                $path = '/' . ltrim( (string) $page->path, '/' );
                $list = $variants->get( (string) $page->page_id, Collection::make() )->map( fn( $variant ) => $views[(string) $variant->id] ?? null )->filter();

                // variants without page can't be disabled, pages without disabled variants aren't counted
                foreach( $disabled = $this->disablePage( $path, $list, $published ) as $view ) {
                    $this->notice( 'Disabled', '/' . ltrim( (string) $view->path, '/' ) . " [{$view->lang}]", static::VANISHED_REASON );
                }

                $count += (int) ( $disabled !== [] );
            }
        }

        if( $count ) {
            $this->warn( $this->vanishedMessage( $count ) );
        }
    }


    /**
     * Lists the pages and variants of previous imports which an import would disable, see disableVanished().
     *
     * The dry run saves no pages, so only the URL paths of the imported records decide. Like disablePage(),
     * variants without page or published version aren't listed because they can't be disabled.
     *
     * @param array{lang: string, domain: string}|null $language Language and domain of the pages or NULL for the ones of the imported pages
     */
    protected function printVanished( ?array $language = null ): void
    {
        foreach( $this->vanishedChunks( $language ) as [$chunk, $variants] )
        {
            $all = $variants->flatten( 1 );
            $views = $this->vanishedViews( $all );
            $published = Pages::publishedIds( $all->pluck( 'id' )->map( strval( ... ) )->all() );

            foreach( $chunk as $page )
            {
                foreach( $variants->get( (string) $page->page_id, Collection::make() ) as $variant )
                {
                    if( isset( $views[(string) $variant->id], $published[(string) $variant->id] ) ) {
                        $this->line( '  Disable /' . ltrim( (string) $variant->path, '/' ) . " [{$variant->lang}] (" . static::VANISHED_REASON . ')' );
                    }
                }
            }
        }
    }


    /**
     * Returns the pages in the languages of the variants, fetched at once with one query per language.
     *
     * @param Collection<int, PageVariant> $variants Variants of the vanished pages
     * @return array<string, PageView> Pages by variant ID
     */
    protected function vanishedViews( Collection $variants ): array
    {
        $views = [];

        foreach( $variants->groupBy( fn( $variant ) => (string) $variant->lang ) as $lang => $list )
        {
            /** @var PageView $view */
            foreach( PageView::language( (string) $lang )->whereKey( $list->pluck( 'page_id' )->map( strval( ... ) )->unique()->values()->all() )->get() as $view ) {
                $views[(string) $view->variant_id] = $view;
            }
        }

        return $views;
    }


    /**
     * Returns the vanished pages in chunks together with their variants fetched at once for each chunk.
     *
     * @param array{lang: string, domain: string}|null $language Language and domain of the pages or NULL for the ones of the imported pages
     * @return \Generator<int, array{0: Collection<int, PageVariant>, 1: Collection<string, Collection<int, PageVariant>>}> Pages and their variants by page ID
     */
    protected function vanishedChunks( ?array $language ): \Generator
    {
        foreach( $this->vanishedPages( $language )->chunk( DB::IN_SIZE ) as $chunk ) {
            yield [$chunk, $this->vanishedVariants( $chunk->pluck( 'page_id' )->map( strval( ... ) )->all(), $language['lang'] ?? null )];
        }
    }


    /**
     * Returns the enabled content pages of previous imports which aren't used by the current import.
     *
     * Trashed pages and variants aren't returned, pages with a variant in the import language changed in Pagible since
     * have another editor. The pages saved by this import are skipped while reading because the lists can be too long for
     * the query, so only the few vanished ones of the many pages of the import are hydrated and kept.
     *
     * @param array{lang: string, domain: string}|null $language Language and domain of the pages or NULL for the ones of the imported pages
     * @return Collection<int, PageVariant> Variants of the pages in the import language with page ID, path and language
     */
    protected function vanishedPages( ?array $language = null ): Collection
    {
        $known = $this->importedPaths();

        return $this->vanishedScope( PageVariant::whereHas( 'page', fn( $query ) => $query->withoutTrashed() ) )
            ->where( 'domain', $language['domain'] ?? $this->domain )->where( 'lang', $language['lang'] ?? $this->lang )->where( 'editor', $this->editor )
            ->where( 'tag', '!=', Pages::TAG_ROOT )->where( 'status', '!=', Pages::STATUS_DISABLED )
            ->orderBy( 'path' )->select( ['id', 'page_id', 'path', 'lang'] )->cursor()
            ->filter( fn( $variant ) => !isset( $this->usedPages[(string) $variant->page_id] ) && !isset( $known[trim( (string) $variant->path, '/' )] ) )
            ->values()->collect();
    }


    /**
     * Returns the enabled variants of the vanished pages saved by previous imports, the one in the import language first.
     *
     * Variants changed in Pagible since have another editor and aren't returned, like they aren't overwritten by the import.
     *
     * @param array<int, string> $pageIds IDs of the vanished pages
     * @param string|null $lang Language of the vanished pages or NULL for the one of the imported pages
     * @return Collection<string, Collection<int, PageVariant>> Variants with ID, page ID, language and path by page ID
     */
    protected function vanishedVariants( array $pageIds, ?string $lang = null ): Collection
    {
        if( $pageIds === [] ) {
            return Collection::make();
        }

        $lang ??= $this->lang;
        $variants = PageVariant::whereIn( 'page_id', $pageIds )->where( 'editor', $this->editor )->where( 'status', '!=', Pages::STATUS_DISABLED )
            ->select( ['id', 'page_id', 'path', 'lang'] )->get()
            ->sortBy( fn( $variant ) => $variant->lang === $lang ? '' : (string) $variant->lang );

        $grouped = [];

        foreach( $variants as $variant ) {
            $grouped[(string) $variant->page_id][] = $variant;
        }

        /** @var Collection<string, Collection<int, PageVariant>> */
        return Collection::make( $grouped )->map( fn( array $list ) => Collection::make( $list ) );
    }


    /**
     * Limits the query for the vanished pages, e.g. to the pages below the parent page of the import.
     *
     * Link pages like menus and redirects aren't disabled by default, only if the records replace the redirects of previous imports.
     *
     * @param \Illuminate\Database\Eloquent\Builder<PageVariant> $query Query for the page variants
     * @return \Illuminate\Database\Eloquent\Builder<PageVariant> Limited query
     */
    protected function vanishedScope( \Illuminate\Database\Eloquent\Builder $query ): \Illuminate\Database\Eloquent\Builder
    {
        return $this->replacesRedirects ? $query : $query->where( 'to', '' );
    }


    /**
     * Returns the URL paths of the records selected for the import, also of the ones which weren't saved.
     *
     * @return array<string, bool> URL paths without slashes as keys
     */
    abstract protected function importedPaths(): array;


    /**
     * Returns the warning shown after disabling the pages of previous imports.
     *
     * @param int $count Number of disabled pages
     */
    protected function vanishedMessage( int $count ): string
    {
        return "Disabled {$count} pages of previous imports whose " . static::VANISHED_SOURCE . " aren't imported any more.";
    }
}
