<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Access;
use Aimeos\Cms\Concerns\PendingVersions;
use Aimeos\Cms\Import\Files;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Status;
use Aimeos\Cms\Import\Variants;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Commands;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\Version as PageVersion;
use Illuminate\Console\OutputStyle;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;


/**
 * Tests for the shared importer command and the batch commits.
 */
class CommandsTest extends ImportTestAbstract
{
    public function testTransactionForgetsFilesOfFailedImports(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            /** @return array{0: mixed, 1: string} */
            public function check(): array
            {
                $this->editor = 'importer';
                $this->createdFiles = Collection::make();
                $failed = $this->transaction( 'failed', function() {
                    $this->createFile( 'image/png', 'Image', 'https://old.example/image.png' );
                    throw new \RuntimeException( 'failed' );
                } );

                return [$failed, $this->createFile( 'image/png', 'Image', 'https://old.example/image.png' )];
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), $output = new BufferedOutput() ) );

        [$failed, $id] = $command->check();

        $this->assertNull( $failed );
        $this->assertNotNull( File::find( $id ) );
        $this->assertStringContainsString( 'Failed to import failed: failed', $output->fetch() );
    }



    public function testListOptionsKeepZero(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import {--list=}';

            /** @return array<int, string> */
            public function list(): array
            {
                return $this->listOption( 'list' );
            }
        };
        $command->setInput( new ArrayInput( ['--list' => ' 0, a,,b , '], $command->getDefinition() ) );

        // values like "0" are values too, only empty values are skipped
        $this->assertSame( ['0', 'a', 'b'], $command->list() );
    }


    public function testTransactionKeepsEntriesOfEarlierImports(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            /** @return array{0: array<string, string>, 1: array<string, bool>} */
            public function check(): array
            {
                $this->createdFiles = Collection::make( ['a.png' => '1'] );
                $this->usedPages = ['p1' => true];

                $this->transaction( 'failed', function() {
                    $this->createdFiles->put( 'b.png', '2' );
                    $this->usedPages['p1'] = true;
                    $this->usedPages['p2'] = true;
                    throw new \RuntimeException( 'failed' );
                } );

                $this->transaction( 'ok', function() {
                    $this->createdFiles->put( 'c.png', '3' );
                    $this->usedPages['p3'] = true;
                } );

                return [$this->createdFiles->all(), $this->usedPages];
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );

        [$files, $used] = $command->check();

        $this->assertSame( ['a.png' => '1', 'c.png' => '3'], $files );
        $this->assertSame( ['p1' => true, 'p3' => true], $used );
    }



    public function testTransactionForgetsPagesDatesAndCountsOfFailedImports(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            /** @return array{0: array<int|string, string>, 1: array<string, array<string, string>>, 2: string} */
            public function check(): array
            {
                $this->createdFiles = Collection::make();
                $this->createdPages = Collection::make( [1 => 'a'] );
                $this->dates = ['v1' => ['created_at' => '2020-01-01 00:00:00']];

                $this->transaction( 'failed', function() {
                    $this->createdPages->put( 2, 'b' );
                    $this->dates['v1'] = ['updated_at' => '2021-01-01 00:00:00'];
                    $this->dates['v2'] = ['created_at' => '2021-01-01 00:00:00'];
                    $this->tally->add( Status::Imported );
                    throw new \RuntimeException( 'failed' );
                } );

                $this->transaction( 'ok', function() {
                    $this->createdPages->put( 3, 'c' );
                    $this->tally->add( Status::Updated );
                } );

                return [$this->createdPages->all(), $this->dates, $this->tally->summary( 'records' )];
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );

        [$pages, $dates, $summary] = $command->check();

        $this->assertSame( [1 => 'a', 3 => 'c'], $pages );
        $this->assertSame( ['v1' => ['created_at' => '2020-01-01 00:00:00']], $dates );
        $this->assertSame( '0 imported, 1 updated, 0 unchanged (1/1 records processed).', $summary );
    }



    public function testTransactionRestoresAccessValuesOfFailedImports(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            /** @return array<string, array<int, string>>|null */
            public function check(): ?array
            {
                $this->createdFiles = Collection::make();
                $this->createdPages = Collection::make();
                $this->accessValues = ['p1' => ['a']];

                // like changeAccess(), whose changes in the database are rolled back
                $this->transaction( 'failed', function() {
                    unset( $this->accessValues['p1'] );
                    $this->accessValues['p2'] = ['b'];
                    throw new \RuntimeException( 'failed' );
                } );

                $this->transaction( 'ok', function() {
                    $this->accessValues['p3'] = ['c'];
                } );

                return $this->accessValues;
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );

        // the access values changed by the rolled back record are the ones stored in the database again
        $this->assertSame( ['p1' => ['a'], 'p3' => ['c']], $command->check() );
    }


    public function testChangeAccessLoadsAccessValuesOfOtherPages(): void
    {
        $data = ['name' => 'Page', 'title' => 'Page', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $about = Pages::create( ['path' => 'about'] + $data, [] );
        $team = Pages::create( ['path' => 'team'] + $data, [] );

        $this->beforeApplicationDestroyed( fn() => Access::using( null ) );
        Access::using( fn() => ['admins', 'members'] );
        Permission::system( fn() => PageAccess::set( [(string) $team->id], ['members'] ) );

        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            /** @return array<int, string>|null */
            public function check( string $changed, string $other ): ?array
            {
                $this->changeAccess( $changed, ['admins'] );
                return $this->pageAccess( $other );
            }
        };

        // the access values of the other pages must be loaded although the changed page has some now
        $this->assertSame( ['members'], $command->check( (string) $about->id, (string) $team->id ) );
    }


    public function testRemovedPendingVersionsResetLatestVersion(): void
    {
        $data = ['name' => 'Page', 'title' => 'Page', 'path' => 'page', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $page = Pages::create( $data, [] );
        PageVersion::whereKey( $page->latest_id )->toBase()->update( ['published' => false] );
        $draft = Pages::version( $page, ['name' => 'Draft'] + $data, ['content' => []], [], [], 'en', 'importer' );
        $page = PageView::findOrFail( $page->id );

        $command = new class extends Commands {
            use PendingVersions;

            protected $signature = 'test:base-import';

            public function check( PageView $page ): void
            {
                $this->editor = 'importer';
                $this->saveVersions( $page, [] );
            }
        };

        $this->assertSame( $draft->id, $page->latest_id );
        $command->check( $page );

        // the latest version mustn't point to the removed drafts if the page has no published version
        $this->assertNull( $page->latest_id );
        $this->assertNull( PageVariant::findOrFail( $page->variant_id )->latest_id );
    }


    public function testPendingVersionsKeepNewerDraftsOfOtherEditors(): void
    {
        $data = ['name' => 'Page', 'title' => 'Page', 'path' => 'page', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $page = Pages::create( $data, [] );
        Pages::publish( $page, $data, ['content' => []], [], [], 'en', 'importer' );
        $at = strtotime( '2030-01-01 00:00:00' );
        Pages::version( $page, $data, Pages::aux( [] ), [], [], 'en', 'importer', date( 'Y-m-d H:i:s', $at ) );
        $draft = Pages::version( $page, ['name' => 'Draft'] + $data, ['content' => []], [], [], 'en', 'editor' );

        $command = new class extends Commands {
            use PendingVersions;

            protected $signature = 'test:base-import';

            /** @param array<int, array{0: array<string, mixed>, 1: array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}, 2: int|null}> $versions */
            public function check( PageView $page, array $versions ): void
            {
                $this->editor = 'importer';
                $this->saveVersions( $page, $versions );
            }
        };

        // the draft saved in Pagible after the import stays the latest version if the pending versions are the same
        $command->check( PageView::findOrFail( $page->id ), [[$data, ['elements' => [], 'fileIds' => []], $at]] );
        $this->assertSame( 3, PageVersion::where( 'versionable_id', $page->variant_id )->count() );
        $this->assertSame( $draft->id, PageVariant::findOrFail( $page->variant_id )->latest_id );

        // and if the pending versions of the import are removed
        $command->check( PageView::findOrFail( $page->id ), [] );
        $this->assertSame( 2, PageVersion::where( 'versionable_id', $page->variant_id )->count() );
        $this->assertSame( $draft->id, PageVariant::findOrFail( $page->variant_id )->latest_id );
    }


    public function testPendingVersionsRepairMissingLatestVersion(): void
    {
        $data = ['name' => 'Page', 'title' => 'Page', 'path' => 'page', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $page = Pages::create( $data, [] );
        $at = strtotime( '2030-01-01 00:00:00' );
        $scheduled = Pages::version( $page, $data, Pages::aux( [] ), [], [], 'en', 'importer', date( 'Y-m-d H:i:s', $at ) );
        PageVariant::whereKey( $page->variant_id )->toBase()->update( ['latest_id' => 'ffffffff-ffff-7fff-bfff-ffffffffffff'] );

        $command = new class extends Commands {
            use PendingVersions;

            protected $signature = 'test:base-import';

            /** @param array<int, array{0: array<string, mixed>, 1: array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}, 2: int|null}> $versions */
            public function check( PageView $page, array $versions ): void
            {
                $this->editor = 'importer';
                $this->saveVersions( $page, $versions );
            }
        };

        // a latest version ID pointing to a missing version isn't the draft of another editor
        $command->check( PageView::findOrFail( $page->id ), [[$data, ['elements' => [], 'fileIds' => []], $at]] );
        $this->assertSame( $scheduled->id, PageVariant::findOrFail( $page->variant_id )->latest_id );
    }


    public function testPendingVersionsOfPagesSavedAgainAreFound(): void
    {
        $data = ['name' => 'Page', 'title' => 'Page', 'path' => 'page', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $page = Pages::create( $data, [] );
        Pages::publish( $page, $data, ['content' => []], [], [], 'en', 'importer' );
        $at = strtotime( '2030-01-01 00:00:00' );

        $command = new class extends Commands {
            use PendingVersions;

            protected $signature = 'test:base-import';

            /** @param array<int, array{0: array<string, mixed>, 1: array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}, 2: int|null}> $versions */
            public function check( PageView $page, array $versions ): void
            {
                $this->editor = 'importer';
                $this->saveVersions( $page, $versions );
            }
        };

        // the page has no pending versions when they are fetched, the ones saved since are removed again
        $command->check( PageView::findOrFail( $page->id ), [] );
        $command->check( PageView::findOrFail( $page->id ), [[$data, ['elements' => [], 'fileIds' => []], $at]] );
        $this->assertSame( 1, PageVersion::where( 'versionable_id', $page->variant_id )->where( 'published', false )->count() );
        $command->check( PageView::findOrFail( $page->id ), [] );
        $this->assertSame( 0, PageVersion::where( 'versionable_id', $page->variant_id )->where( 'published', false )->count() );
    }


    public function testTransactionRestoresPendingVersionsOfFailedImports(): void
    {
        $data = ['name' => 'Page', 'title' => 'Page', 'path' => 'page', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $page = Pages::create( $data, [] );
        Pages::publish( $page, $data, ['content' => []], [], [], 'en', 'importer' );
        $at = strtotime( '2030-01-01 00:00:00' );

        $command = new class extends Commands {
            use PendingVersions;

            protected $signature = 'test:base-import';

            /** @param array<int, array{0: array<string, mixed>, 1: array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}, 2: int|null}> $versions */
            public function check( PageView $page, array $versions, bool $fail = false ): void
            {
                $this->editor = 'importer';
                $this->createdFiles ??= Collection::make();

                $this->transaction( 'page', function() use ( $page, $versions, $fail ) {
                    $this->saveVersions( $page, $versions );

                    if( $fail ) {
                        throw new \RuntimeException( 'failed' );
                    }
                } );
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );

        // the versions removed by the rolled back record are still pending, so they are removed by the next import of the page
        $command->check( PageView::findOrFail( $page->id ), [[$data, ['elements' => [], 'fileIds' => []], $at]] );
        $command->check( PageView::findOrFail( $page->id ), [], true );
        $this->assertSame( 1, PageVersion::where( 'versionable_id', $page->variant_id )->where( 'published', false )->count() );
        $command->check( PageView::findOrFail( $page->id ), [] );
        $this->assertSame( 0, PageVersion::where( 'versionable_id', $page->variant_id )->where( 'published', false )->count() );
    }


    public function testTransactionRestoresReplacedPagesAndNamesOfFailedImports(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            /** @return array{0: string|null, 1: string|null, 2: array<string, bool>} */
            public function check( PageView $about, PageView $team ): array
            {
                $this->createdFiles = Collection::make();
                $this->createdPages = Collection::make();
                $this->namedFiles = ['f1' => true];
                $this->imported( 1, $about, 'About', 'about' );

                $this->transaction( 'failed', function() use ( $about, $team ) {
                    // the entry of the source record is replaced in place, so it isn't removed by its position
                    $this->imported( 1, $team, 'Team', 'team' );
                    $this->imported( 2, $team, 'Team', 'team' );
                    // entries added by the callback are removed even if they are replaced again
                    $this->imported( 2, $about, 'About', 'about' );
                    $this->namedFiles['f1'] = true;
                    $this->namedFiles['f2'] = true;
                    throw new \RuntimeException( 'failed' );
                } );

                return [$this->createdPath( 1 ), $this->createdPath( 2 ), $this->namedFiles];
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );

        $data = ['name' => 'About', 'title' => 'About', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $about = Pages::create( ['path' => 'about'] + $data, [] );
        $team = Pages::create( ['path' => 'team'] + $data, [] );

        $this->assertSame( ['about', null, ['f1' => true]], $command->check( $about, $team ) );
    }



    public function testPrefetchedPagesAreUsedOnce(): void
    {
        $command = new class extends Commands {
            protected const PREFETCH_SIZE = 2;
            protected $signature = 'test:base-import';

            /** @return array{0: list<string>, 1: string|null, 2: string|null, 3: string|null, 4: string|null, 5: list<string>, 6: list<string>, 7: string|null, 8: string|null} */
            public function check(): array
            {
                $this->domain = 'example.com';
                $about = Pages::create( ['name' => 'About', 'path' => 'about', 'domain' => 'example.com'], [] );
                $team = Pages::create( ['name' => 'Team', 'path' => '/team', 'domain' => 'example.com'], [] );

                $this->prefetchPages( ['/about', 'team', 'new', 'about'] );
                $prefetched = array_keys( $this->domainPages[$this->domain] );

                $results = [$this->pageByPath( 'about' )?->id, $this->pageByPath( '/team/' )?->id, $this->pageByPath( 'new' )?->id];
                // pages created after prefetching are found because each prefetched page is used once
                $created = Pages::create( ['name' => 'New', 'path' => 'new', 'domain' => 'example.com'], [] );
                $results[] = $this->pageByPath( 'new' )?->id === $created->id ? 'created' : null;

                // only the last pages are kept if there are more than allowed
                $this->prefetchPages( ['a', 'b'] );
                $this->prefetchPages( ['c'] );
                $kept = array_keys( $this->domainPages[$this->domain] );

                // pages fetched again are kept like the new ones
                $this->prefetchPages( ['d'] );
                $this->prefetchPages( ['c', 'e'] );

                return [$prefetched, ...$results, $kept, array_keys( $this->domainPages[$this->domain] ), $about->id, $team->id];
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );

        [$prefetched, $about, $team, $new, $created, $kept, $refetched, $aboutId, $teamId] = $command->check();

        $this->assertSame( ['about', 'team', 'new'], $prefetched );
        $this->assertSame( $aboutId, $about );
        $this->assertSame( $teamId, $team );
        $this->assertNull( $new );
        $this->assertSame( 'created', $created );
        $this->assertSame( ['c'], $kept );
        $this->assertSame( ['c', 'e'], $refetched );
    }



    public function testImportedKeepsPagesWithoutContent(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            /** @return array{0: PageView, 1: PageView|null, 2: PageView|null, 3: string|null, 4: string|null, 5: string|null} */
            public function check( PageView $page ): array
            {
                $this->createdPages = Collection::make();
                $this->tally = new \Aimeos\Cms\Import\Tally();

                $returned = $this->imported( 1, $page, 'About', 'about' );

                return [$returned, $this->createdPage( 1 ), $this->createdPage( 2 ), $this->createdPages->get( 1 ), $this->createdPath( 1 ), $this->createdPath( 2 )];
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );

        $data = ['name' => 'About', 'title' => 'About', 'path' => 'about', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $content = [['id' => 'content-1', 'type' => 'text', 'group' => 'main', 'data' => ['type' => 'text', 'text' => 'Body']]];
        $page = Pages::create( $data, $content );
        $page->setRelation( 'files', Collection::make() );
        $page->load( 'page' );

        [$returned, $stored, $missing, $kept, $path, $noPath] = $command->check( $page );

        $this->assertSame( $page, $returned );
        $this->assertSame( 'content-1', $returned->content[0]->id ?? null );
        $this->assertInstanceOf( PageView::class, $stored );
        $this->assertNotSame( $page, $stored );
        $this->assertSame( [], $stored->getRelations() );
        $this->assertEqualsCanonicalizing( ['id', 'variant_id', 'parent_id', 'tenant_id', 'lang', 'domain', 'path'], array_keys( $stored->getAttributes() ) );
        $this->assertSame( $page->id, $stored->id );
        $this->assertSame( 'about', $stored->path );
        $this->assertSame( 'en', $stored->lang );
        $this->assertSame( '', $stored->domain );
        $this->assertNull( $stored->parent_id );
        $this->assertTrue( $stored->exists );
        $this->assertSame( 'about', $path );
        $this->assertNull( $noPath );
        $this->assertNull( $missing );
        // only the IDs, language and URL are kept packed into a string
        $this->assertSame( implode( "\x1F", [$page->id, $page->variant_id, "\0", $page->tenant_id, 'en', '', 'about'] ), $kept );

        // the tree node is loaded again if the kept page is used as parent
        $child = Pages::create( ['path' => 'about/team'] + $data, [], $stored );

        $this->assertSame( $page->id, $child->parent_id );
    }



    public function testBatchesAreCommittedAfterSomeTime(): void
    {
        $run = function( int $seconds ): array {
            $command = new class( $seconds ) extends Commands {
                protected $signature = 'test:base-import';

                public function __construct( int $seconds )
                {
                    parent::__construct();
                    $this->batchSeconds = $seconds;
                }

                public function handle(): void
                {
                    $this->editor = 'importer';
                    $this->connection = 'test';
                    $this->createdFiles = Collection::make();

                    foreach( range( 1, 3 ) as $num ) {
                        $this->transaction( "file {$num}", fn() => $this->createFile( 'image/png', "File {$num}", "https://time.example/{$num}.png" ) );
                    }
                }
            };
            $command->setLaravel( app() );

            $db = DB::connection( config( 'cms.db', 'sqlite' ) );
            $level = $db->transactionLevel();
            $saved = [];
            Event::listen( TransactionCommitted::class, function( $event ) use ( $level, &$saved ) {
                if( $event->connection->transactionLevel() === $level ) {
                    $saved[] = File::count();
                }
            } );

            $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) );
            Event::forget( TransactionCommitted::class );
            File::query()->forceDelete();

            return $saved;
        };

        // incomplete batches are committed when they take too long and at the end
        $this->assertSame( [1, 2, 3, 3], $run( 0 ) );
        $this->assertSame( [3], $run( 10 ) );
    }



    public function testPrefetchedFilesAreUsedOnce(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';
            /** @var array<int, string> */
            public array $ids = [];
            /** @var array<int, string|null> */
            public array $once = [];

            public function handle(): void
            {
                $this->editor = 'importer';
                $this->connection = 'test';
                $this->createdFiles = Collection::make();

                // the files are looked up by their path
                $this->createdFiles->put( 'https://pre.example/created.png', 'created' );
                $this->prefetchFiles( ['https://pre.example/a.png', 'https://pre.example/b.png', 'https://pre.example/c.png', 'https://map.example/b.png', 'https://pre.example/created.png', ''] );
                $this->prefetchFiles( ['https://pre.example/a.png'] );

                foreach( ['a', 'b', 'a', 'created'] as $name ) {
                    $this->ids[] = $this->createFile( 'image/png', "New {$name}", "https://pre.example/{$name}.png" );
                }

                // the first file of the path is prefetched and it's only used once
                foreach( [1, 2] as $num ) {
                    $this->once[] = $this->prefetchedFile( 'https://pre.example/c.png', fn() => null )?->id;
                }
            }
        };
        $command->setLaravel( app() );

        $file = Files::reference( 'image/png', 'Old a', 'https://pre.example/a.png', 'importer' );
        $first = Files::reference( 'image/png', 'First c', 'https://pre.example/c.png', 'importer' );
        $second = Files::reference( 'image/png', 'Second c', 'https://pre.example/c.png', 'importer' );
        Files::reference( 'image/png', 'Other b', 'https://map.example/b.png', 'importer' );

        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $queries = $this->logged( $db, fn() => $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) ) );

        $byPath = $queries->filter( fn( $query ) => str_starts_with( $query['query'], 'select * from "cms_files" where "path"' ) );

        // the files are fetched at once, the created ones aren't fetched again
        $this->assertSame( [
            ['https://pre.example/a.png', 'https://pre.example/b.png', 'https://pre.example/c.png', 'https://map.example/b.png'],
        ], $byPath->map( fn( $query ) => array_slice( $query['bindings'], 0, -1 ) )->values()->all() );

        $this->assertSame( (string) $file->id, $command->ids[0] );
        $this->assertNotContains( $command->ids[1], [(string) $file->id, ''] );
        $this->assertSame( [(string) $file->id, 'created'], array_slice( $command->ids, 2 ) );
        $this->assertSame( 'New a', $file->fresh()?->name );
        // the file with the lowest ID is used if several have the same path, SQL Server sorts UUIDs differently
        $this->assertSame( $command->once[0], (string) File::whereKey( [$first->id, $second->id] )->orderBy( 'id' )->value( 'id' ) );
        $this->assertNull( $command->once[1] );
    }



    public function testFilesMatchExactPathsOnlyWithCaseInsensitiveCollations(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';
            /** @var array<string, string|null> */
            public array $prefetched = [];
            /** @var array<string, string|null> */
            public array $existing = [];

            public function handle(): void
            {
                $this->editor = 'importer';
                $this->createdFiles = Collection::make();

                $this->prefetchFiles( ['https://pre.example/Upper.png', 'https://pre.example/same.png'] );
                $this->prefetched = array_map( fn( $file ) => $file?->id, $this->prefetchedFiles );
                $this->prefetchedFiles = [];

                // files which weren't prefetched are looked up like the prefetched ones
                foreach( ['Upper' => 'https://pre.example/Upper.png', 'Same' => 'https://pre.example/same.png'] as $name => $path ) {
                    $this->existing[$path] = $this->existingFile( $path, $name )?->id;
                }
            }
        };
        $command->setLaravel( app() );

        // like the case-insensitive collations of MySQL, case-sensitive databases like PostgreSQL only match exact paths anyway
        if( DB::connection( config( 'cms.db', 'sqlite' ) )->getDriverName() === 'sqlite' ) {
            Schema::connection( config( 'cms.db', 'sqlite' ) )->table( 'cms_files', fn( Blueprint $table ) => $table->string( 'path' )->collation( 'NOCASE' )->change() );
        }

        // files whose paths only differ in case are different files in the source, also if they are older
        $other = Files::reference( 'image/png', 'Other', 'https://pre.example/SAME.png', 'importer' );
        Files::reference( 'image/png', 'Upper', 'https://pre.example/upper.png', 'importer' );
        $same = Files::reference( 'image/png', 'Same', 'https://pre.example/same.png', 'importer' );
        File::whereKey( $other->id )->toBase()->update( ['id' => '00000000-0000-7000-8000-000000000000'] );
        $expected = ['https://pre.example/Upper.png' => null, 'https://pre.example/same.png' => (string) $same->id];

        $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) );
        $this->assertSame( $expected, $command->prefetched );
        $this->assertSame( $expected, $command->existing );
    }


    public function testFilesDownloadedByIdArePrefetchedAndLookedUpOnce(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';
            /** @var array<string, string|null> */
            public array $prefetched = [];
            /** @var array<int, bool> */
            public array $downloadable = [];

            public function id( string $path ): string
            {
                return $this->fileId( $path );
            }

            protected function downloadsFile( string $path ): bool
            {
                return true;
            }

            public function handle(): void
            {
                $this->createdFiles = Collection::make();

                // URLs which only differ by their fragment are the same file
                $this->prefetchFiles( ['https://dl.example/a.png#one', 'https://dl.example/a.png#two'] );
                $this->prefetched = array_map( fn( $file ) => $file?->id, $this->prefetchedFiles );

                // files which weren't prefetched are looked up once, trashed and unknown files are downloaded again
                foreach( ['b', 'b', 'trashed', 'unknown'] as $name ) {
                    $this->downloadable[] = $this->downloadable( "https://dl.example/{$name}.png" );
                }
            }
        };
        $command->setLaravel( app() );

        $ids = [];
        foreach( ['a', 'b', 'trashed'] as $name )
        {
            $file = Files::reference( 'image/png', $name, "https://dl.example/{$name}.png", 'importer' );
            File::whereKey( $file->id )->toBase()->update( ['id' => $ids[$name] = $command->id( "https://dl.example/{$name}.png" )] );
        }
        File::findOrFail( $ids['trashed'] )->delete();

        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $queries = $this->logged( $db, fn() => $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) ) )
            ->filter( fn( $query ) => str_starts_with( $query['query'], 'select * from "cms_files" where "cms_files"."id"' ) );

        // SQL Server returns the IDs in upper case
        $id = (string) File::findOrFail( $ids['a'] )->id;
        $this->assertSame( ['https://dl.example/a.png#one' => $id, 'https://dl.example/a.png#two' => $id], $command->prefetched );
        $this->assertSame( [false, false, true, true], $command->downloadable );
        $this->assertCount( 3, $queries );
    }


    public function testFilesLookedUpForDownloadsAreLimited(): void
    {
        $command = new class extends Commands {
            protected const PREFETCH_SIZE = 2;
            protected $signature = 'test:base-import';
            /** @var array<int, string> */
            public array $keys = [];

            protected function downloadsFile( string $path ): bool
            {
                return true;
            }

            public function handle(): void
            {
                $this->createdFiles = Collection::make();

                // the files looked up by their ID don't fill the memory, the newest ones are kept
                foreach( range( 1, 10 ) as $num ) {
                    $this->downloadable( "https://dl.example/{$num}.png" );
                }

                $this->keys = array_keys( $this->prefetchedFiles );
            }
        };
        $command->setLaravel( app() );

        $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) );
        $this->assertSame( array_map( fn( $num ) => "https://dl.example/{$num}.png", range( 6, 10 ) ), $command->keys );
    }


    public function testPrefetchedFilesOfUpcomingRecordsAreKept(): void
    {
        $command = new class extends Commands {
            protected const PREFETCH_SIZE = 4;
            protected $signature = 'test:base-import';
            /** @var array<int, array<int, string>> */
            public array $keys = [];
            public ?string $file = null;

            public function handle(): void
            {
                $this->createdFiles = Collection::make();

                // the files of the upcoming records are kept while the files of single records are prefetched
                $this->prefetchFiles( ['a', 'b', 'c'] );
                $this->prefetchFiles( ['c', 'c', 'd'], false );
                $this->prefetchFiles( ['e'], false );
                $this->keys[] = array_keys( $this->prefetchedFiles );
                $this->file = $this->prefetchedFile( 'c', fn() => null )?->id;

                // files prefetched again are kept as the newest ones
                $this->prefetchFiles( ['b', 'f', 'g'] );
                $this->keys[] = array_keys( $this->prefetchedFiles );
            }
        };
        $command->setLaravel( app() );
        $file = Files::reference( 'image/png', 'C', 'c', 'importer' );

        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $queries = $this->logged( $db, fn() => $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) ) )
            ->filter( fn( $query ) => str_starts_with( $query['query'], 'select * from "cms_files" where "path"' ) );

        $this->assertSame( [['a', 'b', 'c', 'd', 'e'], ['b', 'f', 'g']], $command->keys );

        // files prefetched before aren't looked up again, even if their path is passed twice
        $this->assertSame( [['a', 'b', 'c'], ['d'], ['e'], ['f', 'g']], $queries->map( fn( $query ) => array_slice( $query['bindings'], 0, -1 ) )->values()->all() );
        $this->assertSame( (string) $file->id, $command->file );
    }



    public function testSaveVariantLoadsSourceOncePerPage(): void
    {
        $data = ['name' => 'About', 'title' => 'About', 'path' => 'about', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $content = [['id' => 'content-1', 'type' => 'text', 'group' => 'main', 'data' => ['type' => 'text', 'text' => 'Body']]];
        $page = Pages::create( $data, $content );
        Pages::publish( $page, $data, ['content' => $content], [], [], 'en', 'importer' );

        $elements = ['elements' => [['type' => 'text', 'group' => 'main', 'data' => ['type' => 'text', 'text' => 'Text']]], 'fileIds' => []];
        $de = Variants::save( $page, ['lang' => 'de', 'domain' => ''], 'ueber', ['name' => 'Über', 'title' => 'Über'] + $data, $elements, 'importer', null, Variants::source( $page ) );
        $this->assertInstanceOf( PageView::class, $de );

        // prepared source variants are used as they are
        $prepared = ['hashes' => ['content-1' => 'prepared']] + Variants::source( $de );
        $es = Variants::save( $de, ['lang' => 'es', 'domain' => ''], 'sobre', ['name' => 'Sobre', 'title' => 'Sobre'] + $data, $elements, 'importer', null, $prepared );
        $this->assertEquals( ['content-1' => 'prepared'], $es?->hashes );

        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            /** @param array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>} $elements */
            public function check( PageView $page, array $elements ): int
            {
                $this->editor = 'importer';
                $count = 0;
                DB::listen( function( $query ) use ( &$count ) {
                    $count += (int) preg_match( '/^select (top 1 )?.*"cms_page_view"."id" = \? and .*(?(1)|limit 1)$/s', strtr( $query->sql, ['`' => '"', '[' => '"', ']' => '"'] ) );
                } );

                foreach( ['fr' => 'a-propos', 'it' => 'chi-siamo'] as $lang => $slug ) {
                    $this->saveVariant( $page, ['lang' => $lang, 'domain' => ''], $slug, ['name' => $slug, 'title' => $slug, 'status' => 1], $elements, null );
                }

                // a new version of the page needs its source again
                $page->latest_id = 'new';
                $this->saveVariant( $page, ['lang' => 'nl', 'domain' => ''], 'over', ['name' => 'Over', 'title' => 'Over', 'status' => 1], $elements, null );

                return $count;
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );

        // the source of the translation is loaded once for all languages of the same version
        $this->assertSame( 2, $command->check( $de, $elements ) );
        $this->assertSame( ['de', 'en', 'es', 'fr', 'it', 'nl'], PageVariant::where( 'page_id', $page->id )->orderBy( 'lang' )->pluck( 'lang' )->all() );
    }



    public function testLinkPagesAreOnlySavedOverOwnLinkPages(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            public function start(): PageView
            {
                $this->editor = 'importer';
                $this->lang = 'en';
                $this->domain = '';
                $this->usedPages = [];

                return $this->getOrCreateRoot();
            }

            /**
             * @param array<string, mixed> $data Page data overwriting the default ones
             * @return array{page: PageView, status: Status}|null
             */
            public function link( string $slug, PageView $parent, array $data = [], bool $replace = false ): ?array
            {
                $pageData = $data + ['to' => '/target'] + $this->pageData( $slug, $slug, 2 );

                if( !$replace ) {
                    return $this->saveLink( $slug, $pageData, $parent );
                }

                // own link pages are replaced even if saved by this import like the Drupal redirects do
                $page = $this->pageByPath( $slug );
                return !$page || $this->linkOwned( $page, $pageData ) ? $this->storeLink( $pageData, $parent, $page ) : null;
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );

        $root = $command->start();
        $new = $command->link( 'old', $root );
        $this->assertSame( Status::Imported, $new['status'] ?? null );
        // link pages saved by this import aren't overwritten unless replacing them is allowed
        $this->assertNull( $command->link( 'old', $root, ['to' => '/other'] ) );
        $this->assertSame( Status::Updated, $command->link( 'old', $root, ['to' => '/other'], true )['status'] ?? null );
        // pages which aren't link pages or are saved in another language or by another editor are kept
        $this->assertNull( $command->link( '', $root ) );
        $this->assertSame( Status::Imported, $command->link( 'fremd', $root, ['lang' => 'de'] )['status'] ?? null );
        $command->start();
        $this->assertNull( $command->link( 'fremd', $root ) );
        $this->assertSame( Status::Unchanged, $command->link( 'fremd', $root, ['lang' => 'de'] )['status'] ?? null );
        $command->link( 'extern', $root );
        PageVariant::where( 'path', 'extern' )->update( ['editor' => 'someone'] );
        $command->start();
        $this->assertNull( $command->link( 'extern', $root ) );

        // link pages of previous imports are restored and moved below the new parent once per import
        $folder = $command->link( 'folder', $root )['page'] ?? $root;
        Page::findOrFail( $new['page']->id ?? '' )->delete();
        $updated = $command->link( 'old', $folder, ['to' => '/new'] );
        $this->assertSame( Status::Updated, $updated['status'] ?? null );
        $this->assertSame( $new['page']->id ?? '', $updated['page']->id ?? null );
        $page = PageView::findOrFail( $new['page']->id ?? '' );
        $this->assertSame( ['/new', $folder->id], [$page->to, $page->parent_id] );
        $this->assertNull( $command->link( 'old', $folder ) );
    }


    public function testClaimingRedirectPagesTellsWhyItFails(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            public function start( bool $replaces ): PageView
            {
                $this->editor = 'importer';
                $this->lang = 'en';
                $this->domain = '';
                $this->usedPages = [];
                $this->replacesRedirects = $replaces;

                return $this->getOrCreateRoot();
            }

            public function link( string $slug, PageView $parent ): void
            {
                $this->saveLink( $slug, ['to' => '/target'] + $this->pageData( $slug, $slug, 2 ), $parent );
            }

            public function previous( string $path ): string
            {
                try {
                    return (string) $this->previousPage( $path )?->path;
                } catch( \RuntimeException $e ) {
                    return $e->getMessage();
                }
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );

        $command->link( 'old', $command->start( false ) );
        $command->start( false );

        // redirects of previous imports are only replaced by importers whose records are shown at their URLs instead
        $this->assertSame( 'URL /old is used by a redirect of a previous import', $command->previous( 'old' ) );
        $command->start( true );
        $this->assertSame( 'old', $command->previous( 'old' ) );
        $this->assertSame( 'URL /old is used by another page of this import', $command->previous( 'old' ) );

        PageVariant::where( 'path', 'old' )->update( ['editor' => 'someone'] );
        $command->start( true );
        $this->assertSame( "URL /old is used by a page which wasn't imported or was changed since", $command->previous( 'old' ) );
    }


    public function testUrlsOfTranslationsAreUsedByOtherPages(): void
    {
        $data = ['name' => 'About', 'title' => 'About', 'path' => 'about', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $content = [['id' => 'content-1', 'type' => 'text', 'group' => 'main', 'data' => ['type' => 'text', 'text' => 'Body']]];
        $page = Pages::create( $data, $content );
        Pages::publish( $page, $data, ['content' => $content], [], [], 'en', 'importer' );
        Variants::save( $page, ['lang' => 'de', 'domain' => ''], 'ueber', ['name' => 'Über', 'title' => 'Über'] + $data,
            ['elements' => [['type' => 'text', 'group' => 'main', 'data' => ['type' => 'text', 'text' => 'Text']]]], 'importer', null, Variants::source( $page ) );

        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            public function start(): PageView
            {
                $this->editor = 'importer';
                $this->lang = 'en';
                $this->domain = '';
                $this->usedPages = [];

                return $this->getOrCreateRoot();
            }

            public function save( string $slug, PageView $parent ): string
            {
                try {
                    return $this->savePage( $slug, $this->pageData( $slug, $slug, 1 ), ['elements' => [], 'fileIds' => []], $parent )['status']->name;
                } catch( \RuntimeException $e ) {
                    return $e->getMessage();
                }
            }

            /** @return array{page: PageView, status: Status}|null */
            public function link( string $slug, PageView $parent ): ?array
            {
                return $this->saveLink( $slug, ['to' => '/target'] + $this->pageData( $slug, $slug, 2 ), $parent );
            }
        };
        $command->setOutput( new OutputStyle( new ArrayInput( [] ), new BufferedOutput() ) );
        $root = $command->start();

        // the URLs of translations are only found among all variants, links are skipped like for other pages
        $this->assertSame( "URL /ueber is used by a page which wasn't imported or was changed since", $command->save( 'ueber', $root ) );
        $this->assertSame( "URL /ueber is used by a page which wasn't imported or was changed since", $command->save( '/ueber/', $root ) );
        $this->assertNull( $command->link( 'ueber', $root ) );
        $this->assertSame( 'Imported', $command->save( 'other', $root ) );
        $this->assertSame( ['about', 'other', 'ueber'], PageVariant::where( 'path', '!=', '' )->orderBy( 'path' )->pluck( 'path' )->all() );
    }



    public function testImportsAreCommittedInBatches(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import {--fail}';
            protected int $batchSize = 2;

            public function handle(): void
            {
                $this->createdFiles = Collection::make();

                foreach( range( 1, 5 ) as $num )
                {
                    $this->transaction( "record {$num}", function() use ( $num ) {
                        Element::forceCreate( ['lang' => 'en', 'type' => 'text', 'name' => "Batch {$num}", 'data' => ['type' => 'text', 'text' => 'Text'], 'editor' => 'importer'] );

                        if( $num === 3 ) {
                            throw new \RuntimeException( 'failed' );
                        }
                    } );
                }

                if( $this->option( 'fail' ) ) {
                    throw new \RuntimeException( 'aborted' );
                }
            }
        };
        $command->setLaravel( app() );

        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $level = $db->transactionLevel();
        $commits = 0;
        Event::listen( TransactionCommitted::class, function( $event ) use ( $level, &$commits ) {
            $commits += (int) ( $event->connection->transactionLevel() === $level );
        } );

        $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) );
        // after the 2nd and 4th record and at the end, the failed record is rolled back only
        $this->assertSame( 3, $commits );
        $this->assertSame( $level, $db->transactionLevel() );
        $this->assertSame( ['Batch 1', 'Batch 2', 'Batch 4', 'Batch 5'], Element::where( 'name', 'like', 'Batch %' )->orderBy( 'name' )->pluck( 'name' )->all() );

        // records imported before an error are kept
        Element::where( 'name', 'like', 'Batch %' )->forceDelete();

        try {
            $command->run( new ArrayInput( ['--fail' => true] ), new BufferedOutput() );
            $this->fail( 'Exception expected' );
        } catch( \RuntimeException $e ) {
            $this->assertSame( 'aborted', $e->getMessage() );
        }

        $this->assertSame( $level, $db->transactionLevel() );
        $this->assertSame( 4, Element::where( 'name', 'like', 'Batch %' )->count() );
    }



    public function testOnlyInvalidOptionsAreShownAsErrors(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import {--option} {--other}';

            public function handle(): void
            {
                $this->createdFiles = Collection::make();

                throw $this->option( 'option' ) ? new \Aimeos\Cms\Import\InvalidOption( 'invalid option' ) : new \InvalidArgumentException( 'other' );
            }
        };
        $command->setLaravel( app() );

        $this->assertSame( 1, $command->run( new ArrayInput( ['--option' => true] ), $output = new BufferedOutput() ) );
        $this->assertStringContainsString( 'invalid option', $output->fetch() );

        // other invalid arguments are errors of the import
        $this->expectException( \InvalidArgumentException::class );
        $this->expectExceptionMessage( 'other' );
        $command->run( new ArrayInput( [] ), new BufferedOutput() );
    }



    public function testFailedFinalCommitKeepsErrorOfImport(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';
            public bool $forgotten = false;

            public function handle(): void
            {
                $this->createdFiles = Collection::make();

                throw new \RuntimeException( 'aborted' );
            }

            protected function committing(): void
            {
                throw new \RuntimeException( 'commit failed' );
            }

            protected function forgetDownloads(): void
            {
                $this->forgotten = true;
            }
        };
        $command->setLaravel( app() );

        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $level = $db->transactionLevel();

        try {
            $command->run( new ArrayInput( [] ), $output = new BufferedOutput() );
            $this->fail( 'Exception expected' );
        } catch( \RuntimeException $e ) {
            $this->assertSame( 'aborted', $e->getMessage() );
        }

        // the error of the commit is shown, the downloads are forgotten and the batch is rolled back
        $this->assertStringContainsString( 'Committing the imported records failed: commit failed', $output->fetch() );
        $this->assertTrue( $command->forgotten );
        $this->assertSame( $level, $db->transactionLevel() );
    }



    public function testDatesOfLastBatchAreWrittenByFinalCommit(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            public function handle(): void
            {
                $this->createdFiles = Collection::make();

                $this->transaction( 'record', function() {
                    $data = ['name' => 'Dated', 'title' => 'Dated', 'path' => 'dated', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
                    $this->sourceDates( Pages::create( $data, [] ), '2020-01-02 03:04:05', '2021-02-03 04:05:06' );
                } );
            }
        };
        $command->setLaravel( app() );

        $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) );

        $variant = PageVariant::where( 'path', 'dated' )->firstOrFail();
        $this->assertSame( '2020-01-02 03:04:05', $variant->created_at?->format( 'Y-m-d H:i:s' ) );
        $this->assertSame( '2021-02-03 04:05:06', $variant->updated_at?->format( 'Y-m-d H:i:s' ) );
    }



    public function testPublishedVersionPreservesPageContent(): void
    {
        $node = new Page( ['source' => ''] );
        $node->save();

        $root = $node->variants()->create( ['name' => 'Home', 'path' => '/', 'tag' => 'root'] )->view;
        $data = ['name' => 'Imported', 'path' => '/imported', 'status' => 1];
        $content = [['id' => 'content-1', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'Body']]];
        $page = \Aimeos\Cms\Import\Pages::create( $data, $content, $root );
        $command = new class extends Commands {
            protected $signature = 'test:base-import';
        };

        ( new \ReflectionProperty( Commands::class, 'lang' ) )->setValue( $command, 'en' );
        ( new \ReflectionProperty( Commands::class, 'editor' ) )->setValue( $command, 'test' );
        ( new \ReflectionMethod( Commands::class, 'createVersion' ) )->invoke( $command, $page, $data, ['elements' => $content, 'fileIds' => []] );

        $page->refresh()->load( 'latest' );
        $published = (array) $page->content;
        $versioned = (array) $page->latest?->aux->content;

        $this->assertSame( 'Body', $published[0]->data->text ?? null );
        $this->assertSame( 'Body', $versioned[0]->data->text ?? null );
    }



    public function testCommitNowCommitsPendingBatch(): void
    {
        $command = new class extends Commands {
            protected $signature = 'test:base-import';
            /** @var array<int, array{0: int, 1: int}> Batched records and committing() calls after each step */
            public array $result = [];
            public int $committing = 0;
            public float $started = 0;

            public function handle(): void
            {
                $this->createdFiles = Collection::make();

                // nothing batched
                $this->commitNow();
                $this->result[] = [$this->batched, $this->committing];

                // within the transaction of a record
                $this->batched = 2;
                DB::connection( config( 'cms.db', 'sqlite' ) )->transaction( fn() => $this->commitNow() );
                $this->result[] = [$this->batched, $this->committing];

                $this->batchStarted = 0;
                $this->commitNow();
                $this->result[] = [$this->batched, $this->committing];
                $this->started = $this->batchStarted;
            }

            /**
             * Batches a record outside of the batch transaction and commits it.
             */
            public function outside(): int
            {
                $this->batched = 1;
                $this->commitNow();

                return $this->batched;
            }

            protected function committing(): void
            {
                $this->committing++;
                parent::committing();
            }
        };
        $command->setLaravel( app() );

        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $level = $db->transactionLevel();
        $commits = 0;
        Event::listen( TransactionCommitted::class, function( $event ) use ( $level, &$commits ) {
            if( $event->connection->transactionLevel() === $level ) {
                $commits++;
            }
        } );

        $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) );
        // only the pending batch is committed and the batch is started again
        $this->assertSame( [[0, 0], [2, 0], [0, 1]], $command->result );
        $this->assertGreaterThan( 0, $command->started );
        // by commitNow() and at the end
        $this->assertSame( 2, $commits );
        $this->assertSame( $level, $db->transactionLevel() );

        // nothing is committed outside of the batch transaction
        $this->assertSame( 1, $command->outside() );
        $this->assertSame( 2, $commits );
        // by commitNow() and the final commit
        $this->assertSame( 2, $command->committing );
    }



    public function testPrefetchedVariantsAreUsedOnce(): void
    {
        $data = ['name' => 'About', 'title' => 'About', 'path' => 'about', 'lang' => 'en', 'domain' => '', 'status' => 1, 'editor' => 'importer'];
        $content = [['id' => 'content-1', 'type' => 'text', 'group' => 'main', 'data' => ['type' => 'text', 'text' => 'Body']]];
        $page = Pages::create( $data, $content );
        Pages::publish( $page, $data, ['content' => $content], [], [], 'en', 'importer' );
        Variants::save( $page, ['lang' => 'de', 'domain' => ''], 'ueber', ['name' => 'Über', 'title' => 'Über'] + $data,
            ['elements' => [['type' => 'text', 'group' => 'main', 'data' => ['type' => 'text', 'text' => 'Text']]]], 'importer', null, Variants::source( $page ) );

        $command = new class extends Commands {
            protected $signature = 'test:base-import';

            /**
             * @param array<int, string> $ids
             */
            public function prefetch( array $ids ): void
            {
                $this->prefetchVariants( $ids );
            }

            /**
             * @return array<int, string>
             */
            public function langs( PageView $page ): array
            {
                $langs = array_keys( $this->variants( $page ) );
                sort( $langs );

                return $langs;
            }
        };

        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $count = function( \Closure $fn ) use ( $db ): array {
            $db->flushQueryLog();
            $db->enableQueryLog();
            $result = $fn();
            $db->disableQueryLog();

            return [$result, count( $db->getQueryLog() )];
        };
        $missing = ( new PageView() )->newFromBuilder( ['id' => $this->uuid( 0 )] );
        $id = $page->id ?? '';
        $ids = [$id, ...array_map( fn( $num ) => $this->uuid( $num ), range( 0, \Aimeos\Cms\DB::IN_SIZE ) )];

        // one query per chunk of page IDs
        $this->assertSame( [null, 2], $count( fn() => $command->prefetch( [...$ids, $id] ) ) );
        // prefetched variants are used once, then they are fetched again
        $this->assertSame( [['de', 'en'], 0], $count( fn() => $command->langs( $page ) ) );
        $this->assertSame( [['de', 'en'], 1], $count( fn() => $command->langs( $page ) ) );
        // pages without variants have none without query
        $this->assertSame( [[], 0], $count( fn() => $command->langs( $missing ) ) );
        $this->assertSame( [[], 1], $count( fn() => $command->langs( $missing ) ) );
        // prefetching discards the variants prefetched before
        $command->prefetch( [$id] );
        $command->prefetch( [] );
        $this->assertSame( [['de', 'en'], 1], $count( fn() => $command->langs( $page ) ) );
    }



    public function testFilesAreForgottenAfterCommit(): void
    {
        $run = function( bool $keep ): array {
            $command = new class( $keep ) extends Commands {
                protected const PREFETCH_SIZE = 2;
                protected $signature = 'test:base-import';
                protected int $batchSize = 1;
                /** @var array<int, string> */
                public array $result = [];

                public function __construct( private bool $keep )
                {
                    parent::__construct();
                }

                public function handle(): void
                {
                    $this->editor = 'importer';
                    $this->connection = 'test';
                    $this->createdFiles = Collection::make();

                    foreach( range( 1, 4 ) as $num )
                    {
                        $this->transaction( "file {$num}", function() use ( $num ) {
                            $this->createFile( 'image/png', "File {$num}", "https://forget.example/{$num}.png" );
                        } );
                    }

                    $this->result = $this->createdFiles->keys()->all();
                }

                protected function keepsFiles(): bool
                {
                    return $this->keep;
                }
            };
            $command->setLaravel( app() );

            $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) );
            File::query()->forceDelete();

            return $command->result;
        };
        $url = fn( int ...$nums ) => array_map( fn( $num ) => "https://forget.example/{$num}.png", $nums );

        // committed files are found by their path again, so only the last ones are kept
        $this->assertSame( $url( 3, 4 ), $run( false ) );
        // the created files are kept for pruning
        $this->assertSame( $url( 1, 2, 3, 4 ), $run( true ) );
    }



    public function testKeepsDownloadsOfNeededFiles(): void
    {
        $this->configure( ['cms.allow-internal' => true] );
        $sent = [];
        Http::fake( function( $request ) use ( &$sent ) {
            $sent[] = $request->url();
            return Http::response( 'data', 200, ['Content-Type' => 'image/png'] );
        } );

        $command = new class extends Commands {
            protected $signature = 'test:base-import';
            public bool $kept = false;

            public function handle(): void
            {
                $this->editor = 'importer';
                $this->createdFiles = Collection::make();

                // files downloaded before and needed again are kept while the others are removed
                $this->download( [], ['http://127.0.0.1/needed/a.png', 'http://127.0.0.1/needed/b.png'] );
                $this->download( [], ['http://127.0.0.1/needed/a.png'] );
                $this->kept = $this->downloaded( 'http://127.0.0.1/needed/a.png' ) !== null
                    && $this->downloaded( 'http://127.0.0.1/needed/b.png' ) === null;
            }
        };
        $command->setLaravel( app() );

        $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) );
        $this->assertTrue( $command->kept );
        $this->assertSame( ['http://127.0.0.1/needed/a.png', 'http://127.0.0.1/needed/b.png'], $sent );
    }



    public function testRenamesFilesUsedAgainOnlyOncePerImport(): void
    {
        $run = function( array $names ) {
            $command = new class( $names ) extends Commands {
                protected const PREFETCH_SIZE = 1;
                protected $signature = 'test:base-import';
                protected int $batchSize = 1;

                /** @param array<int, string> $names */
                public function __construct( private array $names )
                {
                    parent::__construct();
                }

                public function handle(): void
                {
                    $this->editor = 'importer';
                    $this->connection = 'test';
                    $this->createdFiles = Collection::make();

                    foreach( $this->names as $num => $name )
                    {
                        $this->transaction( "file {$num}", function() use ( $num, $name ) {
                            $this->createFile( 'image/png', $name, 'https://shared.example/logo.png' );
                            $this->createFile( 'image/png', "Other {$num}", "https://other.example/{$num}.png" );
                        } );
                    }
                }

                protected function keepsFiles(): bool
                {
                    return false;
                }
            };
            $command->setLaravel( app() );

            $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) );
            $file = File::where( 'path', 'https://shared.example/logo.png' )->firstOrFail();

            return [$file->name, $file->versions()->count()];
        };

        // the file isn't renamed when it's used again after the created files were forgotten
        $this->assertSame( ['Logo A', 1], $run( ['Logo A', 'Logo B', 'Logo A'] ) );
        // files of previous imports are only renamed by their first use
        $this->assertSame( ['Logo B', 2], $run( ['Logo B', 'Logo A', 'Logo C'] ) );

        File::query()->forceDelete();
    }



    public function testDownloadedFilesAreOnlyRenamedIfAllowed(): void
    {
        $this->configure( ['cms.allow-internal' => true] );
        Http::fake( fn() => Http::response( 'data', 200, ['Content-Type' => 'image/png'] ) );

        $run = function( string $name, bool $rename ) {
            $command = new class( $name, $rename ) extends Commands {
                protected $signature = 'test:base-import';
                public string $fileId = '';

                public function __construct( private string $fileName, private bool $rename )
                {
                    parent::__construct();
                }

                public function handle(): void
                {
                    $this->editor = 'importer';
                    $this->createdFiles = Collection::make();
                    $this->fileId = $this->importFile( 'image/png', $this->fileName, 'http://127.0.0.1/rename/a.png', true, [], $this->rename );
                }
            };
            $command->setLaravel( app() );

            $this->assertSame( 0, $command->run( new ArrayInput( [] ), new BufferedOutput() ) );
            return File::findOrFail( $command->fileId )->name;
        };

        $this->assertSame( 'Logo A', $run( 'Logo A', true ) );
        // the name of downloaded files of previous imports is only used for new files
        $this->assertSame( 'Logo A', $run( 'Logo B', false ) );
        $this->assertSame( 'Logo C', $run( 'Logo C', true ) );

        File::query()->forceDelete();
    }



    /**
     * Returns a valid UUID which doesn't exist in the database.
     */
    protected function uuid( int $num ): string
    {
        return sprintf( '00000000-0000-7000-8000-%012d', $num );
    }
}
