<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Typo3;

use Aimeos\Cms\Import\Database;
use Illuminate\Support\Collection;


/**
 * Selects the TYPO3 content records of a page, expands the content shortcuts and
 * marks the records which are stored as shared Pagible elements.
 */
class Records
{
    /** Maximum number of cached content records referenced by shortcuts */
    protected const CACHE_SIZE = 10000;

    /** Maximum nesting level of content shortcuts, deeper ones aren't expanded */
    protected const MAX_DEPTH = 50;

    /** Maximum number of records shown by the content shortcuts of a page, e.g. against shortcuts referencing each other repeatedly */
    protected const MAX_EXPANDED = 5000;

    /** @var array<int, mixed> Content records in default language referenced by shortcuts or NULL by UID */
    protected array $targetRecords = [];

    /** @var array<string, mixed> Translations of the content records referenced by shortcuts or NULL by "<lang UID>:<UID>" */
    protected array $targetOverlays = [];

    /** UID of the page whose content records in default language were fetched last */
    protected ?int $lastPage = null;

    /** @var Collection<int, mixed> Content records in default language of the page fetched last */
    protected Collection $lastRecords;

    /** @var Collection<int|string, Collection<int, mixed>>|null Translated content records of the page fetched last grouped by language UID */
    protected ?Collection $lastTranslated = null;

    /** @var array<int, Collection<int, mixed>> Prefetched content records in default language of the upcoming pages by page UID */
    protected array $contents = [];

    /** @var array<int, Collection<int, mixed>> Prefetched translated content records of the upcoming pages by page UID */
    protected array $translations = [];

    /** @var array<int, bool>|null UIDs of the content records referenced by shortcuts */
    protected ?array $referenced = null;

    /** @var array<int, bool>|null UIDs of the pages whose content is shown by other pages */
    protected ?array $sourcePages = null;

    /** @var array<int, list<int>>|null Targets of the content shortcuts by shortcut UID */
    protected ?array $shortcutTargets = null;

    /** @var array<int, list<int>> UIDs of the content shortcuts by page UID */
    protected array $shortcutPages = [];

    /** TYPO3 page whose content records are returned by page() */
    protected ?object $current = null;

    /** @var Collection<int, mixed> Content shortcuts in default language with their UIDs, pages and targets */
    protected Collection $shortcuts;

    /** @var array<int, list<int>> UIDs of the pages visited until the page whose content is shown by UID of the "content_from_pid" source pages */
    protected array $sourceUids = [];

    /** @var array<int, bool> If the content of the page isn't visible for all visitors by page UID, see hiddenPage() */
    protected array $hiddenPages = [];

    /** Number of records the content shortcuts of the current page can still show, see expand() */
    protected int $expandable = self::MAX_EXPANDED;

    /** If expanding the content shortcuts of the current page was stopped and reported already */
    protected bool $stopped = false;


    /**
     * The content records are fetched for a limited number of pages because all content of large sites doesn't fit into memory.
     *
     * @param Tree $tree TYPO3 page tree with the pages whose content is imported, see sourcePage()
     * @param Reader $reader Reads the content records of the TYPO3 installation
     * @param Layouts $layouts Orders the content records by the backend layouts of the pages
     * @param array<int, int> $langUids UIDs of the TYPO3 languages whose translated content records are imported
     * @param Site|null $site Returns the TYPO3 fallback type ("strict", "fallback" or "free") of the languages in the sites of the pages, "strict" by default
     * @param (\Closure(string): void)|null $warn Reports content shortcuts which aren't expanded completely
     */
    public function __construct( protected Tree $tree, protected Reader $reader, protected Layouts $layouts,
        protected array $langUids = [], protected ?Site $site = null, protected ?\Closure $warn = null )
    {
        $this->shortcuts = $reader->shortcuts();
    }


    /**
     * Fetches the content records of the upcoming pages at once and replaces the ones fetched before.
     *
     * @param iterable<object> $t3Pages TYPO3 pages whose content records in default language are fetched
     * @param iterable<object> $translatedPages TYPO3 pages whose translated content records are fetched too
     * @return Collection<int, mixed> Fetched content records which are not expanded and the target records of their shortcuts
     */
    public function prefetch( iterable $t3Pages, iterable $translatedPages ): Collection
    {
        $pids = $translatedPids = [];

        // pages showing the content of hidden or restricted pages have no content
        foreach( $t3Pages as $t3Page )
        {
            if( !$this->hiddenSource( $t3Page ) ) {
                $pids[$this->sourcePage( $t3Page )] = true;
            }
        }

        foreach( $translatedPages as $t3Page )
        {
            if( !$this->hiddenSource( $t3Page ) ) {
                $translatedPids[$this->sourcePage( $t3Page )] = true;
            }
        }

        $this->contents = array_fill_keys( array_keys( $pids ), Collection::make() );
        $this->translations = array_fill_keys( array_keys( $translatedPids ), Collection::make() );

        $records = $pids ? $this->reader->content( array_keys( $pids ) ) : Collection::make();
        $translated = $translatedPids ? $this->reader->translatedContent( array_keys( $translatedPids ), $this->langUids ) : Collection::make();

        foreach( $records->groupBy( fn( $record ) => (int) ( $record->pid ?? 0 ) ) as $pid => $list ) {
            $this->contents[$pid] = $list->values();
        }

        foreach( $translated->groupBy( fn( $record ) => (int) ( $record->pid ?? 0 ) ) as $pid => $list ) {
            $this->translations[$pid] = $list->values();
        }

        // the targets of the shortcuts are fetched for all pages at once, so expand() doesn't fetch them per page
        $all = $records->concat( $translated );

        return $all->concat( $this->fetch( $all ) );
    }


    /**
     * Returns the UIDs of the content records shown by the content shortcuts of the TYPO3 pages including the ones of nested shortcuts.
     *
     * @param array<int, int> $pids UIDs of the TYPO3 pages
     * @return array<int, list<int>> UIDs of the content records by page UID, only for pages with content shortcuts
     */
    public function shortcutTargets( array $pids ): array
    {
        if( $this->shortcutTargets === null )
        {
            $this->shortcutTargets = [];

            foreach( $this->shortcuts as $record )
            {
                $this->shortcutTargets[$uid = (int) ( $record->uid ?? 0 )] = $this->targets( $record );
                $this->shortcutPages[(int) ( $record->pid ?? 0 )][] = $uid;
            }
        }

        $result = [];

        foreach( $pids as $pid )
        {
            if( !isset( $this->shortcutPages[$pid] ) ) {
                continue;
            }

            $uids = [];
            $stack = $this->shortcutPages[$pid];

            // the shortcuts of the page aren't shown records themselves but the targets of nested shortcuts are
            while( ( $uid = array_pop( $stack ) ) !== null )
            {
                foreach( $this->shortcutTargets[$uid] ?? [] as $target )
                {
                    if( !isset( $uids[$target] ) )
                    {
                        $uids[$target] = true;
                        $stack[] = $target;
                    }
                }
            }

            $result[$pid] = array_keys( $uids );
        }

        return $result;
    }


    /**
     * Tests if the content records of the TYPO3 page in default language are already fetched.
     */
    public function prefetched( object $t3Page ): bool
    {
        $uid = $this->sourcePage( $t3Page );

        return $uid === $this->lastPage || isset( $this->contents[$uid] ) || $this->hiddenSource( $t3Page );
    }


    /**
     * Returns the expanded content records of a TYPO3 page with the records of the containers after their container.
     *
     * For translations, the translated records and the records for all languages are returned.
     * The records are copies with the TYPO3 column of their outermost container in "_pagible_column"
     * and containers are marked by "_pagible_container". Pages showing the content of a hidden or
     * restricted page have no content like in TYPO3.
     *
     * @param int|null $langUid TYPO3 language UID of the translation or NULL for the default language
     * @return Collection<int, mixed>
     */
    public function page( object $t3Page, ?int $langUid = null ): Collection
    {
        if( $this->hiddenSource( $t3Page ) ) {
            return Collection::make();
        }

        $contentPageUid = $this->sourcePage( $t3Page );
        $this->current = $t3Page;

        // the translations of a page use the records for all languages of the page fetched before
        if( $this->lastPage !== $contentPageUid )
        {
            $this->lastRecords = $this->contents[$contentPageUid] ?? $this->reader->content( [$contentPageUid] );
            $this->lastTranslated = isset( $this->translations[$contentPageUid] ) ? $this->group( $this->translations[$contentPageUid] ) : null;
            $this->lastPage = $contentPageUid;
        }

        $records = $this->lastRecords;

        if( $langUid !== null )
        {
            // the translated records of all languages are fetched once when the first translation is imported
            $this->lastTranslated ??= $this->group( $this->reader->translatedContent( [$contentPageUid], $this->langUids ) );

            $records = $this->overlay( $records, $this->lastTranslated->get( $langUid ) ?? Collection::make(), $langUid );
        }

        // records shown on other pages are marked as shared by expand() because their page is a content source
        return $this->nest( $this->expand( $this->layouts->sort( $records, $t3Page ), $langUid ) );
    }


    /**
     * Orders the content records of containers directly after their container, e.g. of EXT:container or EXT:gridelements.
     *
     * The children are ordered by the column of the container and their sorting. Children whose
     * container isn't shown, e.g. because it's hidden, aren't shown by TYPO3 either.
     * Translated children reference the container in default language.
     *
     * @param Collection<int, mixed> $records Content records in their order
     * @return Collection<int, mixed> Copies of the content records in their order with the children after their container
     */
    protected function nest( Collection $records ): Collection
    {
        $uids = $byUid = $children = $list = [];

        foreach( $records as $record )
        {
            $byUid[$uid = (int) ( $record->uid ?? 0 )] = $record;
            $uids[$uid] = $uid;

            if( $source = (int) ( $record->l18n_parent ?? 0 ) ) {
                $uids[$source] ??= $uid;
            }
        }

        foreach( $records as $record )
        {
            if( !( $parent = $this->container( $record ) ) ) {
                $list[] = $record;
            } elseif( isset( $uids[$parent] ) && $uids[$parent] !== (int) ( $record->uid ?? 0 ) ) {
                $children[$uids[$parent]][] = $record;
            }
        }

        foreach( $children as $parent => $items )
        {
            usort( $items, fn( $a, $b ) => [$this->containerColumn( $a ), (int) ( $a->sorting ?? 0 ), (int) ( $a->uid ?? 0 )]
                <=> [$this->containerColumn( $b ), (int) ( $b->sorting ?? 0 ), (int) ( $b->uid ?? 0 )] );
            $children[$parent] = $items;
        }

        // the column of the outermost container is the TYPO3 column of the content inside containers
        // translated children reference the container in default language, so its translation is used
        $column = function( object $record ) use ( $byUid, $uids ) {
            for( $depth = 0; $depth < 20 && ( $parent = $byUid[$uids[$this->container( $record )] ?? 0] ?? null ); $depth++ ) {
                $record = $parent;
            }

            return (int) ( $record->colPos ?? 0 );
        };

        // records shown several times like targets of shortcuts are kept, the containers they are in only guard against cycles
        $result = [];
        $add = function( \stdClass $record, array $seen = [] ) use ( &$add, &$result, $children, $column ) {
            if( isset( $seen[$uid = (int) ( $record->uid ?? 0 )] ) ) {
                return;
            }

            // the records are shared by the pages and languages whose columns and containers differ
            $seen[$uid] = true;
            $result[] = $copy = clone $record;
            $copy->_pagible_column = $column( $record );

            // containers have no content of their own and aren't reported as unknown content types
            if( !empty( $children[$uid] ) ) {
                $copy->_pagible_container = true;
            }

            foreach( $children[$uid] ?? [] as $child ) {
                $add( $child, $seen );
            }
        };

        foreach( $list as $record ) {
            $add( $record );
        }

        return Collection::make( $result );
    }


    /**
     * Returns the column of the content record inside its container.
     */
    protected function containerColumn( object $record ): int
    {
        return (int) ( !empty( $record->tx_gridelements_container ) && empty( $record->tx_container_parent )
            ? $record->tx_gridelements_columns ?? 0 : $record->colPos ?? 0 );
    }


    /**
     * Returns the UID of the container of the content record or 0 if it's not inside a container.
     */
    protected function container( object $record ): int
    {
        return (int) ( ( $record->tx_container_parent ?? 0 ) ?: ( $record->tx_gridelements_container ?? 0 ) );
    }


    /**
     * Returns the content records of a translation like TYPO3 shows them depending on the fallback type of the language.
     *
     * "strict" (default): the translations of the records in default language are shown in their place,
     * untranslated records are skipped and records without translation source ("floating" records) are
     * shown too. "fallback": the translations are shown in place of their source records, untranslated
     * records are shown in default language and floating records aren't shown. "free": only the records
     * of the language are shown in their own order. The records for all languages are shown in all modes.
     *
     * @param Collection<int, mixed> $records Content records in default language and for all languages
     * @param Collection<int, mixed> $translated Content records of the language
     * @param int $langUid TYPO3 language UID
     * @return Collection<int, mixed> Content records ordered by their sorting
     */
    protected function overlay( Collection $records, Collection $translated, int $langUid ): Collection
    {
        $all = $records->filter( fn( $record ) => (int) ( $record->sys_language_uid ?? 0 ) === -1 );
        $mode = $this->mode( $langUid );
        $sort = fn( Collection $list ) => $list->sortBy( fn( $record ) => [(int) ( $record->sorting ?? 0 ), (int) ( $record->uid ?? 0 )] )->values();

        if( $mode === 'free' ) {
            return $sort( $translated->concat( $all ) );
        }

        $overlays = $translated->filter( fn( $record ) => (int) ( $record->l18n_parent ?? 0 ) > 0 )->keyBy( fn( $record ) => (int) $record->l18n_parent );
        // TYPO3 shows floating records only for "strict" (overlays with floating records), not for "fallback" (mixed overlays)
        $list = $mode === 'strict' ? $translated->filter( fn( $record ) => (int) ( $record->l18n_parent ?? 0 ) === 0 )->values()->all() : [];

        foreach( $records as $record )
        {
            if( (int) ( $record->sys_language_uid ?? 0 ) === -1 ) {
                $list[] = $record;
            } elseif( $overlay = $overlays->get( (int) ( $record->uid ?? 0 ) ) ) {
                // translations are shown at the position of their source record
                $list[] = (object) ( ['colPos' => $record->colPos ?? 0, 'sorting' => $record->sorting ?? 0] + get_object_vars( $overlay ) );
            } elseif( $mode === 'fallback' ) {
                $list[] = $record;
            }
        }

        return $sort( Collection::make( $list ) );
    }


    /**
     * Replaces TYPO3 content shortcuts with their canonical target records and
     * marks every referenced source record for Pagible shared-element storage.
     *
     * @param Collection<int, mixed> $records
     * @return Collection<int, mixed>
     */
    protected function expand( Collection $records, ?int $langUid = null ): Collection
    {
        $this->sources();
        $targets = $this->fetch( $records );

        if( $langUid !== null ) {
            $this->fetchOverlays( $targets, $langUid );
        }

        // the budget is shared by all shortcuts of the page, so nested shortcuts can't multiply the records unlimited
        $this->expandable = static::MAX_EXPANDED;
        $this->stopped = false;

        return $records->flatMap( fn( $record ) => $this->expandRecord( $record, langUid: $langUid ) )->values();
    }


    /**
     * Returns the content records which are stored as shared Pagible elements because other pages show them.
     *
     * These are the records referenced by content shortcuts and the records of the pages whose content
     * is shown by other pages, so the shared elements of the upcoming pages can be fetched at once.
     *
     * @param iterable<object> $records Content records, e.g. returned by prefetch()
     * @return Collection<int, object> Shared content records except shortcuts
     */
    public function shared( iterable $records ): Collection
    {
        $this->sources();

        return Collection::make( $records )->filter( fn( $record ) => (string) ( $record->CType ?? '' ) !== 'shortcut' && (
            isset( $this->referenced[(int) ( $record->l18n_parent ?? 0 ) ?: (int) ( $record->uid ?? 0 )] )
            || isset( $this->sourcePages[(int) ( $record->pid ?? 0 )] )
        ) )->values();
    }


    /**
     * Collects the UIDs of the content records referenced by shortcuts and of the pages whose content is shown by other pages once.
     */
    protected function sources(): void
    {
        if( $this->referenced !== null && $this->sourcePages !== null ) {
            return;
        }

        $this->referenced = $this->sourcePages = [];

        foreach( $this->shortcuts as $record )
        {
            foreach( $this->targets( $record ) as $uid ) {
                $this->referenced[$uid] = true;
            }
        }

        foreach( $this->tree->pages() as $page )
        {
            if( (int) ( $page->content_from_pid ?? 0 ) > 0 && !$this->hiddenSource( $page ) ) {
                $this->sourcePages[$this->sourcePage( $page )] = true;
            }
        }
    }


    /**
     * Expands one TYPO3 shortcut recursively while retaining its placement.
     *
     * @param array<int, bool> $seen
     * @return list<object>
     */
    protected function expandRecord( object $record, ?object $placement = null, ?string $kind = null, array $seen = [], ?int $langUid = null ): array
    {
        $uid = (int) ( $record->uid ?? 0 );
        // translations are referenced by the UIDs of their source records
        $canonical = (int) ( $record->l18n_parent ?? 0 ) ?: $uid;

        if( (string) ( $record->CType ?? '' ) === 'shortcut' )
        {
            if( isset( $seen[$uid] ) ) {
                return [];
            }

            if( count( $seen ) >= static::MAX_DEPTH )
            {
                $this->stop( $uid, sprintf( 'they are nested more than %d levels', static::MAX_DEPTH ) );
                return [];
            }

            $seen[$uid] = true;
            $placement ??= $record;
            $kind ??= (string) ( $record->_pagible_shared ?? 'reference' );
            $result = [];

            foreach( $this->targets( $record ) as $targetUid )
            {
                if( !( $target = $this->target( $targetUid ) ) || $targetUid === $uid || !( $target = $this->translation( $target, $langUid ) ) ) {
                    continue;
                }

                if( $this->expandable-- <= 0 )
                {
                    $this->stop( $uid, sprintf( 'they show more than %d records', static::MAX_EXPANDED ) );
                    break;
                }

                array_push( $result, ...$this->expandRecord( $target, $placement, $kind, $seen, $langUid ) );
            }

            return $result;
        }

        $kind ??= (string) ( $record->_pagible_shared ?? '' );

        if( $kind === '' && ( isset( $this->referenced[$canonical] ) || isset( $this->sourcePages[(int) ( $record->pid ?? 0 )] ) ) ) {
            $kind = 'reference';
        }

        if( !$placement && $kind === '' ) {
            return [$record];
        }

        $data = get_object_vars( $record );

        if( $placement )
        {
            $placement = get_object_vars( $placement );
            $data['colPos'] = (int) ( $placement['colPos'] ?? $data['colPos'] ?? 0 );
            $data['sorting'] = (int) ( $placement['sorting'] ?? $data['sorting'] ?? 0 );

            // the target is shown in the container of the shortcut, not in its own one which isn't on the page
            foreach( ['tx_container_parent', 'tx_gridelements_container', 'tx_gridelements_columns'] as $name )
            {
                if( isset( $data[$name] ) || isset( $placement[$name] ) ) {
                    $data[$name] = (int) ( $placement[$name] ?? 0 );
                }
            }
        }

        if( $kind !== '' )
        {
            $data['_pagible_shared'] = $kind;
            $data['_pagible_shared_page'] = (int) ( $record->_pagible_shared_page ?? $record->pid ?? 0 );
            $data['_pagible_shared_uid'] = (int) ( $record->_pagible_shared_uid ?? $uid );
        }

        return [(object) $data];
    }


    /**
     * Reports once per page that its content shortcuts aren't expanded completely.
     *
     * @param int $uid UID of the content shortcut whose targets aren't expanded
     * @param string $reason Reason why the targets aren't expanded
     */
    protected function stop( int $uid, string $reason ): void
    {
        if( !$this->stopped && $this->warn ) {
            ( $this->warn )( sprintf( 'Stopped expanding content shortcut [%d] of page [%d] because %s', $uid, (int) ( $this->current->uid ?? 0 ), $reason ) );
        }

        $this->stopped = true;
    }


    /**
     * Fetches the targets of the shortcuts and their nested shortcuts at once per level.
     *
     * The targets fetched before are kept as the newest ones, so they are discarded last.
     *
     * @param Collection<int, mixed> $records Content records
     * @return Collection<int, mixed> Existing target records of the shortcuts including the ones of nested shortcuts
     */
    protected function fetch( Collection $records ): Collection
    {
        $found = [];

        while( $records->isNotEmpty() )
        {
            $uids = $records->filter( fn( $record ) => (string) ( $record->CType ?? '' ) === 'shortcut' )
                ->flatMap( fn( $record ) => $this->targets( $record ) )
                ->reject( fn( $uid ) => array_key_exists( $uid, $found ) )
                ->unique()->values()->all();

            if( !$uids ) {
                break;
            }

            $missing = array_values( array_filter( $uids, fn( $uid ) => !array_key_exists( $uid, $this->targetRecords ) ) );
            $fetched = $missing ? $this->targetRecords( $missing ) : Collection::make();
            $level = [];

            foreach( $uids as $uid )
            {
                $level[$uid] = $found[$uid] = array_key_exists( $uid, $this->targetRecords ) ? $this->targetRecords[$uid] : $fetched->get( $uid );
                unset( $this->targetRecords[$uid] );
                $this->targetRecords[$uid] = $level[$uid];
            }

            $this->targetRecords = Database::limit( $this->targetRecords, static::CACHE_SIZE, count( $uids ) );
            $records = Collection::make( $level )->filter()->values();
        }

        return Collection::make( $found )->filter()->values();
    }


    /**
     * Fetches the translations of the shortcut targets in the language at once, so translation() doesn't fetch them one by one.
     *
     * @param Collection<int, mixed> $targets Target records of the shortcuts
     * @param int $langUid TYPO3 language UID
     */
    protected function fetchOverlays( Collection $targets, int $langUid ): void
    {
        $uids = $targets->filter( fn( $record ) => (int) ( $record->sys_language_uid ?? 0 ) === 0 )
            ->map( fn( $record ) => (int) ( $record->uid ?? 0 ) )
            ->reject( fn( $uid ) => array_key_exists( $langUid . ':' . $uid, $this->targetOverlays ) )
            ->unique()->values()->all();

        if( !$uids ) {
            return;
        }

        $overlays = $this->reader->contentTranslations( $uids, $langUid );

        foreach( $uids as $uid ) {
            $this->targetOverlays[$langUid . ':' . $uid] = $overlays->get( $uid );
        }

        $this->targetOverlays = Database::limit( $this->targetOverlays, static::CACHE_SIZE, count( $uids ) );
    }


    /**
     * Returns the content record in default language referenced by a shortcut.
     */
    protected function target( int $uid ): ?object
    {
        if( !array_key_exists( $uid, $this->targetRecords ) ) {
            $this->targetRecords[$uid] = $this->targetRecords( [$uid] )->get( $uid );
            $this->targetRecords = Database::limit( $this->targetRecords, static::CACHE_SIZE );
        }

        return $this->targetRecords[$uid] ?? null;
    }


    /**
     * Fetches the content records referenced by shortcuts which TYPO3 shows to all visitors.
     *
     * Like TYPO3, records on hidden or restricted pages aren't shown by shortcuts, also if the page isn't imported.
     *
     * @param array<int, int> $uids UIDs of the content records
     * @return Collection<int, mixed> Content records keyed by UID
     */
    protected function targetRecords( array $uids ): Collection
    {
        return $this->reader->contentRecords( $uids )->reject( fn( $record ) => $this->hiddenPage( (int) ( $record->pid ?? 0 ) ) );
    }


    /**
     * Tests if the content of the page isn't shown to all visitors, e.g. because it's hidden, restricted to
     * frontend user groups including the restrictions of its parent pages, in a recycler or doesn't exist.
     */
    protected function hiddenPage( int $uid ): bool
    {
        if( !array_key_exists( $uid, $this->hiddenPages ) )
        {
            $page = $this->tree->page( $uid );
            $this->hiddenPages[$uid] = !$page || !empty( $page->hidden ) || (int) ( $page->doktype ?? 1 ) === Tree::RECYCLER
                || $this->tree->pid( $page ) === null || $this->tree->restriction( $page ) !== null;
        }

        return $this->hiddenPages[$uid];
    }


    /**
     * Tests if the TYPO3 page shows the content of another page which isn't shown to all visitors, see hiddenPage().
     *
     * All pages visited to find the page whose content is shown must be visible, see sourceChain().
     */
    protected function hiddenSource( object $t3Page ): bool
    {
        foreach( $this->sourceChain( $t3Page ) as $uid )
        {
            if( $this->hiddenPage( $uid ) ) {
                return true;
            }
        }

        return false;
    }


    /**
     * Returns the translation of the content record shown by a shortcut in the language.
     *
     * Records for all languages are shown in every language. Untranslated records are shown in default
     * language for the "fallback" and "free" modes and skipped for "strict" like TYPO3 does.
     *
     * @param object $record Content record in default language or for all languages
     * @param int|null $langUid TYPO3 language UID or NULL for the default language
     * @return object|null Translated record, the record itself or NULL if it isn't shown
     */
    protected function translation( object $record, ?int $langUid ): ?object
    {
        if( $langUid === null || (int) ( $record->sys_language_uid ?? 0 ) !== 0 ) {
            return $record;
        }

        $uid = (int) ( $record->uid ?? 0 );

        if( !array_key_exists( $key = $langUid . ':' . $uid, $this->targetOverlays ) )
        {
            $this->targetOverlays[$key] = $this->reader->contentTranslations( [$uid], $langUid )->get( $uid );
            $this->targetOverlays = Database::limit( $this->targetOverlays, static::CACHE_SIZE );
        }

        if( $overlay = $this->targetOverlays[$key] ) {
            return $overlay;
        }

        return $this->mode( $langUid ) === 'strict' ? null : $record;
    }


    /**
     * Returns the TYPO3 fallback type of the language in the site of the current page.
     *
     * @return string "strict", "fallback" or "free"
     */
    protected function mode( int $langUid ): string
    {
        return $this->site ? $this->site->fallback( $langUid, $this->current ? $this->site->siteRoot( $this->current ) : null ) : 'strict';
    }


    /**
     * Groups the translated content records by their language UID.
     *
     * @param Collection<int, mixed> $records Translated content records
     * @return Collection<int|string, Collection<int, mixed>> Records grouped by language UID
     */
    protected function group( Collection $records ): Collection
    {
        return $records->groupBy( fn( $record ) => (int) ( $record->sys_language_uid ?? 0 ) );
    }


    /**
     * Returns the UID of the page whose content is shown for the TYPO3 page.
     *
     * Like TYPO3, only the "content_from_pid" of the page itself is used, not the one of the source page,
     * but shortcuts are followed if the source page is a shortcut.
     */
    public function sourcePage( object $t3Page ): int
    {
        $chain = $this->sourceChain( $t3Page );
        return $chain ? (int) end( $chain ) : (int) ( $t3Page->uid ?? 0 );
    }


    /**
     * Returns the UIDs of all pages visited to find the page whose content is shown for the TYPO3 page.
     *
     * The list starts with the "content_from_pid" source page, continues with the shortcut pages followed
     * and ends with the page whose content is shown. It's empty if the content of the page itself is shown.
     * In case of shortcut loops, the last UID is the first page visited twice.
     *
     * @return list<int> Page UIDs in the order they are visited
     */
    public function sourceChain( object $t3Page ): array
    {
        $uid = (int) ( $t3Page->uid ?? 0 );

        if( ( $sourceUid = (int) ( $t3Page->content_from_pid ?? 0 ) ) <= 0 || $sourceUid === $uid ) {
            return [];
        }

        // the shortcuts of the source page are only followed once because the page is used several times while importing
        if( isset( $this->sourceUids[$sourceUid] ) ) {
            return $this->sourceUids[$sourceUid];
        }

        $start = $sourceUid;
        $chain = [$sourceUid];
        $seen = [];

        while( ( $source = $this->tree->page( $sourceUid ) ) && (int) ( $source->doktype ?? 1 ) === Tree::SHORTCUT && !isset( $seen[$sourceUid] ) )
        {
            $seen[$sourceUid] = true;
            $target = $this->tree->shortcut( $source );

            if( $target <= 0 ) {
                break;
            }

            $chain[] = $sourceUid = $target;
        }

        return $this->sourceUids[$start] = $chain;
    }


    /**
     * Returns canonical tt_content UIDs referenced by a TYPO3 shortcut.
     *
     * @return list<int>
     */
    protected function targets( object $record ): array
    {
        $uids = [];

        foreach( preg_split( '/\s*,\s*/', trim( (string) ( $record->records ?? '' ) ) ) ?: [] as $value )
        {
            if( preg_match( '/^(?:tt_content[_:]?)?(\d+)$/', $value, $match ) ) {
                $uids[] = (int) $match[1];
            }
        }

        return array_values( array_unique( $uids ) );
    }
}
