<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests\Typo3;

use Aimeos\Cms\Import\Typo3;
use Illuminate\Support\Collection;


/**
 * Tests the selection of the TYPO3 content records and the backend layouts.
 */
class RecordsTest extends TestAbstract
{
    public function testLayoutsKeepBracesWithinValues(): void
    {
        $layouts = new class( Collection::make(), Collection::make() ) extends Typo3\Layouts {
            public function parse( string $config ): array
            {
                return $this->tree( $config );
            }
        };

        // only braces followed by whitespace, other braces or the line end close the blocks
        $this->assertSame( ['a.' => ['name' => 'a}b', 'colPos' => '1'], 'b.' => ['colPos' => '2'], 'c.' => ['d.' => ['colPos' => '3']]],
            $layouts->parse( "a {\n name = a}b\n colPos = 1}\nb { colPos = 2 } c { d { colPos = 3}}" ) );

        // closing braces balanced by opening braces in the value are part of it and don't close the block
        $this->assertSame( ['a.' => ['name' => 'Main {wide}', 'colPos' => '1', 'b.' => ['name' => 'x {y}', 'colPos' => '2']]],
            $layouts->parse( "a {\n name = Main {wide}\n colPos = 1\n b { name = x {y} }\n b.colPos = 2\n}" ) );
    }


    public function testLayoutsSortByBackendLayoutColumns(): void
    {
        $child = (object) ['uid' => 2, 'pid' => 1];
        $plain = (object) ['uid' => 5, 'pid' => 0];
        $pages = Collection::make( [1 => (object) ['uid' => 1, 'pid' => 0, 'backend_layout_next_level' => 'db__3'], 2 => $child, 5 => $plain] );
        $records = Collection::make( [
            (object) ['uid' => 10, 'colPos' => 0, 'sorting' => 1],
            (object) ['uid' => 11, 'colPos' => 2, 'sorting' => 5],
            (object) ['uid' => 9, 'colPos' => 2, 'sorting' => 5],
            (object) ['uid' => 12, 'colPos' => 7, 'sorting' => 0],
        ] );
        $layout = new Typo3\Layouts( $pages, $this->rows( [3 => (object) ['config' => "rows { 1 { columns { 1 { colPos = 2 } 2 { colPos = 0 }\n# colPos = 7\n  // colPos = 7\n/* 3 {\n colPos = 7 } */\n } } }"]] ) );

        // content in columns which aren't part of the backend layout isn't shown by TYPO3
        $this->assertSame( [9, 11, 10], $layout->sort( $records, $child )->pluck( 'uid' )->all() );
        // without backend layout, the main column comes first
        $this->assertSame( [10, 9, 11, 12], $layout->sort( $records, $plain )->pluck( 'uid' )->all() );
    }


    public function testLayoutsSortPageTsconfigLayoutsLikeUnknownOnes(): void
    {
        $pages = Collection::make( [
            1 => (object) ['uid' => 1, 'pid' => 0, 'backend_layout' => 'pagets__x', 'backend_layout_next_level' => 'pagets__y'],
            2 => (object) ['uid' => 2, 'pid' => 1],
        ] );
        $records = Collection::make( [
            (object) ['uid' => 10, 'colPos' => 0, 'sorting' => 1],
            (object) ['uid' => 11, 'colPos' => 2, 'sorting' => 5],
            (object) ['uid' => 9, 'colPos' => 2, 'sorting' => 5],
            (object) ['uid' => 12, 'colPos' => 7, 'sorting' => 0],
        ] );
        $unused = [];
        $layout = new Typo3\Layouts( $pages, $this->rows( [] ), function( object $record, int $colPos ) use ( &$unused ) { $unused[] = $record->uid; } );

        // backend layouts of the PageTSconfig aren't read, so the main column comes first and no content is skipped
        $this->assertSame( [10, 9, 11, 12], $layout->sort( $records, $pages[1] )->pluck( 'uid' )->all() );
        $this->assertSame( [10, 9, 11, 12], $layout->sort( $records, $pages[2] )->pluck( 'uid' )->all() );
        $this->assertSame( [], $unused );
    }


    public function testLayoutsMergeBlocksAndAssignments(): void
    {
        $config = "backend_layout {\n rows {\n  1 {\n   columns {\n    1 {\n     colPos = 3\n"
            . "    }\n   }\n  }\n }\n}\nbackend_layout.rows.2.columns.1.colPos = 5\n"
            . "backend_layout {\n rows.1.columns.2.colPos = 7\n}\n"
            . "backend_layout.rows.1.columns.1.colPos = 4\n"
            . "note (\n colPos = 9\n)\n";
        $pages = Collection::make( [
            2 => (object) ['uid' => 2, 'pid' => 0, 'backend_layout' => '6'],
            3 => (object) ['uid' => 3, 'pid' => 0, 'backend_layout' => '7'],
            4 => (object) ['uid' => 4, 'pid' => 0, 'backend_layout' => '5'],
        ] );
        $records = Collection::make( array_map( fn( $colPos ) => (object) ['uid' => 10 + $colPos, 'colPos' => $colPos], [2, 3, 4, 5, 7, 9] ) );
        $layout = new Typo3\Layouts( $pages, $this->rows( [
            // comment lines containing "/*" don't start multi-line comments
            5 => (object) ['config' => "// rows /*\nrows.1.columns.1.colPos = 2\n# */"],
            6 => (object) ['config' => $config],
            7 => (object) ['config' => $config . "backend_layout.rows.2 >\n"],
        ] ) );

        // later blocks and assignments are merged and override the earlier values at their position, multi-line values are skipped
        $this->assertSame( [14, 17, 15], $layout->sort( $records, $pages[2] )->pluck( 'uid' )->all() );
        // removals of sub-paths are applied
        $this->assertSame( [14, 17], $layout->sort( $records, $pages[3] )->pluck( 'uid' )->all() );
        $this->assertSame( [12], $layout->sort( $records, $pages[4] )->pluck( 'uid' )->all() );
    }


    public function testLayoutsAcceptColPosWithBracesAndComments(): void
    {
        $pages = Collection::make( [1 => (object) ['uid' => 1, 'pid' => 0, 'backend_layout' => '6']] );
        $records = Collection::make( array_map( fn( $colPos ) => (object) ['uid' => 10 + $colPos, 'colPos' => $colPos], [0, 2, 3, 4] ) );
        $config = "rows {\n 1 {\n  columns {\n   1 { colPos = 4}\n   2 {\n    colPos = 2 # right column\n   }\n  }\n }\n}\nrows.1.columns.3.colPos = 3";
        $layout = new Typo3\Layouts( $pages, $this->rows( [6 => (object) ['config' => $config]] ) );

        // closing braces without whitespace end the values and the leading integers are used
        $this->assertSame( [14, 12, 13], $layout->sort( $records, $pages[1] )->pluck( 'uid' )->all() );
    }


    public function testLayoutsCloseOpenBlocksAtConditions(): void
    {
        $pages = Collection::make( [1 => (object) ['uid' => 1, 'pid' => 0, 'backend_layout' => '6']] );
        $records = Collection::make( [(object) ['uid' => 10, 'colPos' => 0], (object) ['uid' => 11, 'colPos' => 3], (object) ['uid' => 12, 'colPos' => 4]] );
        $config = "open {\n config { colPos = 3 }\n[GLOBAL]\nopen >\nnext {\n config { colPos = 4 }\n}\n";
        $layout = new Typo3\Layouts( $pages, $this->rows( [6 => (object) ['config' => $config]] ) );

        // the block left open ends at the condition and the following lines are applied at the top level
        $this->assertSame( [12], $layout->sort( $records, $pages[1] )->pluck( 'uid' )->all() );
    }


    public function testLayoutsResolveColumnsOncePerLayout(): void
    {
        $page = (object) ['uid' => 1, 'pid' => 0, 'backend_layout' => 'db__3'];
        $other = (object) ['uid' => 2, 'pid' => 0, 'backend_layout' => 'db__3'];
        $layout = new class( Collection::make( [1 => $page, 2 => $other] ), $this->rows( [3 => (object) ['config' => 'colPos = 1']] ) ) extends Typo3\Layouts {
            /** @var list<string> */
            public array $resolved = [];

            protected function resolve( string $layout ): array
            {
                $this->resolved[] = $layout;
                return parent::resolve( $layout );
            }
        };
        $records = Collection::make( [(object) ['uid' => 10, 'colPos' => 0], (object) ['uid' => 11, 'colPos' => 1]] );

        foreach( [$page, $page, $other, $page] as $t3Page ) {
            $this->assertSame( [11], $layout->sort( $records, $t3Page )->pluck( 'uid' )->all() );
        }

        // pages using the same database layout share its columns
        $this->assertSame( ['db__3'], $layout->resolved );
    }


    public function testRecordsSelectsAndExpandsPageContent(): void
    {
        $root = (object) ['uid' => 1, 'pid' => 0];
        $clone = (object) ['uid' => 2, 'pid' => 1, 'content_from_pid' => 3];
        $source = (object) ['uid' => 3, 'pid' => 1];
        $pages = $this->rows( [1 => $root, 2 => $clone, 3 => $source] );
        $content = $this->rows( [
            10 => (object) ['uid' => 10, 'pid' => 1, 'CType' => 'text', 'colPos' => 0, 'sorting' => 1, 'sys_language_uid' => 0],
            11 => (object) ['uid' => 11, 'pid' => 1, 'CType' => 'shortcut', 'records' => 'tt_content_30', 'colPos' => 2, 'sorting' => 2, 'sys_language_uid' => 0],
            12 => (object) ['uid' => 12, 'pid' => 1, 'CType' => 'text', 'colPos' => 0, 'sorting' => 4, 'sys_language_uid' => -1],
            30 => (object) ['uid' => 30, 'pid' => 3, 'CType' => 'text', 'colPos' => 0, 'sorting' => 5, 'sys_language_uid' => 0],
            31 => (object) ['uid' => 31, 'pid' => 3, 'CType' => 'text', 'colPos' => 0, 'sorting' => 6, 'sys_language_uid' => 0],
        ] );
        $translated = $this->rows( [1 => Collection::make( [
            (object) ['uid' => 20, 'pid' => 1, 'CType' => 'text', 'colPos' => 0, 'sorting' => 3, 'sys_language_uid' => 1],
            (object) ['uid' => 21, 'pid' => 1, 'CType' => 'text', 'colPos' => 0, 'sorting' => 5, 'sys_language_uid' => 3],
        ] )] );
        $fetched = $translations = [];
        $records = new Typo3\Records( new Typo3\Tree( $pages ), $this->reader( [
            'content' => fn( array $pids ) => $content->whereIn( 'pid', $pids )->values(),
            'translatedContent' => function( array $pids ) use ( $translated, &$translations ) {
                $translations[] = $pids[0];
                return $translated->get( $pids[0] ) ?? Collection::make();
            },
            'contentRecords' => function( array $uids ) use ( $content, &$fetched ) {
                $fetched[] = $uids;
                return Collection::make( $uids )->mapWithKeys( fn( int $uid ) => [$uid => $content->get( $uid )] )->filter();
            },
            'shortcuts' => fn() => $content->where( 'CType', 'shortcut' )->values(),
        ] ), new Typo3\Layouts( $pages, $this->rows( [] ) ) );

        // the targets of the shortcuts are fetched once for all records of the page
        $page = $records->page( $root );
        $this->assertSame( [[30]], $fetched );
        // without backend layout, the main column comes first
        $this->assertSame( [10, 12, 30], $page->pluck( 'uid' )->all() );
        $this->assertSame( [null, null, 'reference'], $page->pluck( '_pagible_shared' )->all() );
        $this->assertSame( [null, null, 3], $page->pluck( '_pagible_shared_page' )->all() );
        $this->assertSame( [null, null, 30], $page->pluck( '_pagible_shared_uid' )->all() );
        $this->assertSame( [0, 0, 2], $page->pluck( 'colPos' )->all() );
        $this->assertSame( [1, 4, 2], $page->pluck( 'sorting' )->all() );

        $this->assertSame( [20, 12], $records->page( $root, 1 )->pluck( 'uid' )->all() );
        $this->assertSame( [12], $records->page( $root, 2 )->pluck( 'uid' )->all() );
        $this->assertSame( [12, 21], $records->page( $root, 3 )->pluck( 'uid' )->all() );

        // the translated records of all languages are fetched once per page
        $this->assertSame( [1], $translations );

        foreach( [$records->page( $clone ), $records->page( $source )] as $shared )
        {
            $this->assertSame( [30, 31], $shared->pluck( 'uid' )->all() );
            $this->assertSame( ['reference', 'reference'], $shared->pluck( '_pagible_shared' )->all() );
            $this->assertSame( [3, 3], $shared->pluck( '_pagible_shared_page' )->all() );
        }
    }


    public function testRecordsUseOneLevelOfContentFromPid(): void
    {
        $pages = $this->rows( [
            1 => (object) ['uid' => 1, 'pid' => 0, 'content_from_pid' => 2],
            2 => (object) ['uid' => 2, 'pid' => 0, 'content_from_pid' => 3],
            3 => (object) ['uid' => 3, 'pid' => 0],
            4 => (object) ['uid' => 4, 'pid' => 0, 'content_from_pid' => 5],
            5 => (object) ['uid' => 5, 'pid' => 0, 'doktype' => 4, 'shortcut' => 3, 'shortcut_mode' => 0],
            6 => (object) ['uid' => 6, 'pid' => 0, 'content_from_pid' => 6],
            7 => (object) ['uid' => 7, 'pid' => 0, 'content_from_pid' => 8],
            8 => (object) ['uid' => 8, 'pid' => 0, 'doktype' => 4, 'shortcut' => 0, 'shortcut_mode' => 1],
            9 => (object) ['uid' => 9, 'pid' => 8, 'hidden' => 1],
            10 => (object) ['uid' => 10, 'pid' => 8],
            11 => (object) ['uid' => 11, 'pid' => 8],
        ] );
        $content = $this->rows( [
            20 => (object) ['uid' => 20, 'pid' => 2, 'CType' => 'text', 'colPos' => 0, 'sorting' => 1, 'sys_language_uid' => 0],
            30 => (object) ['uid' => 30, 'pid' => 3, 'CType' => 'text', 'colPos' => 0, 'sorting' => 1, 'sys_language_uid' => 0],
            60 => (object) ['uid' => 60, 'pid' => 6, 'CType' => 'text', 'colPos' => 0, 'sorting' => 1, 'sys_language_uid' => 0],
            100 => (object) ['uid' => 100, 'pid' => 10, 'CType' => 'text', 'colPos' => 0, 'sorting' => 1, 'sys_language_uid' => 0],
        ] );
        $records = new Typo3\Records( new Typo3\Tree( $pages ), $this->reader( [
            'content' => fn( array $pids ) => $content->whereIn( 'pid', $pids )->values(),
        ] ), new Typo3\Layouts( $pages, $this->rows( [] ) ) );

        // TYPO3 doesn't follow the content_from_pid of the source page
        $this->assertSame( [20], $records->page( $pages[1] )->pluck( 'uid' )->all() );
        // but it uses the target of a shortcut source page
        $this->assertSame( [30], $records->page( $pages[4] )->pluck( 'uid' )->all() );
        $this->assertSame( [60], $records->page( $pages[6] )->pluck( 'uid' )->all() );
        // shortcuts to the first subpage use the first listed one
        $this->assertSame( [100], $records->page( $pages[7] )->pluck( 'uid' )->all() );
    }


    public function testRecordsShowShortcutTargetsInTheContainerOfTheShortcut(): void
    {
        $pages = $this->rows( [1 => (object) ['uid' => 1, 'pid' => 0], 3 => (object) ['uid' => 3, 'pid' => 0]] );
        $content = $this->rows( [
            1 => (object) ['uid' => 1, 'pid' => 1, 'CType' => 'text', 'colPos' => 0, 'sorting' => 1],
            2 => (object) ['uid' => 2, 'pid' => 1, 'CType' => 'shortcut', 'records' => 'tt_content_40', 'colPos' => 0, 'sorting' => 2],
            5 => (object) ['uid' => 5, 'pid' => 1, 'CType' => 'container', 'colPos' => 0, 'sorting' => 3],
            6 => (object) ['uid' => 6, 'pid' => 1, 'CType' => 'shortcut', 'records' => 'tt_content_41', 'colPos' => 201, 'sorting' => 1, 'tx_container_parent' => 5],
            40 => (object) ['uid' => 40, 'pid' => 3, 'CType' => 'text', 'colPos' => 202, 'sorting' => 1, 'tx_container_parent' => 99],
            41 => (object) ['uid' => 41, 'pid' => 3, 'CType' => 'text', 'colPos' => 0, 'sorting' => 1],
            99 => (object) ['uid' => 99, 'pid' => 3, 'CType' => 'container', 'colPos' => 0, 'sorting' => 2],
        ] );
        $records = new Typo3\Records( new Typo3\Tree( $pages ), $this->reader( [
            'content' => fn( array $pids ) => $content->whereIn( 'pid', $pids )->values(),
            'contentRecords' => fn( array $uids ) => Collection::make( $uids )->mapWithKeys( fn( int $uid ) => [$uid => $content->get( $uid )] )->filter(),
            'shortcuts' => fn() => $content->where( 'CType', 'shortcut' )->values(),
        ] ), new Typo3\Layouts( $pages, $this->rows( [] ) ) );

        // the container of the target on its own page isn't shown on the page of the shortcut
        $page = $records->page( $pages[1] );
        $this->assertSame( [1, 40, 5, 41], $page->pluck( 'uid' )->all() );
        $this->assertSame( [0, 0, 0, 201], $page->pluck( 'colPos' )->all() );
    }


    public function testNestKeepsRecordsShownSeveralTimes(): void
    {
        $pages = $this->rows( [1 => (object) ['uid' => 1, 'pid' => 0]] );
        $records = new class( new Typo3\Tree( $pages ), $this->reader( ['shortcuts' => fn() => Collection::make()] ), new Typo3\Layouts( $pages, $this->rows( [] ) ) ) extends Typo3\Records {
            /**
             * @param Collection<int, mixed> $records
             * @return Collection<int, mixed>
             */
            public function nested( Collection $records ): Collection
            {
                return $this->nest( $records );
            }
        };

        // TYPO3 shows a record referenced by two shortcuts twice
        $nested = $records->nested( Collection::make( [
            (object) ['uid' => 5, 'colPos' => 0, 'sorting' => 1],
            (object) ['uid' => 1, 'colPos' => 0, 'sorting' => 2],
            (object) ['uid' => 5, 'colPos' => 0, 'sorting' => 3],
            (object) ['uid' => 7, 'colPos' => 201, 'sorting' => 1, 'tx_container_parent' => 5],
        ] ) );

        $this->assertSame( [5, 7, 1, 5, 7], $nested->pluck( 'uid' )->all() );

        // containers inside each other only show their records once
        $nested = $records->nested( Collection::make( [
            (object) ['uid' => 5, 'colPos' => 0, 'sorting' => 1],
            (object) ['uid' => 7, 'colPos' => 201, 'sorting' => 1, 'tx_container_parent' => 5],
            (object) ['uid' => 5, 'colPos' => 201, 'sorting' => 2, 'tx_container_parent' => 7],
        ] ) );

        $this->assertSame( [5, 7], $nested->pluck( 'uid' )->all() );
    }


    public function testNestUsesColumnOfTranslatedContainer(): void
    {
        $pages = $this->rows( [1 => (object) ['uid' => 1, 'pid' => 0]] );
        $records = new class( new Typo3\Tree( $pages ), $this->reader( ['shortcuts' => fn() => Collection::make()] ), new Typo3\Layouts( $pages, $this->rows( [] ) ) ) extends Typo3\Records {
            /**
             * @param Collection<int, mixed> $records
             * @return Collection<int, mixed>
             */
            public function nested( Collection $records ): Collection
            {
                return $this->nest( $records );
            }
        };

        // translated children reference the container in default language
        $nested = $records->nested( Collection::make( [
            (object) ['uid' => 60, 'l18n_parent' => 50, 'colPos' => 1, 'sorting' => 1],
            (object) ['uid' => 62, 'l18n_parent' => 52, 'colPos' => 201, 'tx_container_parent' => 50, 'sorting' => 2],
        ] ) );

        $this->assertSame( [60 => 1, 62 => 1], $nested->pluck( '_pagible_column', 'uid' )->all() );
    }


    public function testRecordsCachesContentAndTargets(): void
    {
        $root = (object) ['uid' => 1, 'pid' => 0];
        $other = (object) ['uid' => 4, 'pid' => 1];
        $nested = (object) ['uid' => 5, 'pid' => 1];
        $folder = (object) ['uid' => 9, 'pid' => 0, 'doktype' => 254];
        $pages = $this->rows( [1 => $root, 4 => $other, 5 => $nested, 9 => $folder] );
        $content = $this->rows( [
            10 => (object) ['uid' => 10, 'pid' => 1, 'CType' => 'shortcut', 'records' => '30,31', 'sorting' => 1, 'sys_language_uid' => 0],
            11 => (object) ['uid' => 11, 'pid' => 1, 'CType' => 'shortcut', 'records' => '32', 'sorting' => 2, 'sys_language_uid' => 0],
            12 => (object) ['uid' => 12, 'pid' => 4, 'CType' => 'shortcut', 'records' => '33', 'sorting' => 1, 'sys_language_uid' => 0],
            30 => (object) ['uid' => 30, 'pid' => 9, 'CType' => 'text', 'sorting' => 1, 'sys_language_uid' => 0],
            31 => (object) ['uid' => 31, 'pid' => 9, 'CType' => 'text', 'sorting' => 2, 'sys_language_uid' => 0],
            32 => (object) ['uid' => 32, 'pid' => 9, 'CType' => 'text', 'sorting' => 3, 'sys_language_uid' => 0],
            33 => (object) ['uid' => 33, 'pid' => 9, 'CType' => 'text', 'sorting' => 4, 'sys_language_uid' => 0],
            13 => (object) ['uid' => 13, 'pid' => 5, 'CType' => 'shortcut', 'records' => '34', 'sorting' => 1, 'sys_language_uid' => 0],
            34 => (object) ['uid' => 34, 'pid' => 9, 'CType' => 'shortcut', 'records' => '35,36', 'sorting' => 5, 'sys_language_uid' => 0],
            35 => (object) ['uid' => 35, 'pid' => 9, 'CType' => 'text', 'sorting' => 6, 'sys_language_uid' => 0],
            36 => (object) ['uid' => 36, 'pid' => 9, 'CType' => 'text', 'sorting' => 7, 'sys_language_uid' => 0],
        ] );
        $fetchedPids = $fetched = $translations = [];
        $records = new class( new Typo3\Tree( $pages ), $this->reader( [
            'content' => function( array $pids ) use ( $content, &$fetchedPids ) {
                array_push( $fetchedPids, ...$pids );
                return $content->whereIn( 'pid', $pids )->values();
            },
            'translatedContent' => function( array $pids ) use ( &$translations ) {
                array_push( $translations, ...$pids );
                return Collection::make();
            },
            'contentRecords' => function( array $uids ) use ( $content, &$fetched ) {
                $fetched[] = $uids;
                return Collection::make( $uids )->mapWithKeys( fn( int $uid ) => [$uid => $content->get( $uid )] )->filter();
            },
            'shortcuts' => fn() => $content->where( 'CType', 'shortcut' )->values(),
        ] ), new Typo3\Layouts( $pages, $this->rows( [] ) ) ) extends Typo3\Records {
            protected const CACHE_SIZE = 2;
        };

        // the content of a page is fetched once for the page and its translations
        $this->assertSame( [30, 31, 32], $records->page( $root )->pluck( 'uid' )->all() );
        $this->assertSame( [], $records->page( $root, 1 )->pluck( 'uid' )->all() );
        $this->assertSame( [33], $records->page( $other )->pluck( 'uid' )->all() );
        $this->assertSame( [30, 31, 32], $records->page( $root )->pluck( 'uid' )->all() );
        $this->assertSame( [1, 4, 1], $fetchedPids );

        // the translated records are fetched again after the page changed
        $this->assertSame( [], $records->page( $root, 1 )->pluck( 'uid' )->all() );
        $this->assertSame( [1, 1], $translations );

        // targets removed from the cache are fetched again
        $this->assertSame( [[30, 31, 32], [33], [30, 31, 32]], $fetched );

        // nested targets evict the shortcuts referencing them which are fetched again one by one within the cache size
        $fetched = [];
        $this->assertSame( [35, 36], $records->page( $nested )->pluck( 'uid' )->all() );
        $this->assertSame( [[34], [35, 36], [34], [35], [36]], $fetched );
    }


    public function testRecordsSkipRestrictedSubpagesOfShortcutSources(): void
    {
        $pages = $this->rows( [
            1 => (object) ['uid' => 1, 'pid' => 0, 'content_from_pid' => 2],
            2 => (object) ['uid' => 2, 'pid' => 0, 'doktype' => 4, 'shortcut_mode' => 1],
            3 => (object) ['uid' => 3, 'pid' => 2, 'fe_group' => '5'],
            4 => (object) ['uid' => 4, 'pid' => 2],
        ] );
        $records = new Typo3\Records( new Typo3\Tree( $pages ), $this->reader(), new Typo3\Layouts( $pages, $this->rows( [] ) ) );

        // the first subpage is only visible for frontend users
        $this->assertSame( 4, $records->sourcePage( $pages[1] ) );
        $this->assertSame( 4, $records->sourcePage( $pages[4] ) );
        // all pages visited are returned to detect changes of the shortcuts
        $this->assertSame( [2, 4], $records->sourceChain( $pages[1] ) );
        $this->assertSame( [], $records->sourceChain( $pages[4] ) );
    }


    public function testRecordsLimitNestedShortcuts(): void
    {
        $root = (object) ['uid' => 1, 'pid' => 0];
        $pages = $this->rows( [1 => $root] );
        $rows = [99 => (object) ['uid' => 99, 'pid' => 1, 'CType' => 'text', 'colPos' => 9, 'sorting' => 1, 'sys_language_uid' => 0]];
        $levels = [];
        $uid = 100;

        // two shortcuts per level both referencing the two shortcuts of the next level double the records per level
        for( $level = 0; $level < 20; $level++ ) {
            $levels[$level] = [$uid++, $uid++];
        }

        foreach( $levels as $level => $pair )
        {
            foreach( $pair as $shortcut ) {
                $rows[$shortcut] = (object) ['uid' => $shortcut, 'pid' => 1, 'CType' => 'shortcut', 'records' => implode( ',', $levels[$level + 1] ?? [99] ), 'colPos' => 9, 'sorting' => 1, 'sys_language_uid' => 0];
            }
        }

        // a chain of shortcuts nested deeper than TYPO3 renders them
        for( $shortcut = 1000; $shortcut < 1100; $shortcut++ ) {
            $rows[$shortcut] = (object) ['uid' => $shortcut, 'pid' => 1, 'CType' => 'shortcut', 'records' => $shortcut < 1099 ? (string) ( $shortcut + 1 ) : '99', 'colPos' => 9, 'sorting' => 1, 'sys_language_uid' => 0];
        }

        $rows[10] = (object) ['uid' => 10, 'pid' => 1, 'CType' => 'shortcut', 'records' => implode( ',', $levels[0] ), 'colPos' => 0, 'sorting' => 1, 'sys_language_uid' => 0];
        $rows[11] = (object) ['uid' => 11, 'pid' => 1, 'CType' => 'shortcut', 'records' => '1000', 'colPos' => 0, 'sorting' => 2, 'sys_language_uid' => 0];
        $rows[12] = (object) ['uid' => 12, 'pid' => 1, 'CType' => 'shortcut', 'records' => '99', 'colPos' => 0, 'sorting' => 3, 'sys_language_uid' => 0];
        $rows[13] = (object) ['uid' => 13, 'pid' => 1, 'CType' => 'shortcut', 'records' => '99', 'colPos' => 0, 'sorting' => 4, 'sys_language_uid' => 0];
        $content = $this->rows( $rows );
        $top = [10];
        $warnings = [];

        $records = new Typo3\Records( new Typo3\Tree( $pages ), $this->reader( [
            'content' => function( array $pids ) use ( $content, &$top ) {
                return $content->whereIn( 'uid', $top )->values();
            },
            'translatedContent' => fn() => Collection::make(),
            'contentRecords' => fn( array $uids ) => Collection::make( $uids )->mapWithKeys( fn( int $uid ) => [$uid => $content->get( $uid )] )->filter(),
            'shortcuts' => fn() => $content->where( 'CType', 'shortcut' )->values(),
        ] ), new Typo3\Layouts( $pages, $this->rows( [] ) ), warn: function( string $message ) use ( &$warnings ) {
            $warnings[] = $message;
        } );

        // the records shown by the shortcuts of a page are limited instead of 2^20 copies
        $this->assertCount( 1663, $records->page( $root ) );
        $this->assertSame( ['Stopped expanding content shortcut [139] of page [1] because they show more than 5000 records'], $warnings );

        // shortcuts nested too deeply aren't expanded
        $top = [11];
        $warnings = [];
        $this->assertCount( 0, $records->page( (object) ['uid' => 2, 'pid' => 0, 'content_from_pid' => 0] ) );
        $this->assertSame( ['Stopped expanding content shortcut [1049] of page [2] because they are nested more than 50 levels'], $warnings );

        // records referenced several times are still shown several times like in TYPO3
        $top = [12, 13];
        $warnings = [];
        $this->assertSame( [99, 99], $records->page( (object) ['uid' => 3, 'pid' => 0, 'content_from_pid' => 0] )->pluck( 'uid' )->all() );
        $this->assertSame( [], $warnings );
    }
}
