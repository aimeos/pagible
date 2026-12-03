<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\DB;
use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Variants;
use Aimeos\Cms\Models\PageView;


/**
 * Saves the translations of the imported pages as page variants.
 *
 * The variants of the pages are fetched at once for a chunk of pages and translations changed in Pagible
 * since the last import are skipped. Used by Commands.
 */
trait SavesVariants
{
    /** @var array<string, array<string, PageView>> Variants of the pages by page ID and language fetched at once, each page is used once */
    protected array $prefetchedVariants = [];
    /** @var array{for: PageView, latest: string|null, page: PageView, content: array<int, array<string, mixed>>, hashes: array<string, string>}|null Source variant of the page whose translations are saved */
    protected ?array $variantSource = null;


    /**
     * Resets the variants of a previous run of the command.
     */
    protected function resetVariants(): void
    {
        $this->prefetchedVariants = [];
        $this->variantSource = null;
    }


    /**
     * Tests if the translation was changed in Pagible since the last import and warns that it's skipped.
     *
     * @param PageView|null $variant Existing variant of the page in the language
     * @param string $title Title of the translation
     * @param string $lang Language code of the translation
     */
    protected function skipsTranslation( ?PageView $variant, string $title, string $lang ): bool
    {
        if( $variant && $variant->editor !== $this->editor )
        {
            $this->warn( "  Skipped translation: {$title} [{$lang}] (changed in Pagible since the last import)" );
            return true;
        }

        return false;
    }


    /**
     * Saves the translations of a page as variants, translations changed in Pagible since the last import are skipped.
     *
     * @template T of array{language: array{lang: string, domain: string}, title: string}
     * @param array<string, PageView> $variants Variants of the page fetched before by language code
     * @param iterable<T> $rows Translations with their language and title
     * @param callable(T, PageView|null): (PageView|null) $save Saves the translation using the existing variant by saveVariant()
     * @return array<string, PageView> Variants including the saved ones by language code
     */
    protected function saveVariants( array $variants, iterable $rows, callable $save ): array
    {
        foreach( $rows as $row )
        {
            $lang = $row['language']['lang'];
            // translations changed in Pagible aren't overwritten
            $existing = $variants[$lang] ?? null;

            if( !$this->skipsTranslation( $existing, $row['title'], $lang ) && ( $variant = $save( $row, $existing ) ) ) {
                // later translations in the same language use the saved variant
                $variants[$lang] = $variant;
            }
        }

        return $variants;
    }


    /**
     * Fetches the variants of the pages in all languages including trashed ones at once, so variants() doesn't fetch them one by one.
     *
     * The previously prefetched variants are discarded unless they are kept.
     *
     * @param array<int, string> $pageIds IDs of the pages
     * @param bool $keep TRUE keeps the previously prefetched variants and only fetches the ones of the other pages
     */
    protected function prefetchVariants( array $pageIds, bool $keep = false ): void
    {
        $pageIds = array_values( array_unique( $pageIds ) );

        if( !$keep ) {
            $this->prefetchedVariants = [];
        }

        $pageIds = array_values( array_filter( $pageIds, fn( $id ) => !isset( $this->prefetchedVariants[$id] ) ) );

        foreach( array_chunk( $pageIds, DB::IN_SIZE ) as $chunk )
        {
            $this->prefetchedVariants += array_fill_keys( $chunk, [] );
            $this->prefetchedVariants = array_replace( $this->prefetchedVariants, $this->fetchVariants( $chunk ) );
        }

        // the variants contain the full pages in all languages, so only a limited number is kept
        $this->prefetchedVariants = Database::limit( $this->prefetchedVariants, DB::IN_SIZE, count( $pageIds ) );
    }


    /**
     * Returns the variants of the page prefetched by prefetchVariants() without using them up, unlike variants().
     *
     * Used for checks before the translations are saved, e.g. to compare the variants with the source records.
     *
     * @return array<string, PageView>|null Variants by language code or NULL if they weren't prefetched
     */
    protected function prefetchedVariants( PageView $page ): ?array
    {
        return $this->prefetchedVariants[(string) $page->id] ?? null;
    }


    /**
     * Returns the variants of the page in all languages including trashed ones at once.
     *
     * Variants prefetched by prefetchVariants() are used once because they are outdated after the translations have been saved.
     *
     * @return array<string, PageView> Variants by language code
     */
    protected function variants( PageView $page ): array
    {
        if( isset( $this->prefetchedVariants[$id = (string) $page->id] ) )
        {
            $variants = $this->prefetchedVariants[$id];
            unset( $this->prefetchedVariants[$id] );

            return $variants;
        }

        return $this->fetchVariants( $id )[$id] ?? [];
    }


    /**
     * Fetches the variants of the pages in all languages including trashed ones at once.
     *
     * @param array<int, string>|string $pageIds IDs of the pages or the ID of one page
     * @return array<string, array<string, PageView>> Variants by page ID and language code
     */
    private function fetchVariants( array|string $pageIds ): array
    {
        $variants = [];

        foreach( PageView::withTrashed()->allVariants( true )->whereKey( $pageIds )->get() as $variant )
        {
            if( $variant instanceof PageView ) {
                $variants[(string) $variant->id][(string) $variant->lang] = $variant;
            }
        }

        return $variants;
    }


    /**
     * Saves the translation of the page and warns if its URL is already used by another page.
     *
     * @param array{lang: string, domain: string} $language Language code and domain of the translation
     * @param array<string, mixed> $pageData Page data from pageData()
     * @param array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds?: array<int, string>, meta?: array<string, mixed>} $content Content elements, file IDs, shared element IDs and meta data
     * @param PageView|null $existing Variant in the language including trashed ones or NULL if there's none
     * @return PageView|null Saved variant or NULL if its URL is already used
     */
    protected function saveVariant( PageView $page, array $language, string $slug, array $pageData, array $content, ?PageView $existing ): ?PageView
    {
        // a page prefetched for the URL before is outdated
        $path = trim( $slug, '/' );
        unset( $this->domainPages[$this->domain ?? ''][$path], $this->domainPages[$language['domain']][$path] );

        // the source variant, its content and hashes are used for all translations of the same page version
        if( ( $this->variantSource['for'] ?? null ) !== $page || $this->variantSource['latest'] !== $page->latest_id ) {
            $this->variantSource = ['for' => $page, 'latest' => $page->latest_id] + Variants::source( $page );
        }

        if( !( $variant = Variants::save( $page, $language, $slug, $pageData, $content, $this->editor, $existing, $this->variantSource ) ) ) {
            $this->warn( "  Skipped translation: {$pageData['title']} (/{$slug}) [{$language['lang']}] (URL is used by another page)" );
        } else {
            $this->variantSaved( $variant );
        }

        return $variant;
    }


    /**
     * Called after saveVariant() has saved the translation of a page, e.g. to remember its URL.
     *
     * @param PageView $variant Saved variant
     */
    protected function variantSaved( PageView $variant ): void
    {
    }
}
