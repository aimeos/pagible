<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Typo3;

use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Date;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Typo3;
use Aimeos\Cms\Models\PageView;
use Illuminate\Support\Collection;
use Aimeos\Cms\DB as CmsDB;


/**
 * Fetches the content, file references and files of the next TYPO3 pages in import order at once
 * and skips the pages which weren't changed since the date of the --since option.
 */
trait Prefetch
{
    /** Number of the next pages in import order whose content records, file references and files are fetched at once */
    protected const CONTENT_SIZE = 100;
    /** Maximum number of cached modification times of the pages */
    protected const CHANGED_SIZE = 10000;

    /** @var list<object> TYPO3 pages in import order, so their content and modification times are fetched in chunks */
    protected array $sequence = [];

    /** @var array<int, int> Positions of the TYPO3 pages in $sequence by UID */
    protected array $positions = [];

    /** @var array{0: int, 1: int} First and next position in $sequence of the pages whose content was prefetched last */
    protected array $window = [0, 0];

    /** @var array<int, Collection<int, mixed>|null> Social media image references of the upcoming pages and their translations by page UID */
    protected array $ogImages = [];


    /**
     * Remembers the order the TYPO3 pages are imported in, so their content and the modification times for --since are fetched in chunks.
     *
     * @param array<int, object> $t3Pages TYPO3 pages in import order
     */
    protected function sequence( array $t3Pages ): void
    {
        $this->sequence = array_values( $t3Pages );
        $this->positions = array_flip( array_map( fn( $page ) => (int) ( $page->uid ?? 0 ), $this->sequence ) );
        $this->window = [0, 0];
    }


    /**
     * Fetches the content and downloads the files of the page and its translations before it's imported, so the batch transaction isn't kept open during the downloads.
     *
     * Pages which aren't imported again, e.g. unchanged ones or the ones only used as parent, are skipped.
     *
     * @param PageView|null $page Existing page with the URL of the TYPO3 page
     */
    protected function preload( object $t3Page, ?PageView $page ): void
    {
        if( $page && ( !$this->claimable( $page, $this->site->langOf( $t3Page ) ) || $this->unchangedPage( $t3Page ) ) ) {
            return;
        }

        $this->prefetchContent( $t3Page );

        $paths = $this->prefetching( function() use ( $t3Page ) {
            // the content records and file references are used again when the page and its translations are imported
            $records = $this->records->page( $t3Page );

            foreach( array_keys( $this->site->translationLanguages( $t3Page, $this->translationRecords( $t3Page )->pluck( 'sys_language_uid' ) ) ) as $langUid ) {
                $records = $records->concat( $this->records->page( $t3Page, $langUid ) );
            }

            return $this->prefetchRecords( $this->typo3, $records );
        } );

        if( $paths === null ) {
            return;
        }

        $this->prefetchFiles( $paths, false );

        // all files of the page are downloaded because they would be downloaded within the transaction of the page otherwise
        $this->download( [], array_filter( $paths, Typo3\Files::isUrl( ... ) ) );
    }


    /**
     * Fetches the content records, file references and files of the next pages in import order at once if the ones of the page aren't fetched yet.
     *
     * The content of unchanged pages isn't fetched for --since if the page is changed and the content of the pages
     * fetched before is replaced, so only the content of a limited number of pages is in memory.
     */
    protected function prefetchContent( object $t3Page ): void
    {
        $paths = $this->prefetching( function() use ( $t3Page ) {
            if( $this->records->prefetched( $t3Page ) ) {
                return null;
            }

            $uid = (int) ( $t3Page->uid ?? 0 );
            $pos = $this->positions[$uid] ?? null;

            // unchanged pages are imported if they don't exist, their content is fetched on its own instead of fetching the upcoming pages again
            if( $pos !== null && $pos >= $this->window[0] && $pos < $this->window[1] ) {
                return null;
            }

            $size = $this->contentSize();
            $this->window = $pos !== null ? [$pos, $pos + $size] : [0, 0];
            $t3Pages = $pos !== null ? array_slice( $this->sequence, $pos, $size ) : [$t3Page];

            // unchanged pages are only left out if the page is changed, an unchanged page is imported because it doesn't exist and so are probably the next ones
            if( !$this->unchangedPage( $t3Page ) ) {
                $t3Pages = array_filter( $t3Pages, fn( $page ) => $page === $t3Page || !$this->unchangedPage( $page ) );
            }

            $translated = array_filter( $t3Pages, fn( $page ) => isset( $this->translated[(int) ( $page->uid ?? 0 )] ) );

            // the translations of the pages are replaced by the ones of the upcoming pages, pages without imported translations get an empty list so they aren't fetched again
            $this->translations = [];
            $uids = array_map( fn( $page ) => (int) ( $page->uid ?? 0 ), $translated );
            $this->translations = $this->reader->translatedPages( $uids, $this->langUids )
                ->groupBy( fn( $page ) => (int) $page->l10n_parent )->all() + array_fill_keys( $uids, Collection::make() );

            $records = $this->records->prefetch( $t3Pages, $translated );
            $refs = $this->typo3->refs()->ahead( $records );

            // the shared elements of previous imports are fetched for the content shown by several pages at once
            $this->prefetchShared( $records );

            // the social media images of the pages and their translations are fetched at once
            $this->ogImages = [];

            if( ( $first = reset( $t3Pages ) ) && property_exists( $first, 'og_title' ) )
            {
                $uids = array_map( fn( $page ) => (int) ( $page->uid ?? 0 ), $t3Pages );
                $uids = array_merge( $uids, ...array_map( fn( $list ) => $list->map( fn( $page ) => (int) ( $page->uid ?? 0 ) )->all(), array_values( $this->translations ) ) );
                $this->ogImages = array_fill_keys( $uids, null );

                foreach( $this->pageImages( $uids ) as $uid => $list )
                {
                    $this->ogImages[(int) $uid] = $list;
                    $refs = $refs->concat( $list );
                }
            }

            return $this->files->paths( $refs, $this->typo3->refs()->texts( $records ) );
        } );

        if( $paths === null ) {
            return;
        }

        $this->prefetchFiles( $paths );
    }


    /**
     * Executes the callback which prefetches records and files of the next pages.
     *
     * @template T
     * @param \Closure(): T $fn Callback
     * @return T|null Result of the callback or NULL on failure, the errors other than concurrency errors are reported when the page is imported
     */
    protected function prefetching( \Closure $fn ): mixed
    {
        try {
            return $fn();
        } catch( \Exception $e ) {
            // the import of the page can't continue after deadlocks and lost locks
            if( $this->causedByConcurrencyError( $e ) ) {
                throw $e;
            }
        }

        return null;
    }


    /**
     * Imports the social media image of the TYPO3 page or page translation and returns its file ID.
     *
     * @param int $uid UID of the TYPO3 page or page translation
     */
    protected function ogImage( int $uid ): ?string
    {
        $refs = array_key_exists( $uid, $this->ogImages ) ? $this->ogImages[$uid] : $this->pageImages( [$uid] )->get( $uid );

        // the next image is used if the file of the Open Graph image isn't available
        foreach( $refs ?? [] as $ref )
        {
            if( ( $id = $this->attempt( $this->refLabel( $ref ), fn() => $this->files->reference( $ref ) ) ) !== null ) {
                return $id;
            }
        }

        return null;
    }


    /**
     * Fetches the social media image references of the TYPO3 pages or page translations grouped by page UID.
     *
     * @param array<int, int> $uids UIDs of the pages in default language or of their translations
     * @return Collection<int|string, Collection<int, mixed>>
     */
    protected function pageImages( array $uids ): Collection
    {
        // the Twitter card image is only used if there's no Open Graph image or its file isn't available
        return $this->reader->references( 'pages', ['og_image', 'twitter_image'], $uids )
            ->map( fn( $refs ) => $refs->sortBy( fn( $ref ) => ( $ref->fieldname ?? 'og_image' ) === 'og_image' ? 0 : 1 )->values() );
    }


    /**
     * Returns the number of the next pages whose content is fetched at once.
     *
     * The content of each page is fetched for every imported language, so fewer pages are
     * fetched for more languages to keep the number of content records in memory similar.
     * The content of at least ten pages is fetched at once, for two languages or less CONTENT_SIZE.
     */
    protected function contentSize(): int
    {
        return min( static::CONTENT_SIZE, max( 10, intdiv( static::CONTENT_SIZE * 3, 1 + count( $this->langUids ) ) ) );
    }


    /**
     * Tests if the TYPO3 page including its translations and content wasn't changed since the date of the --since option.
     */
    protected function unchangedPage( object $t3Page ): bool
    {
        $uid = (int) ( $t3Page->uid ?? 0 );

        // the modification times of the next pages in import order are fetched at once
        if( $this->since !== null && !array_key_exists( $uid, $this->changed ) ) {
            $this->fetchChanged( isset( $this->positions[$uid] ) ? array_slice( $this->sequence, $this->positions[$uid], CmsDB::IN_SIZE ) : [$t3Page] );
        }

        return $this->unchangedSince( $uid );
    }


    /**
     * Fetches the last modification times of the TYPO3 pages including the pages their content is taken from.
     *
     * The content can be taken from another page or from the pages of the content records shown by
     * the content shortcuts, e.g. folders which aren't imported themselves.
     *
     * @param array<int, object> $t3Pages TYPO3 pages in default language
     */
    protected function fetchChanged( array $t3Pages ): void
    {
        $uids = array_map( fn( $page ) => (int) ( $page->uid ?? 0 ), $t3Pages );
        // the content source and the shortcut pages leading to the page whose content is shown
        $sources = array_map( fn( $page ) => array_values( array_unique( array_filter( $this->records->sourceChain( $page ),
            fn( $uid ) => $uid > 0 && $uid !== (int) ( $page->uid ?? 0 ) ) ) ), $t3Pages );
        $sourceUids = array_merge( ...array_values( $sources ) ?: [[]] );
        // only the content shortcuts of the pages whose content is shown count, not the ones of the shortcut pages leading to them
        $shown = array_map( fn( $page ) => $this->records->sourcePage( $page ), $t3Pages );
        $targets = $this->records->shortcutTargets( array_values( array_unique( $shown ) ) );
        $pids = $targets ? $this->reader->contentPids( array_merge( ...array_values( $targets ) ) ) : [];
        $times = $this->reader->changed( array_merge( $uids, $sourceUids, array_values( $pids ) ) );

        if( !$times && !$this->changed ) {
            $this->warn( 'No modification dates of the TYPO3 pages found, all pages are imported.' );
        }

        foreach( $uids as $idx => $uid )
        {
            // pages without modification time are changed
            $time = $times[$uid] ?? Date::UNKNOWN_TIME;
            $contents = $targets[$shown[$idx]] ?? [];

            foreach( $sources[$idx] as $source ) {
                $time = max( $time, $times[$source] ?? Date::UNKNOWN_TIME );
            }

            // content records which don't exist anymore don't change the page
            foreach( $contents as $content ) {
                $time = isset( $pids[$content] ) ? max( $time, $times[$pids[$content]] ?? Date::UNKNOWN_TIME ) : $time;
            }

            $this->changed[$uid] = $time;
        }

        $this->changed = Database::limit( $this->changed, static::CHANGED_SIZE, count( $t3Pages ) );
    }
}
