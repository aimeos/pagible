<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Action;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Validation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Aimeos\Cms\Events\Bulk;
use Aimeos\Cms\Events\Change;
use Aimeos\Cms\Events\FilesRemoved;
use Aimeos\Cms\Events\Dropping;
use Aimeos\Cms\Events\PageInvalidated;
use Aimeos\Cms\Events\Pending;
use Aimeos\Cms\Events\Published;
use Aimeos\Cms\Events\Publishing;
use Aimeos\Cms\Events\Purged;
use Aimeos\Cms\Events\Purging;
use Aimeos\Cms\Events\Restoring;
use Aimeos\Cms\Events\Saved;
use Aimeos\Cms\Jobs\IndexModels;
use Aimeos\Cms\Jobs\InvalidatePages;
use Laravel\Scout\Jobs\RemoveFromSearch;
use Database\Seeders\TestSeeder;
use Aimeos\Cms\Exception;
use Aimeos\Cms\Database\PageViewSchema;
use Aimeos\Cms\Exceptions\ConflictException;
use Aimeos\Cms\Exceptions\InvalidInputException;
use Aimeos\Cms\Exceptions\PermissionException;
use Aimeos\Cms\Jobs\DeleteFilePaths;
use Aimeos\Cms\Jobs\PruneVersions;
use Aimeos\Cms\Invalidation;
use Aimeos\Cms\Publication;
use Aimeos\Cms\Resource\BulkResult;
use Aimeos\Cms\Resource\Support\PageRows;
use Aimeos\Cms\Facades\Elements;
use Aimeos\Cms\Facades\Files as FileResource;
use Aimeos\Cms\Facades\Pages;
use Aimeos\Cms\Facades\Variants;
use Aimeos\Cms\Scout;
use Aimeos\Cms\Tenancy;
use Aimeos\Cms\Utils;
use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\FileStorage;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\Version;


class ResourceTest extends CoreTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected $seeder = TestSeeder::class;


    protected function tearDown(): void
    {
        // the collection driver doesn't index, so queue tests use the cms driver
        config( ['scout.driver' => 'collection', 'scout.queue' => false, 'scout.soft_delete' => false] );

        parent::tearDown();
    }


    protected function setUp(): void
    {
        parent::setUp();

        $this->user = new \App\Models\User([
            'name' => 'Test editor',
            'email' => 'editor@testbench',
            'password' => 'secret',
            'cmsperms' => \Aimeos\Cms\Permission::all(),
        ]);
    }


    public function testFilePrunableSkipsReferencedFiles(): void
    {
        $data = ['mime' => 'image/png', 'path' => 'https://example.com/a.png', 'previews' => [], 'editor' => 'test'];
        $file = File::forceCreate( ['name' => 'a'] + $data );
        $file->versions()->forceCreate( ['data' => ['name' => 'a'], 'editor' => 'test'] );
        $file->delete();

        File::withTrashed()->whereKey( $file->id )->update( ['deleted_at' => now()->subDays( 31 )] );

        $this->assertContains( $file->id, $file->prunable()->withTrashed()->pluck( 'id' )->all() );

        File::forceCreate( ['name' => 'b'] + $data )->versions()
            ->forceCreate( ['data' => ['name' => 'a'], 'editor' => 'test'] )->files()->attach( $file->id );

        $this->assertNotContains( $file->id, $file->prunable()->withTrashed()->pluck( 'id' )->all() );
    }


    public function testFilePruneKeepsReferencedFilesOutsideTenant(): void
    {
        $data = ['mime' => 'image/png', 'path' => 'https://example.com/a.png', 'previews' => [], 'editor' => 'test'];
        $file = File::forceCreate( ['name' => 'a'] + $data );
        $file->versions()->forceCreate( ['data' => ['name' => 'a'], 'editor' => 'test'] );
        File::forceCreate( ['name' => 'b'] + $data )->versions()
            ->forceCreate( ['data' => ['name' => 'a'], 'editor' => 'test'] )->files()->attach( $file->id );
        $file->delete();

        File::withTrashed()->whereKey( $file->id )->update( ['deleted_at' => now()->subDays( 31 )] );

        // model:prune runs without the tenant context of the files
        $ids = \Aimeos\Cms\Tenancy::run( '', fn() => $file->prunable()->withTrashed()->pluck( 'id' )->all() );

        $this->assertNotContains( $file->id, $ids );
        $this->assertFalse( $file->prune() );
        $this->assertTrue( File::withTrashed()->whereKey( $file->id )->exists() );
    }


    public function testElementPruneDeletesVersions(): void
    {
        $element = Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Prune', 'data' => ['text' => 'Prune']], $this->user );
        Elements::drop( $element->id, $this->user );

        $this->travel( config( 'cms.prune', 30 ) + 1 )->days();
        $this->artisan( 'model:prune', ['--model' => [Element::class]] )->assertSuccessful();

        $this->assertFalse( Element::withTrashed()->whereKey( $element->id )->exists() );
        $this->assertEquals( 0, Version::withoutTenancy()->where( 'versionable_id', $element->id )->count() );
    }


    public function testPruneAnnouncesPurgedItems()
    {
        $page = Pages::add( ['lang' => 'en', 'name' => 'Page', 'title' => 'Page', 'path' => 'prune-page'], $this->user );
        $file = new File();
        $file->forceFill( ['name' => 'prune.jpg', 'mime' => 'image/jpeg', 'path' => 'https://example.com/prune.jpg', 'lang' => 'en'] );
        $file->setUniqueIds();
        $file->add( 'test' );
        $sub = Pages::add( ['lang' => 'en', 'name' => 'Sub', 'title' => 'Sub', 'path' => 'prune-sub'], $this->user, parent: $page->id );
        $other = Pages::add( ['lang' => 'en', 'name' => 'Other', 'title' => 'Other', 'path' => 'prune-other'], $this->user );
        Variants::add( $other->id, 'de', $this->user );
        $element = Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Prune', 'data' => ['text' => 'Prune']], $this->user );

        Pages::drop( $page->id, $this->user );
        Variants::drop( $other->id, 'de', $this->user );
        Elements::drop( $element->id, $this->user );
        FileResource::drop( $file->id, $this->user );

        $events = [];
        $tenant = Tenancy::value();
        $stop = Change::listen( 'purged', function( Change $change ) use ( &$events ) {
            $events[] = [$change->contentType, $change->id, $change->lang, $change->tenant];
        } );

        $this->travel( config( 'cms.prune', 30 ) + 1 )->days();

        // the scheduler runs without tenant
        Tenancy::run( '', fn() => $this->artisan( 'model:prune', ['--model' => [Page::class, PageVariant::class, Element::class, File::class]] )->assertSuccessful() );
        $stop();

        // subpages aren't announced like when purging pages
        $this->assertNull( PageView::withTrashed()->find( $sub->id ) );
        $this->assertEquals( [
            ['page', $page->id, null, $tenant],
            ['page', $other->id, 'de', $tenant],
            ['element', $element->id, null, $tenant],
            ['file', $file->id, null, $tenant],
        ], $events );
    }


    public function testPruneAnnouncesItemsTogether()
    {
        $ids = [];

        foreach( ['A', 'B', 'C'] as $name ) {
            $ids[] = (string) Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => $name, 'data' => ['text' => $name]], $this->user )->id;
        }

        Elements::dropMany( $ids, $this->user );
        $this->travel( config( 'cms.prune', 30 ) + 1 )->days();
        $failed = $ids[1];

        // items which can't be deleted are neither announced nor stop pruning the others
        Element::deleting( function( Element $element ) use ( &$failed ) {
            if( (string) $element->id === $failed ) {
                throw new \RuntimeException( 'Delete failed' );
            }
        } );

        $events = [];
        Event::listen( Bulk::class, function( Bulk $event ) use ( &$events ) {
            $events[] = [$event->contentType, collect( $event->ids )->sort()->values()->all(), $event->action, $event->tenant];
        } );

        Exceptions::fake();
        $this->assertEquals( 2, ( new Element() )->pruneAll() );
        Exceptions::assertReportedCount( 1 );
        $this->assertEquals( [['element', [$ids[0], $ids[2]], 'purged', Tenancy::value()]], $events );

        // the failed one is pruned by the next run
        $failed = null;
        $this->assertEquals( 1, ( new Element() )->pruneAll() );
        $this->assertEquals( ['element', [$ids[1]], 'purged', Tenancy::value()], $events[1] );
    }


    public function testPruneAnnouncesItemsInChunks()
    {
        $ids = [];

        for( $num = 0; $num <= Base::CHUNK; $num++ ) {
            $ids[] = (string) Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Element ' . $num, 'data' => ['text' => 'Text']], $this->user )->id;
        }

        Elements::dropMany( $ids, $this->user );
        $this->travel( config( 'cms.prune', 30 ) + 1 )->days();

        $events = [];
        Event::listen( Bulk::class, function( Bulk $event ) use ( &$events ) {
            $events[] = $event->ids;
        } );

        // the size of broadcast messages is limited
        $this->assertEquals( Base::CHUNK + 1, ( new Element() )->pruneAll() );
        $this->assertEquals( [Base::CHUNK, 1], array_map( count( ... ), $events ) );
        $this->assertEqualsCanonicalizing( $ids, array_merge( ...$events ) );
    }


    public function testPruneAnnouncesItemsIfSearchFails()
    {
        $page = Pages::add( ['lang' => 'en', 'name' => 'Page', 'title' => 'Page', 'path' => 'prune-search'], $this->user );
        $other = Pages::add( ['lang' => 'en', 'name' => 'Other', 'title' => 'Other', 'path' => 'prune-search-other'], $this->user );
        $element = Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Prune', 'data' => ['text' => 'Prune']], $this->user );
        Variants::add( $other->id, 'de', $this->user );

        Pages::drop( $page->id, $this->user );
        Variants::drop( $other->id, 'de', $this->user );
        Elements::drop( $element->id, $this->user );
        $this->travel( config( 'cms.prune', 30 ) + 1 )->days();

        $events = [];
        Event::listen( Bulk::class, function( Bulk $event ) use ( &$events ) {
            $events[] = [$event->contentType, $event->ids];
        } );

        // the items are deleted before the search index is updated
        config( ['scout.driver' => 'unavailable'] );
        Exceptions::fake();

        ( new Page() )->pruneAll();
        ( new PageVariant() )->pruneAll();
        ( new Element() )->pruneAll();

        Exceptions::assertReported( \InvalidArgumentException::class );
        $this->assertNull( Page::withTrashed()->find( $page->id ) );
        $this->assertNull( Element::withTrashed()->find( $element->id ) );
        $this->assertEquals( [['page', [$page->id]], ['page', [$other->id]], ['element', [$element->id]]], $events );
    }


    public function testPruneAnnouncesAllLanguagesIfListenerFails()
    {
        $page = Pages::add( ['lang' => 'en', 'name' => 'Page', 'title' => 'Page', 'path' => 'prune-langs'], $this->user );

        foreach( ['de', 'fr'] as $lang ) {
            Variants::add( $page->id, $lang, $this->user );
            Variants::drop( $page->id, $lang, $this->user );
        }

        $this->travel( config( 'cms.prune', 30 ) + 1 )->days();
        $langs = [];

        Event::listen( Bulk::class, function( Bulk $event ) use ( &$langs ) {
            $langs[] = current( $event->langs );

            if( count( $langs ) === 1 ) {
                throw new \RuntimeException( 'Listener failed' );
            }
        } );

        Exceptions::fake();
        $this->assertEquals( 2, ( new PageVariant() )->pruneAll() );
        Exceptions::assertReported( \RuntimeException::class );
        $this->assertEqualsCanonicalizing( ['de', 'fr'], $langs );
    }


    public function testDropManyKeepsTimeOfTrashedItems()
    {
        $add = fn( string $name ) => (string) Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => $name, 'data' => ['text' => $name]], $this->user )->id;
        [$old, $new] = [$add( 'Old' ), $add( 'New' )];

        $this->travelTo( now()->startOfSecond() );
        $first = now();
        Elements::drop( $old, $this->user );
        $this->travel( 20 )->days();

        // returned but not changed
        $items = Elements::dropMany( [$old, $new], $this->user )->keyBy( 'id' );

        $this->assertEquals( [$first, now()], [$items[$old]->deleted_at, $items[$new]->deleted_at] );
        $this->assertEquals( $first, Element::withTrashed()->findOrFail( $old )->deleted_at );
        $this->assertEquals( now(), Element::withTrashed()->findOrFail( $new )->deleted_at );

        // both are pruned after their own time
        $this->travel( 11 )->days();
        $this->assertEquals( 1, ( new Element() )->pruneAll() );
        $this->assertNull( Element::withTrashed()->find( $old ) );
    }


    public function testPruneDisabled(): void
    {
        $element = Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Keep', 'data' => ['text' => 'Keep']], $this->user );
        Elements::drop( $element->id, $this->user );

        $this->travel( 1000 )->days();
        config( ['cms.prune' => false] );

        try {
            $this->artisan( 'model:prune', ['--model' => [Element::class]] )->assertSuccessful();
        } finally {
            config( ['cms.prune' => 30] );
        }

        $this->assertTrue( Element::withTrashed()->whereKey( $element->id )->exists() );
    }


    public function testSavePageKeepsFilesWhenSectionOmitted()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $page = $this->page( [['type' => 'image', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]]] );

        $this->assertContains( $file->id, $page->latest->files()->pluck( 'cms_files.id' )->all() );

        // change only the title; content/files are not sent
        $page = Pages::save( $page->id, ['title' => 'Renamed'], $this->user );

        $this->assertContains( $file->id, $page->latest->files()->pluck( 'cms_files.id' )->all() );
    }


    public function testSavePageKeepsExistingFilesWithoutFileView()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $page = $this->page( [['type' => 'image', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]]] );
        $user = new \App\Models\User( [
            'name' => 'Restricted page editor',
            'cmsperms' => ['page:view', 'page:save'],
        ] );

        $page = Pages::save( $page->id, ['title' => 'Renamed'], $user );

        $this->assertContains( $file->id, $page->latest->files()->pluck( 'cms_files.id' )->all() );
    }


    public function testSavePageRejectsFileReferencesWithoutFileView()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $page = $this->page( [['type' => 'heading', 'data' => ['title' => 'No image']]] );
        $user = new \App\Models\User( [
            'name' => 'Restricted page editor',
            'cmsperms' => ['page:view', 'page:save'],
        ] );

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Insufficient permissions' );

        Pages::save( $page->id, [
            'content' => [['type' => 'image', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]]],
        ], $user );
    }


    public function testSavePageOnlyChecksNewReferences()
    {
        [$file, $other] = File::where( 'mime', 'like', 'image/%' )->limit( 2 )->get()->all();
        $element = Element::firstOrFail();
        $shared = Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Other', 'data' => ['text' => 'Other']], $this->user );
        $user = new \App\Models\User( [
            'name' => 'Restricted page editor',
            'cmsperms' => ['page:view', 'page:save'],
        ] );

        $image = fn( File $file ) => ['type' => 'image', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]];
        $ref = fn( Element $element ) => ['type' => 'reference', 'refid' => $element->id, 'group' => 'main'];
        $heading = ['type' => 'heading', 'data' => ['title' => 'Changed']];

        $page = $this->page( [$image( $file ), $ref( $element )] );
        $page = Pages::save( $page->id, ['content' => [$heading, $ref( $element ), $image( $file )]], $user, $page->latest_id );

        $this->assertSame( 'Changed', $page->latest->aux->content[0]->data->title );
        $this->assertSame( [$file->id], $page->latest->files()->pluck( 'cms_files.id' )->all() );
        $this->assertSame( [$element->id], $page->latest->elements()->pluck( 'cms_elements.id' )->all() );

        foreach( [$image( $other ), $ref( $shared )] as $entry )
        {
            $content = [$image( $file ), $ref( $element ), $entry];
            $this->assertThrows( fn() => Pages::save( $page->id, ['content' => $content], $user ), PermissionException::class );
        }

        // the "refid" of other elements isn't a reference
        $entry = ['id' => 'other', 'type' => 'heading', 'data' => ['title' => 'Other'], 'refid' => $shared->id, 'group' => 'main'];
        $page = Pages::save( $page->id, ['content' => [$image( $file ), $ref( $element ), $entry]], $user );
        $this->assertSame( [$element->id], $page->latest->elements()->pluck( 'cms_elements.id' )->all() );
        $this->assertThrows( fn() => Pages::save( $page->id, ['content' => [$ref( $shared )]], $user ), PermissionException::class );

        // removed references are new ones afterwards
        $page = Pages::save( $page->id, ['content' => [$heading]], $user );
        $this->assertThrows( fn() => Pages::save( $page->id, ['content' => [$image( $file )]], $user ), PermissionException::class );
        $this->assertThrows( fn() => Pages::save( $page->id, ['content' => [$ref( $element )]], $user ), PermissionException::class );
    }


    public function testSavePageKeepsRemovedReferencesRemoved()
    {
        $file = File::where( 'mime', 'like', 'image/%' )->firstOrFail();
        $user = new \App\Models\User( ['name' => 'Restricted page editor', 'cmsperms' => ['page:view', 'page:save']] );
        $heading = fn( string $title ) => ['id' => 'a', 'type' => 'heading', 'group' => 'main', 'data' => ['title' => $title]];
        $image = ['id' => 'b', 'type' => 'image', 'group' => 'main', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]];

        $page = $this->page( [$heading( 'Old' ), $image] );
        $latestId = $page->latest_id;

        // another editor removes the image before the page is saved
        Pages::save( $page->id, ['content' => [$heading( 'Old' )]], $this->user, $latestId );
        $page = Pages::save( $page->id, ['content' => [$heading( 'New' ), $image]], $user, $latestId );

        $this->assertSame( ['a'], array_column( (array) $page->latest->aux->content, 'id' ) );
        $this->assertSame( 'New', $page->latest->aux->content[0]->data->title );
        $this->assertSame( 0, $page->latest->files()->count() );

        // the removal is reported, so the block is removed from the open editor too
        $this->assertSame( ['b'], array_keys( $page->changed['content'] ) );
        $this->assertNull( $page->changed['content']['b']['current'] );
    }


    public function testSavePageKeepsFilesOnlyListed()
    {
        [$file, $other] = File::where( 'mime', 'like', 'image/%' )->limit( 2 )->get()->all();
        $element = Element::firstOrFail();
        $page = $this->page( [] );

        // imported articles can have a preview file which isn't part of their data, the lists of references aren't used
        $aux = (array) $page->latest->aux;
        $aux['content'] = [
            ['id' => 'a', 'type' => 'article', 'group' => 'main', 'data' => ['text' => 'Intro'], 'files' => [$file->id]],
            ['id' => 'b', 'type' => 'reference', 'group' => 'main', 'refid' => $element->id, 'files' => [$other->id]],
        ];
        PageRows::addVersion( $page, (array) $page->latest->data, $aux, 'import', ['files' => [$file->id], 'elements' => [$element->id]] );

        $meta = ['meta-tags' => ['type' => 'meta-tags', 'data' => ['description' => 'Changed']]];
        $page = Pages::save( $page->id, ['meta' => $meta], $this->user );

        $this->assertSame( [$file->id], $page->latest->files()->pluck( 'cms_files.id' )->all() );
    }


    public function testSaveElementOnlyChecksNewReferences()
    {
        [$file, $other] = File::where( 'mime', 'like', 'image/%' )->limit( 2 )->get()->all();
        $data = fn( File $file, string $text ) => ['file' => ['id' => $file->id, 'type' => 'file'], 'text' => $text];
        $user = new \App\Models\User( [
            'name' => 'Restricted element editor',
            'cmsperms' => ['element:view', 'element:save'],
        ] );

        $element = Elements::add( [
            'lang' => 'en', 'type' => 'image-text', 'name' => 'Shared image', 'data' => $data( $file, 'Text' ),
        ], $this->user );
        $element = Elements::save( $element->id, ['data' => $data( $file, 'Changed' )], $user, $element->latest_id );

        $this->assertSame( 'Changed', $element->latest->data->data->text );
        $this->assertSame( [$file->id], $element->latest->files()->pluck( 'cms_files.id' )->all() );

        $this->assertThrows( fn() => Elements::save( $element->id, ['data' => $data( $other, 'Other' )], $user ), PermissionException::class );

        // removed files are new ones afterwards
        $element = Elements::save( $element->id, ['data' => ['text' => 'No file']], $user );
        $this->assertThrows( fn() => Elements::save( $element->id, ['data' => $data( $file, 'Restored' )], $user ), PermissionException::class );
    }


    public function testSavePageMergesFromStaleVersion()
    {
        $page = $this->page( [] );
        $base = $page->latest_id;

        Pages::save( $page->id, ['title' => 'Changed elsewhere'], $this->user );
        $page = Pages::save( $page->id, ['name' => 'My change'], $this->user, $base );

        $this->assertSame( 'Changed elsewhere', $page->latest->data->title );
        $this->assertSame( 'My change', $page->latest->data->name );
    }


    public function testSavePageMergesFilesFromStaleVersion()
    {
        $data = ['mime' => 'image/jpeg', 'path' => 'cms/a.jpg', 'editor' => 'test'];
        [$a, $b, $c] = array_map( fn( $name ) => File::forceCreate( ['name' => $name] + $data )->id, ['a', 'b', 'c'] );
        $content = fn( string ...$ids ) => ['content' => [['id' => 'photos', 'type' => 'slideshow', 'group' => 'main', 'data' => [
            'title' => 'Photos', 'files' => array_map( fn( $id ) => ['id' => $id, 'type' => 'file'], $ids )
        ]]]];

        $page = $this->page( [] );
        $base = Pages::save( $page->id, $content( $a ), $this->user )->latest_id;

        // both editors added a photo
        Pages::save( $page->id, $content( $a, $b ), $this->user, $base );
        $page = Pages::save( $page->id, $content( $a, $c ), $this->user, $base );

        $this->assertSame( [$a, $b, $c], array_column( $page->latest->aux->content[0]->data->files, 'id' ) );
        $this->assertSame( [$a, $b, $c], $page->latest->aux->content[0]->files );
        $this->assertEqualsCanonicalizing( [$a, $b, $c], $page->latest->files()->pluck( 'cms_files.id' )->all() );

        // one editor removed a photo while the other one moved them
        $base = $page->latest_id;
        Pages::save( $page->id, $content( $b, $c ), $this->user, $base );
        $page = Pages::save( $page->id, $content( $c, $b, $a ), $this->user, $base );

        $this->assertSame( [$c, $b], $page->latest->aux->content[0]->files );
        $this->assertEqualsCanonicalizing( [$b, $c], $page->latest->files()->pluck( 'cms_files.id' )->all() );
    }


    public function testSaveElementSanitizesDataForType()
    {
        $text = '<p>A<unknown>B</unknown></p>';
        $add = fn() => Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Type', 'data' => ['text' => $text]], $this->user );

        // only the type is changed
        $element = $add();
        $element = Elements::save( $element->id, ['type' => 'html'], $this->user );
        $this->assertSame( '<p>AB</p>', $element->latest->data->data->text );

        // type changed by the other editor
        $element = $add();
        $base = $element->latest_id;
        Elements::save( $element->id, ['type' => 'html', 'data' => ['text' => $text]], $this->user, $base );
        $element = Elements::save( $element->id, ['type' => 'text', 'data' => ['text' => $text . '!']], $this->user, $base );
        $this->assertSame( 'html', $element->latest->data->type );
        $this->assertSame( '<p>AB</p>!', $element->latest->data->data->text );

        // only the data is changed while the new type isn't published yet
        $element = $add();
        Elements::save( $element->id, ['type' => 'html'], $this->user );
        $element = Elements::save( $element->id, ['data' => ['text' => $text]], $this->user );
        $this->assertSame( 'html', $element->latest->data->type );
        $this->assertSame( '<p>AB</p>', $element->latest->data->data->text );
    }


    public function testSaveElementKeepsDataStructure()
    {
        // no defaults of the published type are added
        $element = Elements::add( ['lang' => 'en', 'type' => 'toc', 'name' => 'Type', 'data' => ['title' => 'A']], $this->user );
        Elements::save( $element->id, ['type' => 'text', 'data' => ['text' => 'A']], $this->user );
        $element = Elements::save( $element->id, ['data' => ['text' => 'B']], $this->user );
        $this->assertSame( ['text' => 'B'], (array) $element->latest->data->data );

        // missing data is stored as empty data
        $element = Elements::save( $element->id, ['data' => null], $this->user );
        $this->assertSame( [], (array) $element->latest->data->data );
        $this->assertNotNull( $element->latest->data->data );
    }


    public function testSaveElementKeepsOtherChanges()
    {
        $text = '<p>A<unknown>B</unknown></p>';
        $element = Elements::add( ['lang' => 'en', 'type' => 'html', 'name' => 'Old', 'data' => ['text' => $text]], $this->user );
        $base = $element->latest_id;

        // the unchanged text is sent again including the markup which has been removed
        Elements::save( $element->id, ['data' => ['text' => '<p>Other</p>']], $this->user, $base );
        $element = Elements::save( $element->id, ['name' => 'New', 'data' => ['text' => $text]], $this->user, $base );

        $this->assertSame( 'New', $element->latest->data->name );
        $this->assertSame( '<p>Other</p>', $element->latest->data->data->text );
        $this->assertStringNotContainsString( '<unknown>', (string) json_encode( $element->changed ) );

        // the other editor changed the type too
        $element = Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Old', 'data' => ['text' => $text]], $this->user );
        $base = $element->latest_id;

        Elements::save( $element->id, ['type' => 'html', 'data' => ['text' => '<p>Other</p>']], $this->user, $base );
        $element = Elements::save( $element->id, ['name' => 'New', 'data' => ['text' => $text]], $this->user, $base );

        $this->assertSame( 'New', $element->latest->data->name );
        $this->assertSame( 'html', $element->latest->data->type );
        $this->assertSame( '<p>Other</p>', $element->latest->data->data->text );
    }


    public function testSaveElementTypeWithTrashedFile()
    {
        $file = File::forceCreate( ['name' => 'a', 'mime' => 'image/jpeg', 'path' => 'cms/a.jpg', 'editor' => 'test'] );
        $data = ['file' => ['id' => $file->id, 'type' => 'file']];
        $element = Elements::add( ['lang' => 'en', 'type' => 'image', 'name' => 'Image', 'data' => $data], $this->user );
        $file->delete();

        $element = Elements::save( $element->id, ['type' => 'image-text'], $this->user );

        $this->assertSame( 'image-text', $element->latest->data->type );
        $this->assertSame( $file->id, $element->latest->data->data->file->id );
    }


    public function testSaveElementUnknownType()
    {
        $element = Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Type', 'data' => ['text' => 'A']], $this->user );

        $this->expectException( InvalidInputException::class );
        Elements::save( $element->id, ['type' => 'unknown'], $this->user );
    }


    public function testSavePageNormalizesMergedDataForType()
    {
        $content = fn( string $type, string $text ) => ['content' => [['id' => 'a', 'type' => $type, 'group' => 'main', 'data' => ['text' => $text]]]];

        $page = $this->page( [] );
        $base = Pages::save( $page->id, $content( 'text', 'A' ), $this->user )->latest_id;

        Pages::save( $page->id, $content( 'html', 'A' ), $this->user, $base );
        $page = Pages::save( $page->id, $content( 'text', '<p>A<unknown>B</unknown></p>' ), $this->user, $base );

        $this->assertSame( 'html', $page->latest->aux->content[0]->type );
        $this->assertSame( '<p>AB</p>', $page->latest->aux->content[0]->data->text );
    }


    public function testSavePageMergesRemovedMetaFromStaleVersion()
    {
        $meta = ['meta' => ['meta-tags' => ['type' => 'meta-tags', 'data' => ['description' => 'Text']]]];

        $page = $this->page( [] );
        $base = Pages::save( $page->id, $meta, $this->user )->latest_id;

        // the other editor removed the entry
        Pages::save( $page->id, ['meta' => []], $this->user, $base );
        $page = Pages::save( $page->id, ['title' => 'New'] + $meta, $this->user, $base );

        $this->assertSame( [], (array) $page->latest->aux->meta );
        $this->assertSame( 'New', $page->latest->data->title );
    }


    public function testSavePageKeepsUnsentFieldsFromStaleVersion()
    {
        $page = $this->page( [] );
        $base = $page->latest_id;
        $data = (array) $page->latest->data;

        // the other save leaves the data unchanged
        Pages::save( $page->id, ['content' => []], $this->user );
        $page = Pages::save( $page->id, ['title' => 'My change'], $this->user, $base );

        $this->assertSame( 'My change', $page->latest->data->title );
        $this->assertSame( $data['name'], $page->latest->data->name );
        $this->assertSame( $data['path'], $page->latest->data->path );
    }


    public function testSaveElementKeepsUnsentFieldsFromStaleVersion()
    {
        $element = Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Stale', 'data' => ['text' => 'Kept']], $this->user );
        $base = $element->latest_id;

        // the other save leaves the data unchanged
        Elements::save( $element->id, ['name' => 'Stale'], $this->user );
        $element = Elements::save( $element->id, ['name' => 'My change'], $this->user, $base );

        $this->assertSame( 'My change', $element->latest->data->name );
        $this->assertSame( 'text', $element->latest->data->type );
        $this->assertEquals( 'Kept', $element->latest->data->data->text ?? null );
    }


    public function testSaveElementClearsLanguage()
    {
        $element = Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Neutral', 'data' => ['text' => 'Text']], $this->user );
        $element = Elements::save( $element->id, ['lang' => null], $this->user );

        $this->assertNull( $element->latest->lang );

        $element->publish( $element->latest );

        $this->assertNull( Element::findOrFail( $element->id )->lang );
    }


    public function testSavePageDetachesRemovedReference()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $page = $this->page( [['type' => 'image', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]]] );

        $page = Pages::save( $page->id, [
            'content' => [['type' => 'heading', 'data' => ['title' => 'No image any more']]],
        ], $this->user );

        $this->assertNotContains( $file->id, $page->latest->files()->pluck( 'cms_files.id' )->all() );
    }


    public function testSavePageCollectsNestedAndMetaFiles()
    {
        $jpeg = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $tiff = File::where( 'mime', 'image/tiff' )->firstOrFail();

        $page = Pages::add( [
            'lang' => 'en', 'name' => 'Nested', 'title' => 'Nested', 'path' => 'nested-test',
            'content' => [['type' => 'hero', 'data' => ['background' => ['id' => $jpeg->id, 'type' => 'file']]]],
            'meta' => ['social-media' => [
                'type' => 'social-media',
                'data' => ['file' => ['id' => $tiff->id, 'type' => 'file']],
                'files' => [$tiff->id],
            ]],
        ], $this->user, parent: $this->root()->id );

        $ids = $page->latest->files()->pluck( 'cms_files.id' )->all();

        $this->assertContains( $jpeg->id, $ids );  // nested hero.background
        $this->assertContains( $tiff->id, $ids );  // meta social-media.file
        $this->assertEquals( 'social-media', $page->latest->aux->meta->{'social-media'}->type );
        $this->assertEquals( [$tiff->id], $page->latest->aux->meta->{'social-media'}->files );
        $this->assertObjectNotHasProperty( 'id', $page->latest->aux->meta->{'social-media'} );
        $this->assertObjectNotHasProperty( 'group', $page->latest->aux->meta->{'social-media'} );
    }


    public function testAddPageInheritsParentValues()
    {
        $root = $this->root();
        Pages::save( $root->id, ['theme' => 'paper', 'type' => 'blog'], $this->user );

        $page = Pages::add( ['name' => 'Child', 'title' => 'Child', 'path' => 'child-' . Utils::uid(), 'type' => 'docs'], $this->user, parent: $root->id );
        $data = $page->latest->data;

        $this->assertSame( 'mydomain.tld', $data->domain );
        $this->assertSame( 'paper', $data->theme );
        $this->assertSame( 'docs', $data->type );
    }


    public function testAddPageDefaults()
    {
        $parent = Pages::add( [
            'lang' => 'en', 'name' => 'Parent', 'title' => 'Parent', 'path' => 'parent-defaults',
            'domain' => 'example.com', 'theme' => 'cms', 'type' => 'blog',
        ], $this->user, parent: $this->root()->id );

        $page = Pages::add( ['lang' => 'en', 'name' => 'Child', 'title' => 'Child Page Title'], $this->user, parent: $parent->id );
        $sibling = Pages::add( ['lang' => 'en', 'name' => 'Sibling', 'title' => 'Sibling', 'path' => 'own', 'theme' => 'other'], $this->user, ref: $page->id );

        $this->assertEquals( 'child-page-title', $page->latest->data->path );
        $this->assertEquals( 'example.com', $page->latest->data->domain );
        $this->assertEquals( 'cms', $page->latest->data->theme );
        $this->assertEquals( 'blog', $page->latest->data->type );

        $this->assertEquals( 'own', $sibling->latest->data->path );
        $this->assertEquals( 'other', $sibling->latest->data->theme );
        $this->assertEquals( 'blog', $sibling->latest->data->type );
    }


    public function testAddPageLoadsParentOnce()
    {
        $parent = Pages::add( [
            'lang' => 'en', 'name' => 'Parent', 'title' => 'Parent', 'path' => 'parent-once',
            'domain' => 'example.com', 'theme' => 'cms', 'type' => 'blog',
        ], $this->user, parent: $this->root()->id );

        $queries = [];
        DB::listen( function( $query ) use ( &$queries ) {
            $queries[] = $query->sql;
        } );

        Pages::add( ['lang' => 'en', 'name' => 'Child', 'title' => 'Child once'], $this->user, parent: $parent->id );
        // identifiers are quoted differently and SQL Server uses "top 1" instead of "limit 1"
        $versions = array_filter( $queries, fn( $sql ) => (bool) preg_match( '/^select (top 1 )?data from cms_versions/', (string) preg_replace( '/[`"\[\]]/', '', $sql ) ) );

        $this->assertCount( 1, $versions );

        $queries = [];
        $user = new \App\Models\User( ['name' => 'No add', 'email' => 'noadd@testbench', 'cmsperms' => ['page:view']] );

        $this->assertThrows( fn() => Pages::add( ['name' => 'Denied'], $user, parent: $parent->id ), PermissionException::class );
        $this->assertSame( [], $queries );
    }


    public function testAddPageSections()
    {
        $page = Pages::add( [
            'lang' => 'en', 'name' => 'Sections', 'title' => 'Sections', 'path' => 'sections',
            'content' => [['type' => 'text', 'data' => ['text' => 'Test']]],
        ], $this->user, parent: $this->root()->id, sections: true );

        $content = $page->latest->aux->content;

        $this->assertCount( 1, $content );
        $this->assertEquals( 'main', $content[0]->group );
        $this->assertNotEmpty( $content[0]->id );
    }


    public function testAddPageRejectsCompactMeta()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'expected type and data' );

        Pages::add( [
            'lang' => 'en', 'name' => 'Invalid', 'title' => 'Invalid', 'path' => 'invalid-meta',
            'meta' => ['meta-tags' => ['description' => 'Invalid']],
        ], $this->user, parent: $this->root()->id );
    }


    public function testSavePageAttachesReferencedElement()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $page = Pages::add( [
            'lang' => 'en', 'name' => 'Ref', 'title' => 'Ref', 'path' => 'ref-test',
            'content' => [['type' => 'reference', 'refid' => $element->id, 'group' => 'main']],
        ], $this->user, parent: $this->root()->id );

        $this->assertContains( $element->id, $page->latest->elements()->pluck( 'cms_elements.id' )->all() );
    }


    public function testAddPageRejectsElementReferencesWithoutElementView()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $user = new \App\Models\User( [
            'name' => 'Restricted page editor',
            'cmsperms' => ['page:add'],
        ] );

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Insufficient permissions' );

        Pages::add( [
            'lang' => 'en', 'name' => 'Ref', 'title' => 'Ref', 'path' => 'restricted-ref-test',
            'content' => [['type' => 'reference', 'refid' => $element->id, 'group' => 'main']],
        ], $user, parent: $this->root()->id );
    }


    public function testSavePageThrowsOnUnavailableFile()
    {
        $page = $this->page( [['type' => 'heading', 'data' => ['title' => 'Hi']]] );

        $this->expectException( Exception::class );

        Pages::save( $page->id, [
            'content' => [['type' => 'image', 'data' => ['file' => ['id' => \Illuminate\Support\Str::uuid7()->toString(), 'type' => 'file']]]],
        ], $this->user );
    }


    public function testAddPageThrowsOnUnavailableElement()
    {
        $this->expectException( Exception::class );

        Pages::add( [
            'lang' => 'en', 'name' => 'Bad', 'title' => 'Bad', 'path' => 'bad-test',
            'content' => [['type' => 'reference', 'refid' => \Illuminate\Support\Str::uuid7()->toString(), 'group' => 'main']],
        ], $this->user, parent: $this->root()->id );
    }


    public function testSaveElementKeepsFilesWhenDataOmitted()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'image', 'name' => 'Shared image',
            'data' => ['file' => ['id' => $file->id, 'type' => 'file']],
        ], $this->user );

        $this->assertContains( $file->id, $element->latest->files()->pluck( 'cms_files.id' )->all() );

        // change only the name; data/files are not sent
        $element = Elements::save( $element->id, ['name' => 'Renamed'], $this->user );

        $this->assertContains( $file->id, $element->latest->files()->pluck( 'cms_files.id' )->all() );
    }


    public function testSaveElementKeepsExistingFilesWithoutFileView()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'image', 'name' => 'Shared image',
            'data' => ['file' => ['id' => $file->id, 'type' => 'file']],
        ], $this->user );
        $user = new \App\Models\User( [
            'name' => 'Restricted element editor',
            'cmsperms' => ['element:view', 'element:save'],
        ] );

        $element = Elements::save( $element->id, ['name' => 'Renamed'], $user );

        $this->assertContains( $file->id, $element->latest->files()->pluck( 'cms_files.id' )->all() );
    }


    public function testSaveElementRejectsFileReferencesWithoutFileView()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'image', 'name' => 'Shared image',
            'data' => [],
        ], $this->user );
        $user = new \App\Models\User( [
            'name' => 'Restricted element editor',
            'cmsperms' => ['element:view', 'element:save'],
        ] );

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Insufficient permissions' );

        Elements::save( $element->id, [
            'data' => ['file' => ['id' => $file->id, 'type' => 'file']],
        ], $user );
    }


    public function testAddElementRejectsFileReferencesWithoutFileView()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $user = new \App\Models\User( [
            'name' => 'Restricted element editor',
            'cmsperms' => ['element:add'],
        ] );

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Insufficient permissions' );

        Elements::add( [
            'lang' => 'en', 'type' => 'image', 'name' => 'Shared image',
            'data' => ['file' => ['id' => $file->id, 'type' => 'file']],
        ], $user );
    }


    public function testSaveFileRejectsCrossTenantPath()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $this->expectException( Exception::class );

        FileResource::save( $file->id, ['path' => 'cms/test/../other/secret.jpg'], $this->user );
    }


    public function testSaveFileRejectsCrossTenantPreview()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $this->expectException( Exception::class );

        FileResource::save( $file->id, ['previews' => ['cms/test/../other/secret.jpg']], $this->user );
    }


    public function testSaveFileCleansPreparedUploadAfterTransactionFailure()
    {
        config( ['cms.disks.public.name' => 'failed-save'] );
        Storage::fake( 'failed-save' );
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        Event::listen( 'eloquent.creating: ' . Version::class, function() {
            throw new \RuntimeException( 'Forced version failure' );
        } );

        try {
            FileResource::save( $file->id, ['name' => 'Failed'], $this->user, upload:
                UploadedFile::fake()->createWithContent( 'replacement.pdf', '%PDF-1.4 replacement' ) );
            $this->fail( 'Expected the version write to fail' );
        } catch( \RuntimeException $e ) {
            $this->assertSame( 'Forced version failure', $e->getMessage() );
        }

        $this->assertSame( [], Storage::disk( 'failed-save' )->allFiles() );
    }


    public function testSaveFileKeepsBorrowedPathAfterTransactionFailure()
    {
        config( ['cms.disks.public.name' => 'failed-borrowed-save'] );
        Storage::fake( 'failed-borrowed-save' );
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $path = $file->dir() . '/borrowed.pdf';
        Storage::disk( 'failed-borrowed-save' )->put( $path, '%PDF-1.4 borrowed' );

        Event::listen( 'eloquent.creating: ' . Version::class, function() {
            throw new \RuntimeException( 'Forced version failure' );
        } );

        try {
            FileResource::save( $file->id, ['path' => $path], $this->user );
            $this->fail( 'Expected the version write to fail' );
        } catch( \RuntimeException $e ) {
            $this->assertSame( 'Forced version failure', $e->getMessage() );
        }

        $this->assertSame( '%PDF-1.4 borrowed', Storage::disk( 'failed-borrowed-save' )->get( $path ) );
    }


    public function testSaveFileLoadsMetadataOnce()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        // settings are cached and not loaded by each request
        \Aimeos\Cms\Settings::get( 'cms.navdepth' );
        $this->expectsDatabaseQueryCount( 5 );

        $file = FileResource::save( $file->id, ['name' => 'Metadata only'], $this->user );

        $this->assertSame( 'Metadata only', $file->latest?->data->name );
    }


    public function testSaveFileMeta()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $file = FileResource::save( $file->id, ['meta' => ['focus' => [30, 60]]], $this->user );

        $this->assertSame( [30, 60], $file->latest?->data->meta->focus );
        $this->assertNull( File::findOrFail( $file->id )->meta->focus ?? null );

        FileResource::publish( $file->id, $this->user );
        $this->assertSame( [30, 60], File::findOrFail( $file->id )->meta->focus );

        $file = FileResource::save( $file->id, ['name' => 'Keeps meta'], $this->user );
        $this->assertSame( [30, 60], $file->latest?->data->meta->focus );

        $file = FileResource::save( $file->id, ['meta' => ['focus' => null]], $this->user );
        $this->assertEquals( new \stdClass(), $file->latest?->data->meta );

        FileResource::publish( $file->id, $this->user );
        $this->assertEquals( new \stdClass(), File::findOrFail( $file->id )->meta );
    }


    #[\PHPUnit\Framework\Attributes\TestWith( ['description'] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ['transcription'] )]
    public function testFileTextsInvalid( string $key )
    {
        Storage::fake( 'public' );

        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $input = [$key => ['en' => ['nested']]];
        $count = File::count();

        foreach( [
            fn() => FileResource::add( UploadedFile::fake()->image( 'photo.jpg' ), $input, $this->user ),
            fn() => FileResource::save( $file->id, $input, $this->user ),
            fn() => FileResource::bulk( [$file->id], $input, $this->user ),
        ] as $fcn ) {
            $this->assertThrows( $fcn, \Aimeos\Cms\Exceptions\InvalidInputException::class );
        }

        // rejected before the file is fetched, which would fail for the local address
        $this->assertThrows( fn() => FileResource::add( 'http://127.0.0.1/photo.jpg', $input, $this->user ),
            \Aimeos\Cms\Exceptions\InvalidInputException::class, $key . '.en' );

        $this->assertSame( [], Storage::disk( 'public' )->allFiles() );
        $this->assertSame( $count, File::count() );
        $this->assertSame( $file->latest_id, File::findOrFail( $file->id )->latest_id );
    }


    public function testSaveFileKeepsInvalidStored()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $texts = ['en' => str_repeat( 'a', 10001 ), 'english' => 'Old', 'de' => ['nested' => 'x'], 0 => 'List'];

        $file->latest->forceFill( [
            'data' => ['lang' => 'en_US'] + (array) $file->latest->data,
            'aux' => ['description' => $texts],
        ] )->saveQuietly();

        // editors send back all stored values
        $file = FileResource::save( $file->id, ['name' => 'Renamed', 'lang' => 'en_US', 'description' => $texts], $this->user );
        $this->assertSame( 'Renamed', $file->latest->data->name );

        // removing and correcting them is possible too
        $file = FileResource::save( $file->id, ['description' => ['en' => 'Short'] + $texts], $this->user );
        $this->assertSame( 'Short', $file->latest->aux->description->en );

        $latestId = $file->latest_id;

        foreach( [
            ['lang' => 'de_DE'],
            ['description' => ['english' => 'New'] + $texts],
            ['description' => ['de' => ['nested' => 'y']] + $texts],
            ['description' => ['fr' => str_repeat( 'a', 10001 )] + $texts],
        ] as $input ) {
            $this->assertThrows( fn() => FileResource::save( $file->id, $input, $this->user ), \Aimeos\Cms\Exceptions\InvalidInputException::class );
        }

        $this->assertSame( $latestId, File::findOrFail( $file->id )->latest_id );
    }


    public function testSaveFileKeepsInvalidBase()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $texts = ['en' => 'Photo', 'english' => 'Old'];

        $file->latest->forceFill( [
            'data' => ['lang' => 'en_US'] + (array) $file->latest->data,
            'aux' => ['description' => $texts],
        ] )->saveQuietly();
        $baseId = $file->latest_id;

        // corrected by another editor in the meantime
        FileResource::save( $file->id, ['lang' => 'en', 'description' => ['en' => 'Photo']], $this->user, $baseId );
        $file = FileResource::save( $file->id, ['name' => 'Renamed', 'lang' => 'en_US', 'description' => $texts], $this->user, $baseId );

        $this->assertSame( 'Renamed', $file->latest->data->name );
        $this->assertSame( 'en', $file->latest->data->lang );
        $this->assertSame( ['en' => 'Photo'], array_filter( (array) $file->latest->aux->description ) );

        // the corrected values are rejected without the version the editor started from
        $this->assertThrows( fn() => FileResource::save( $file->id, ['lang' => 'en_US'], $this->user ),
            \Aimeos\Cms\Exceptions\InvalidInputException::class );
    }


    public function testSaveElementKeepsInvalidStored()
    {
        $element = Element::firstOrFail();
        $element->latest->forceFill( ['data' => ['lang' => 'en_US'] + (array) $element->latest->data] )->saveQuietly();

        $element = Elements::save( $element->id, ['name' => 'Renamed', 'lang' => 'en_US'], $this->user );
        $this->assertSame( 'Renamed', $element->latest->data->name );

        $this->assertThrows( fn() => Elements::save( $element->id, ['lang' => 'de_DE'], $this->user ),
            \Aimeos\Cms\Exceptions\InvalidInputException::class );
    }


    public function testAddFileMeta()
    {
        $file = FileResource::add( UploadedFile::fake()->image( 'focus.jpg' ), ['meta' => ['focus' => [10, 90]]], $this->user );

        $this->assertSame( [10, 90], $file->meta->focus );
        $this->assertSame( [10, 90], $file->latest?->data->meta->focus );
    }


    public function testAddFileSize()
    {
        $size = (object) ['size' => [2400, 1200]];
        $image = fn() => UploadedFile::fake()->image( 'large.jpg', 2400, 1200 );
        $preview = UploadedFile::fake()->image( 'poster.jpg', 300, 200 );
        $input = ['meta' => ['size' => [1, 1]]];

        // the size of the image itself, not of its previews or passed by the client
        $file = FileResource::add( $image(), $input, $this->user );
        $this->assertEquals( $size, $file->meta );
        $this->assertEquals( $size, $file->latest?->data->meta );

        $file = FileResource::add( $image(), [], $this->user, null, $preview );
        $this->assertEquals( $size, $file->meta );

        $file = FileResource::add( UploadedFile::fake()->createWithContent( 'document.pdf', '%PDF-1.4 document' ), [], $this->user, null, $preview );
        $this->assertEquals( new \stdClass(), $file->meta );
    }


    public function testAddFileSizeMemory()
    {
        // PHP searches files of unknown types line by line for a text based image format
        $upload = UploadedFile::fake()->createWithContent( 'document.pdf', '%PDF-1.4' . str_repeat( 'x', 20 << 20 ) );

        memory_reset_peak_usage();
        $memory = memory_get_usage();
        $file = FileResource::add( $upload, [], $this->user );

        $this->assertSame( 'application/pdf', $file->mime );
        $this->assertLessThan( 10 << 20, memory_get_peak_usage() - $memory );
    }


    public function testAddFileSizeRotated()
    {
        // EXIF data with orientation 6, the image is shown rotated by 90 degrees
        $exif = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
        $jpeg = (string) UploadedFile::fake()->image( 'photo.jpg', 400, 200 )->getContent();
        $jpeg = substr( $jpeg, 0, 2 ) . "\xFF\xE1" . pack( 'n', strlen( $exif ) + 2 ) . $exif . substr( $jpeg, 2 );

        $file = FileResource::add( UploadedFile::fake()->createWithContent( 'photo.jpg', $jpeg ), [], $this->user );

        $this->assertEquals( [200, 400], $file->meta->size );
    }


    public function testFileSizeVideo()
    {
        $video = fn() => UploadedFile::fake()->createWithContent( 'video.webm', "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm" );
        $preview = fn() => UploadedFile::fake()->image( 'poster.jpg', 300, 200 );
        $meta = fn( int $width ) => ['meta' => ['size' => [$width, 720]]];

        // the size of videos can't be measured and the one of the poster is a different one
        $file = FileResource::add( $video(), [], $this->user, null, $preview() );
        $this->assertStringStartsWith( 'video/', $file->mime );
        $this->assertEquals( new \stdClass(), $file->meta );

        $file = FileResource::add( $video(), $meta( 1280 ), $this->user, null, $preview() );
        $this->assertEquals( 1280, $file->meta->size[0] );

        $saved = FileResource::save( $file->id, $meta( 960 ), $this->user, upload: $video() );
        $this->assertEquals( 960, $saved->latest?->data->meta->size[0] );

        // restored videos without size mustn't get the passed one of the current video
        $file = FileResource::add( $video(), [], $this->user );
        FileResource::save( $file->id, $meta( 960 ), $this->user, upload: $video() );
        $saved = FileResource::save( $file->id, ['path' => $file->path] + $meta( 960 ), $this->user );
        $this->assertEquals( new \stdClass(), $saved->latest?->data->meta );
    }


    public function testSaveFileKeepsSize()
    {
        $this->previews( function( File $file ) {
            $size = ['size' => [1200, 600]];

            // clients replacing the meta data can't change or remove the size
            foreach( [[], ['size' => null], ['size' => [1, 1]]] as $meta )
            {
                $saved = FileResource::save( $file->id, ['meta' => $meta + ['focus' => [30, 60]]], $this->user );
                $this->assertEquals( (object) ( ['focus' => [30, 60]] + $size ), $saved->latest?->data->meta );
            }

            FileResource::bulk( [$file->id], ['meta' => ['focus' => null]], $this->user );
            $this->assertEquals( (object) $size, File::findOrFail( $file->id )->latest?->data->meta );

            // other previews don't change the size of the file
            $saved = FileResource::save( $file->id, [], $this->user, preview: UploadedFile::fake()->image( 'poster.jpg', 300, 300 ) );
            $this->assertEquals( (object) $size, $saved->latest?->data->meta );

            FileResource::publish( $file->id, $this->user );
            $this->assertEquals( (object) $size, File::findOrFail( $file->id )->meta );
        } );
    }


    public function testSaveFileReplacesSize()
    {
        $this->previews( function( File $file ) {
            $size = fn( File $file ) => (array) ( $file->latest?->data->meta->size ?? [] );
            $old = ['path' => $file->path, 'previews' => (array) $file->previews];

            $saved = FileResource::save( $file->id, ['meta' => $file->meta], $this->user,
                upload: UploadedFile::fake()->image( 'other.jpg', 300, 400 ), preview: UploadedFile::fake()->image( 'poster.jpg', 50, 50 ) );
            $this->assertEquals( [300, 400], $size( $saved ) );

            // restoring a previous version uses its size instead of the passed one
            $saved = FileResource::save( $file->id, $old + ['meta' => ['size' => [1, 1]]], $this->user );
            $this->assertEquals( [1200, 600], $size( $saved ) );

            // files whose size isn't known mustn't keep the one of the previous image, also if the client passes it
            $saved = FileResource::save( $file->id, ['meta' => $file->meta], $this->user, upload:
                UploadedFile::fake()->createWithContent( 'replacement.pdf', '%PDF-1.4 replacement' ) );
            $this->assertSame( [], $size( $saved ) );
        } );
    }


    public function testSaveFileRestoresLatestSize()
    {
        $this->previews( function( File $file ) {
            $old = ['path' => $file->path, 'previews' => (array) $file->previews];
            $version = $file->versions()->firstOrFail();

            // the first version was created before the size was measured
            FileResource::save( $file->id, ['name' => 'renamed'], $this->user );
            $data = clone $version->data;
            $data->meta = new \stdClass();
            $version->forceFill( ['data' => $data, 'created_at' => now()->subDay()] )->save();

            FileResource::save( $file->id, [], $this->user, upload: UploadedFile::fake()->image( 'other.jpg', 300, 400 ) );
            $saved = FileResource::save( $file->id, $old, $this->user );

            $this->assertEquals( [1200, 600], $saved->latest?->data->meta->size );
        } );
    }


    public function testSaveFileRemoteSize()
    {
        $this->previews( function() {
            $size = [800, 400];
            Http::fake( function() use ( &$size ) {
                return Http::response( (string) UploadedFile::fake()->image( 'remote.jpg', ...$size )->getContent() );
            } );

            $file = FileResource::add( 'https://example.com/a.jpg', [], $this->user );
            $this->assertEquals( [800, 400], $file->meta->size );

            FileResource::save( $file->id, ['path' => 'https://example.com/b.jpg'], $this->user );

            // the image was changed since the previous version using the same URL
            $size = [300, 600];
            $saved = FileResource::save( $file->id, ['path' => 'https://example.com/a.jpg'], $this->user );
            $this->assertEquals( [300, 600], $saved->latest?->data->meta->size );
        } );
    }


    public function testSaveFileMetaInvalid()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $cases = [
            [['focus' => [30]], 'Invalid focal point'],
            [['focus' => [30, 101]], 'Invalid focal point'],
            [['focus' => [30.5, 60]], 'Invalid focal point'],
            [['size' => [0, 400]], 'Invalid value of setting "size"'],
            [['size' => ['width' => 600, 'height' => 400]], 'Invalid value of setting "size"'],
            [['other' => 1], 'Unknown file meta data "other"'],
            ['focus', 'Invalid file meta data'],
        ];

        foreach( $cases as [$meta, $message] )
        {
            try {
                FileResource::save( $file->id, ['meta' => $meta], $this->user );
                $this->fail( 'No exception for ' . json_encode( $meta ) );
            } catch( \Aimeos\Cms\Exceptions\InvalidInputException $e ) {
                $this->assertStringStartsWith( $message, $e->getMessage() );
            }
        }

        $this->assertSame( $file->latest_id, File::findOrFail( $file->id )->latest_id );
    }


    public function testFileMetaRegistered()
    {
        $this->fileSchema( [
            'taken' => ['type' => 'number', 'step' => 1],
            'rating' => ['type' => 'number', 'min' => 0.5, 'max' => 5, 'step' => 0.1],
            'lat' => ['type' => 'number', 'min' => -90, 'max' => 90, 'step' => 0.000001],
            'steps' => ['type' => 'number', 'min' => 1, 'step' => 5],
            'plain' => ['type' => 'select', 'options' => ['a', 'b']],
            'camera' => ['type' => 'string', 'max' => 10, 'pattern' => '^[A-Z/]'],
            'note' => ['type' => 'plaintext'],
            'broken' => ['type' => 'string', 'pattern' => '('],
            'day' => ['type' => 'date'],
            'since' => ['type' => 'date', 'min' => '2024-01-01', 'max' => '2024-12-31'],
            'color' => ['type' => 'color'],
            'source' => ['type' => 'url'],
            'site' => ['type' => 'url', 'absolute' => true],
            'license' => ['type' => 'select', 'options' => [['value' => 'cc0'], ['value' => 'by']]],
            'level' => ['type' => 'select', 'options' => [['value' => 1], ['value' => 2]]],
            'public' => ['type' => 'switch'],
            'text' => ['type' => 'html'],
            'tags' => ['type' => 'select', 'multiple' => true, 'options' => [['value' => 'a']]],
            'title' => ['type' => 'string', 'required' => true],
            'code' => ['type' => 'plaintext', 'pattern' => '^A'],
            'long' => ['type' => 'url', 'max' => 4000],
        ], function() {
            $valid = [
                'taken' => [1784019600, 0, -86400], 'steps' => [1, 6], 'plain' => ['b'], 'rating' => [0.5, 3.3, 5], 'lat' => [48.137154, -0.000001], 'camera' => ['Canon', 'A/ÄÖÜäöüß'],
                'note' => [str_repeat( 'ä', 255 )], 'day' => ['2024-02-29'], 'since' => ['2024-01-01', '2024-12-31'], 'color' => ['#ff0000'],
                'source' => ['https://example.com/' . str_repeat( 'a', 300 ), '/a', '?a=1', '#a', 'www.example.com/a', 'localhost'], 'site' => ['https://host.invalid/a'], 'license' => ['by'], 'level' => [2], 'public' => [true, false],
            ];
            $invalid = [
                'taken' => ['now', '5', 1.5, 1784019600.5, true], 'steps' => [5], 'plain' => ['c'], 'rating' => [0.4, 5.1, 3.33], 'lat' => [48.1371545], 'camera' => ['canon', 'Canon EOS 5D', 5, ['A']],
                'note' => [str_repeat( 'a', 256 ), "Canon\xff"], 'since' => ['2023-12-31', '2025-01-01'], 'day' => ['2023-02-29', '29.02.2024', "2024-02-29\n"], 'color' => ['red', '#12345'],
                'source' => ['javascript:alert(1)', 'about-us', 'https://example.com?a=1'], 'site' => ['/a', '#a', 'ftp://host.invalid/a'], 'license' => ['mit'], 'level' => [3, '2'], 'public' => [1, 'true'],
            ];

            foreach( $valid as $key => $values )
            {
                foreach( $values as $value ) {
                    $this->assertSame( $value, Validation::fileMeta( ["photos::$key" => $value], true )->{"photos::$key"} );
                }
            }

            foreach( $invalid as $key => $values )
            {
                foreach( $values as $value ) {
                    $this->assertMetaError( 'Invalid value of setting "photos::' . $key . '"', fn() => Validation::fileMeta( ["photos::$key" => $value], true ) );
                }
            }

            // the JSON Schemas for MCP clients match the validation
            $schemas = \Aimeos\Cms\JsonSchema::file();
            $this->assertSame( ['type' => 'number', 'multipleOf' => 0.1, 'minimum' => 0.5, 'maximum' => 5], $schemas['photos::rating'] );
            $this->assertSame( ['type' => 'number', 'minimum' => 1, 'description' => 'Steps of 5 starting at 1'], $schemas['photos::steps'] );
            $this->assertSame( ['enum' => [1, 2]], $schemas['photos::level'] );
            $this->assertSame( ['enum' => ['a', 'b']], $schemas['photos::plain'] );

            // unsupported types and options, missing prefixes and other keys are unknown
            foreach( ['photos::text' => 'a', 'photos::tags' => ['a'], 'photos::broken' => 'a', 'photos::title' => 'a', 'photos::code' => 'A', 'photos::long' => '/a', 'taken' => 1, 'photos::other' => 1] as $key => $value )
            {
                $this->assertMetaError( 'Unknown file meta data "' . $key . '"', fn() => Validation::fileMeta( [$key => $value], true ) );
                $this->assertEquals( (object) [$key => $value], Validation::fileMeta( [$key => $value] ) );
            }

            $this->assertEquals( (object) [], Validation::fileMeta( ['photos::taken' => null, 'photos::day' => '', 'other' => null], true ) );
        } );
    }


    public function testFileMetaBuiltin()
    {
        $dir = sys_get_temp_dir() . '/cms-file-' . uniqid();
        mkdir( $dir );
        file_put_contents( $dir . '/schema.json', json_encode( ['file' => ['focus' => ['type' => 'string'], 'taken' => ['type' => 'number']]] ) );

        try
        {
            \Aimeos\Cms\Schema::register( $dir, 'photos', prefix: false );

            $this->assertSame( 5, Validation::fileMeta( ['taken' => 5], true )->taken );
            $this->assertMetaError( 'Invalid focal point', fn() => Validation::fileMeta( ['focus' => 'left'] ) );
            $this->assertSame( ['taken'], array_keys( \Aimeos\Cms\JsonSchema::file() ) );
        }
        finally
        {
            unset( \Aimeos\Cms\Hooks::get()->themes['photos'] );
            unlink( $dir . '/schema.json' );
            rmdir( $dir );
        }
    }


    public function testFileMetaStoredByCode()
    {
        $data = ['name' => 'a', 'mime' => 'image/png', 'path' => 'https://example.com/a.png', 'previews' => [], 'editor' => 'test'];
        $meta = ['photos::gps' => ['lat' => 1.5, 'lng' => 2], 'photos::taken' => 5];

        // values of the file itself are known if it has no version
        $file = File::forceCreate( $data + ['meta' => $meta] );
        $saved = FileResource::save( $file->id, ['name' => 'b', 'meta' => $meta], $this->user );
        $this->assertEquals( (object) ['lat' => 1.5, 'lng' => 2], $saved->latest?->data->meta->{'photos::gps'} );

        // nested values of versions
        $file = File::forceCreate( $data );
        $version = $file->versions()->forceCreate( ['data' => $data + ['meta' => $meta], 'editor' => 'test'] );
        $file->forceFill( ['latest_id' => $version->id] )->save();
        $saved = FileResource::save( $file->id, ['name' => 'b', 'meta' => $meta], $this->user );
        $this->assertSame( 'b', $saved->latest?->data->name );

        $changed = ['photos::gps' => ['lat' => 1.5, 'lng' => 3]] + $meta;
        $this->assertMetaError( 'Unknown file meta data "photos::gps"', fn() => FileResource::save( $file->id, ['meta' => $changed], $this->user ) );
    }


    public function testFileMetaRemovedExtension()
    {
        $id = null;
        $meta = ['focus' => [30, 60], 'photos::taken' => 1784019600];

        $this->fileSchema( ['taken' => ['type' => 'number']], function() use ( &$id, $meta ) {
            $file = FileResource::add( UploadedFile::fake()->image( 'taken.jpg' ), ['meta' => $meta], $this->user );
            $id = $file->id;

            $this->assertSame( 1784019600, $file->latest?->data->meta->{'photos::taken'} );

            foreach( [
                fn( $input ) => FileResource::add( UploadedFile::fake()->image( 'a.jpg' ), $input, $this->user ),
                fn( $input ) => FileResource::save( $id, $input, $this->user ),
                fn( $input ) => FileResource::bulk( [$id], $input, $this->user ),
                fn( $input ) => FileResource::saveMany( [$id => $input], $this->user ),
            ] as $fn ) {
                $this->assertMetaError( 'Unknown file meta data "photos::other"', fn() => $fn( ['meta' => ['photos::other' => 1]] ) );
                $this->assertMetaError( 'Invalid value of setting "photos::taken"', fn() => $fn( ['meta' => ['photos::taken' => 'now']] ) );
            }
        } );

        // stored values of removed extensions are kept and don't block publishing and saving
        FileResource::publish( $id, $this->user );
        $this->assertSame( 1784019600, File::findOrFail( $id )->meta->{'photos::taken'} );

        $saved = FileResource::save( $id, ['name' => 'renamed'], $this->user );
        $this->assertSame( 1784019600, $saved->latest?->data->meta->{'photos::taken'} );

        $saved = FileResource::save( $id, ['meta' => ['focus' => [10, 20]] + $meta], $this->user );
        $this->assertSame( [10, 20], $saved->latest?->data->meta->focus );
        $this->assertSame( 1784019600, $saved->latest?->data->meta->{'photos::taken'} );

        $this->assertMetaError( 'Unknown file meta data "photos::taken"', fn() => FileResource::save( $id, ['meta' => ['photos::taken' => 1]], $this->user ) );

        // the values are removed if they aren't sent any more
        $saved = FileResource::save( $id, ['meta' => ['focus' => [10, 20]]], $this->user );
        $this->assertObjectNotHasProperty( 'photos::taken', $saved->latest?->data->meta );
        FileResource::publish( $id, $this->user );
        $this->assertObjectNotHasProperty( 'photos::taken', File::findOrFail( $id )->meta );

        // restoring an old version
        $saved = FileResource::save( $id, ['meta' => $meta], $this->user );
        $this->assertSame( 1784019600, $saved->latest?->data->meta->{'photos::taken'} );
    }


    public function testFileMetaTightenedLimit()
    {
        $id = null;
        $meta = ['photos::camera' => 'Canon EOS 5D'];

        $this->fileSchema( ['camera' => ['type' => 'string']], function() use ( &$id, $meta ) {
            $id = FileResource::add( UploadedFile::fake()->image( 'camera.jpg' ), ['meta' => $meta], $this->user )->id;
        } );

        $this->fileSchema( ['camera' => ['type' => 'string', 'max' => 5]], function() use ( $id, $meta ) {
            FileResource::saveMany( [$id => ['name' => 'renamed', 'meta' => $meta]], $this->user );
            FileResource::publish( $id, $this->user );

            $this->assertSame( 'renamed', File::findOrFail( $id )->name );
            $this->assertSame( 'Canon EOS 5D', File::findOrFail( $id )->meta->{'photos::camera'} );
            $this->assertMetaError( 'Invalid value of setting "photos::camera"', fn() => FileResource::save( $id, ['meta' => ['photos::camera' => 'Canon EOS 6D']], $this->user ) );
        } );
    }


    public function testFileMetaMerged()
    {
        $this->fileSchema( ['note' => ['type' => 'plaintext', 'max' => 20]], function() {
            $file = FileResource::add( UploadedFile::fake()->image( 'note.jpg' ), ['meta' => ['photos::note' => "aaaa\nbbbb\ncccc"]], $this->user );
            $latestId = $file->latest_id;

            FileResource::save( $file->id, ['meta' => ['photos::note' => "aaaa1234\nbbbb\ncccc"]], $this->user, $latestId );
            $saved = FileResource::save( $file->id, ['meta' => ['photos::note' => "aaaa\nbbbb\ncccc1234"]], $this->user, $latestId );

            // both texts are valid but the merged one exceeds the limit
            $this->assertStringContainsString( 'cccc1234', $saved->latest?->data->meta->{'photos::note'} );
        } );
    }


    public function testAddFileLongSourceUrl()
    {
        // the source URL in the input isn't the stored path, so the error is the one of the download
        $url = 'https://host.invalid/a.jpg?signature=' . str_repeat( 'a', 400 );

        try {
            FileResource::add( $url, ['path' => $url], $this->user, 'private' );
            $this->fail( 'No exception' );
        } catch( \Aimeos\Cms\Exceptions\InvalidInputException $e ) {
            $this->assertStringNotContainsString( 'expected up to 255 characters', $e->getMessage() );
        }
    }


    /**
     * Asserts that the callback fails with the message for the file meta data.
     */
    protected function assertMetaError( string $message, \Closure $fn ) : void
    {
        try {
            $fn();
        } catch( \Aimeos\Cms\Exceptions\InvalidInputException $e ) {
            $this->assertStringStartsWith( $message, $e->getMessage() );
            return;
        }

        $this->fail( 'No exception: ' . $message );
    }


    /**
     * Runs the callback while the "photos" extension registers the file meta data.
     *
     * @param array<string, array<string, mixed>> $fields
     */
    protected function fileSchema( array $fields, \Closure $fn ) : void
    {
        \Aimeos\Cms\Schema::source( fn() => ['photos' => ['file' => $fields]] );

        try {
            $fn();
        } finally {
            \Aimeos\Cms\Schema::source( null );
        }
    }


    public function testSaveFileRejectsDiskChangeAfterPathPreparation()
    {
        config( [
            'cms.disks.public.name' => 'race-public',
            'cms.disks.private.name' => 'race-private',
        ] );

        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $path = $file->dir() . '/prepared.pdf';
        $file->versions()->forceCreate( [
            'editor' => 'test',
            'data' => ['path' => $path, 'previews' => []],
        ] );

        $stream = fopen( 'php://temp', 'w+' );
        fwrite( $stream, '%PDF-1.4 prepared' );
        rewind( $stream );

        $storage = \Mockery::mock( \Illuminate\Filesystem\FilesystemAdapter::class );
        $storage->shouldReceive( 'readStream' )->once()->with( $path )
            ->andReturnUsing( function() use ( $file, $stream ) {
                File::withoutTenancy()->whereKey( $file->id )->update( ['disk' => 'private'] );
                return $stream;
            } );
        Storage::shouldReceive( 'disk' )->once()->with( 'race-public' )->andReturn( $storage );

        try {
            FileResource::save( $file->id, ['path' => $path], $this->user );
            $this->fail( 'Expected a concurrent disk change to be rejected' );
        } catch( Exception $e ) {
            $this->assertSame( 'File disk changed while saving; retry the request', $e->getMessage() );
        }

        $this->assertSame( 'private', $file->refresh()->disk );
    }


    public function testSaveFileDoesNotStoreUploadForMissingModel()
    {
        config( ['cms.disks.public.name' => 'missing-save'] );
        Storage::fake( 'missing-save' );

        try {
            FileResource::save( \Illuminate\Support\Str::uuid7()->toString(), [], $this->user, upload:
                UploadedFile::fake()->createWithContent( 'replacement.pdf', '%PDF-1.4 replacement' ) );
            $this->fail( 'Expected the missing model to be rejected' );
        } catch( \Illuminate\Database\Eloquent\ModelNotFoundException ) {
            $this->assertSame( [], Storage::disk( 'missing-save' )->allFiles() );
        }
    }


    public function testAddFileCanStoreUploadOnPrivateDisk()
    {
        config( ['cms.disks.private.name' => 'private-upload'] );
        Storage::fake( 'private-upload' );

        $file = FileResource::add( UploadedFile::fake()->createWithContent( 'document.pdf', '%PDF-1.4 private' ),
            ['name' => 'document.pdf'], $this->user, 'private' );

        $this->assertSame( 'private', $file->disk );
        $this->assertTrue( FileStorage::owns( 'test', $file->id, $file->path ) );
        Storage::disk( 'private-upload' )->assertExists( $file->path );
    }


    public function testSavePrivateFileLocalizesRemotePath()
    {
        config( ['cms.disks.private.name' => 'private-remote-save'] );
        Storage::fake( 'private-remote-save' );
        Http::fake( ['example.com/*' => Http::response( '%PDF-1.4 private', 200 )] );

        $file = new File();
        $file->setUniqueIds();
        $path = $file->dir() . '/current.pdf';
        Storage::disk( 'private-remote-save' )->put( $path, '%PDF-1.4 current' );
        $file = File::forceCreate( [
            'id' => $file->id,
            'disk' => 'private',
            'mime' => 'application/pdf',
            'name' => 'current.pdf',
            'path' => $path,
            'editor' => 'test',
        ] );

        $saved = FileResource::save( $file->id, [
            'path' => 'https://example.com/private.pdf?token=secret',
        ], $this->user );
        $stored = (string) $saved->latest?->data->path;

        $this->assertFalse( str_starts_with( $stored, 'http' ) );
        $this->assertStringNotContainsString( 'token=secret', $stored );
        $this->assertTrue( FileStorage::owns( 'test', $file->id, $stored ) );
        Storage::disk( 'private-remote-save' )->assertExists( $stored );
    }


    public function testSavePrivateFileRejectsRemotePreviewPath()
    {
        $file = File::firstOrFail();
        $file->forceFill( ['disk' => 'private'] )->saveQuietly();

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Private files cannot use remote paths' );

        FileResource::save( $file->id, [
            'previews' => [500 => 'https://example.com/preview.jpg?token=secret'],
        ], $this->user );
    }


    public function testSaveFileRejectsManagedPathOutsideUuidDirectory()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $other = ( new File() )->newUniqueId();

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'is outside its UUID directory' );

        FileResource::save( $file->id, ['path' => 'cms/test/' . $other . '/other.jpg'], $this->user );
    }


    public function testSaveFileStoresUploadInUuidDirectory()
    {
        config( ['cms.disks.public.name' => 'uuid-save'] );
        Storage::fake( 'uuid-save' );
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $saved = FileResource::save( $file->id, [], $this->user, upload:
            UploadedFile::fake()->createWithContent( 'replacement.pdf', '%PDF-1.4 replacement' ) );

        $this->assertTrue( FileStorage::owns( 'test', $file->id, $saved->latest?->data->path ) );
        Storage::disk( 'uuid-save' )->assertExists( $saved->latest?->data->path );
    }


    public function testSaveFileCreatesPreviewsOfChangedPath()
    {
        $this->previews( function( File $file ) {
            $path = $file->dir() . '/other.jpg';
            Storage::disk( 'previews-save' )->put( $path, UploadedFile::fake()->image( 'other.jpg', 800, 400 )->getContent() );

            // an API client changing only the path mustn't keep the previews of the old image
            $saved = FileResource::save( $file->id, ['path' => $path], $this->user );
            $previews = (array) $saved->latest?->data->previews;

            $this->assertEquals( $path, $saved->latest?->data->path );
            $this->assertEquals( [480, 720], array_keys( $previews ) );
            $this->assertEquals( [800, 400], $saved->latest?->data->meta->size );
            $this->assertEmpty( array_intersect( $previews, (array) $file->previews ) );
            Storage::disk( 'previews-save' )->assertExists( array_values( $previews ) );
        } );
    }


    public function testSaveFileClearsPreviewsOfChangedPathWithoutImage()
    {
        $this->previews( function( File $file ) {
            $path = $file->dir() . '/other.pdf';
            Storage::disk( 'previews-save' )->put( $path, '%PDF-1.4 document' );

            $saved = FileResource::save( $file->id, ['path' => $path], $this->user );

            $this->assertEquals( [], (array) $saved->latest?->data->previews );
        } );
    }


    public function testSaveFileClearsPreviewsOfUploadWithoutImage()
    {
        $this->previews( function( File $file ) {
            // replacing an image by a document mustn't keep the previews of the old image
            $saved = FileResource::save( $file->id, [], $this->user, upload:
                UploadedFile::fake()->createWithContent( 'replacement.pdf', '%PDF-1.4 replacement' ) );

            $this->assertEquals( 'application/pdf', $saved->latest?->data->mime );
            $this->assertEquals( [], (array) $saved->latest?->data->previews );
        } );
    }


    public function testAddFileRejectsPrivateDiskConfiguredAsPublic()
    {
        config( [
            'cms.disks.public.name' => 'same-upload',
            'cms.disks.private.name' => 'same-upload',
        ] );
        Storage::fake( 'same-upload' );

        $file = new File( ['name' => 'document.pdf'] );
        $file->disk = 'private';

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Public and private file disks must be different' );

        $file->ingest( UploadedFile::fake()->createWithContent( 'document.pdf', '%PDF-1.4 private' ) );
    }


    public function testRelocateFileMovesAllPathsBothWaysAndInvalidatesPages()
    {
        config( [
            'cms.disks.public.name' => 'relocate-public',
            'cms.disks.private.name' => 'relocate-private',
        ] );
        Storage::fake( 'relocate-public' );
        Storage::fake( 'relocate-private' );

        $file = new File();
        $file->setUniqueIds();
        $dir = $file->dir();
        $paths = [
            $dir . '/current.bin',
            $dir . '/current-500.webp',
            $dir . '/version.bin',
            $dir . '/version-500.webp',
        ];

        foreach( $paths as $path ) {
            Storage::disk( 'relocate-public' )->put( $path, $path );
        }

        $file = File::forceCreate( [
            'id' => $file->id, 'disk' => 'public', 'lang' => 'en', 'mime' => 'application/octet-stream',
            'name' => 'relocate.bin', 'path' => $paths[0], 'previews' => [500 => $paths[1]],
            'editor' => 'test',
        ] );
        $file->versions()->forceCreate( [
            'lang' => 'en', 'editor' => 'test',
            'data' => ['path' => $paths[2], 'previews' => [500 => $paths[3]]],
        ] );

        $pages = PageView::orderBy( 'id' )->limit( 2 )->get();
        $element = Element::firstOrFail();
        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $db->table( 'cms_page_file' )->updateOrInsert( [
            'variant_id' => $pages[0]->variant_id, 'file_id' => $file->id,
        ] );
        $db->table( 'cms_element_file' )->updateOrInsert( [
            'element_id' => $element->id, 'file_id' => $file->id,
        ] );
        $db->table( 'cms_page_element' )->updateOrInsert( [
            'variant_id' => $pages[1]->variant_id, 'element_id' => $element->id,
        ] );

        Event::fake( [PageInvalidated::class, FilesRemoved::class] );

        $moved = FileResource::relocateMany( [$file->id], 'private', $this->user )->firstOrFail();

        Event::assertDispatched( FilesRemoved::class, fn( FilesRemoved $event ) =>
            $event->tenant === 'test' && !array_diff( $paths, $event->paths )
        );

        $this->assertSame( 'private', $moved->disk );
        foreach( $paths as $path ) {
            Storage::disk( 'relocate-public' )->assertMissing( $path );
            Storage::disk( 'relocate-private' )->assertExists( $path );
        }
        foreach( $pages as $page ) {
            Event::assertDispatched( PageInvalidated::class, fn( PageInvalidated $event ) =>
                $event->domain === $page->domain && in_array( $page->path, $event->paths, true )
            );
        }

        Event::fake( [PageInvalidated::class, FilesRemoved::class] );
        $moved = FileResource::relocateMany( [$file->id], 'public', $this->user )->firstOrFail();

        Event::assertNotDispatched( FilesRemoved::class );

        $this->assertSame( 'public', $moved->disk );
        foreach( $paths as $path ) {
            Storage::disk( 'relocate-private' )->assertMissing( $path );
            Storage::disk( 'relocate-public' )->assertExists( $path );
        }
        Event::assertDispatched( PageInvalidated::class );

        Event::fake( [PageInvalidated::class] );
        FileResource::relocateMany( [$file->id], 'public', $this->user );
        Event::assertNotDispatched( PageInvalidated::class );
    }


    public function testRelocateTrashedFile()
    {
        config( [
            'cms.disks.public.name' => 'trashed-public',
            'cms.disks.private.name' => 'trashed-private',
        ] );
        Storage::fake( 'trashed-public' );
        Storage::fake( 'trashed-private' );

        $files = collect( ['trashed', 'other'] )->map( function( $name ) {
            $file = new File();
            $file->setUniqueIds();
            $path = $file->dir() . '/' . $name . '.txt';
            Storage::disk( 'trashed-public' )->put( $path, $name );

            return File::forceCreate( [
                'id' => $file->id, 'disk' => 'public', 'mime' => 'text/plain',
                'name' => $name . '.txt', 'path' => $path, 'editor' => 'test',
            ] );
        } );
        $trashed = $files->firstOrFail();
        $trashed->delete();

        // files moved to the trash meanwhile don't prevent moving the other ones
        $moved = FileResource::relocateMany( $files->pluck( 'id' )->all(), 'private', $this->user );
        $this->assertSame( ['private', 'private'], $moved->pluck( 'disk' )->all() );

        foreach( $files as $file )
        {
            $this->assertSame( 'private', File::withTrashed()->findOrFail( $file->id )->disk );
            Storage::disk( 'trashed-public' )->assertMissing( $file->path );
            Storage::disk( 'trashed-private' )->assertExists( $file->path );
        }

        $this->assertNull( File::find( $trashed->id ) );

        // available again after restoring it
        FileResource::restore( $trashed->id, $this->user );
        $this->assertSame( 'private', File::findOrFail( $trashed->id )->disk );
        $this->assertSame( 'trashed', Storage::disk( 'trashed-private' )->get( $trashed->path ) );
    }


    public function testRelocateFilesRequiresRelocatePermission()
    {
        config( [
            'cms.disks.public.name' => 'permission-public',
            'cms.disks.private.name' => 'permission-private',
        ] );
        Storage::fake( 'permission-public' );
        Storage::fake( 'permission-private' );
        $file = new File();
        $file->setUniqueIds();
        $path = $file->dir() . '/permission.txt';
        Storage::disk( 'permission-public' )->put( $path, 'permission' );
        $file = File::forceCreate( [
            'id' => $file->id,
            'disk' => 'public',
            'mime' => 'text/plain',
            'name' => 'permission.txt',
            'path' => $path,
            'editor' => 'test',
        ] );
        $relocator = new \App\Models\User( ['cmsperms' => ['file:relocate']] );
        $writer = new \App\Models\User( ['cmsperms' => ['file:view', 'file:save', 'file:publish']] );

        try {
            FileResource::relocateMany( [$file->id], 'private', $writer );
            $this->fail( 'Expected file relocation to require file:relocate' );
        } catch( Exception $e ) {
            $this->assertSame( 'Insufficient permissions', $e->getMessage() );
        }

        $this->assertSame(
            'private',
            FileResource::relocateMany( [$file->id], 'private', $relocator )->firstOrFail()->disk,
        );
        $this->assertSame(
            'public',
            FileResource::relocateMany( [$file->id], 'public', $relocator )->firstOrFail()->disk,
        );

        $this->assertSame( 'public', $file->refresh()->disk );
    }


    public function testRelocateFileOverwritesStaleTargetWithSameSize()
    {
        config( [
            'cms.disks.public.name' => 'overwrite-public',
            'cms.disks.private.name' => 'overwrite-private',
        ] );
        Storage::fake( 'overwrite-public' );
        Storage::fake( 'overwrite-private' );
        $file = new File();
        $file->setUniqueIds();
        $path = $file->dir() . '/overwrite.txt';
        Storage::disk( 'overwrite-public' )->put( $path, 'fresh' );
        Storage::disk( 'overwrite-private' )->put( $path, 'stale' );

        $file = File::forceCreate( [
            'id' => $file->id,
            'disk' => 'public',
            'mime' => 'text/plain',
            'name' => 'overwrite.txt',
            'path' => $path,
            'editor' => 'test',
        ] );

        FileResource::relocateMany( [$file->id], 'private', $this->user );

        Storage::disk( 'overwrite-public' )->assertMissing( $path );
        $this->assertSame( 'fresh', Storage::disk( 'overwrite-private' )->get( $path ) );
    }


    public function testRelocateFileRejectsRemoteHotlink()
    {
        config( [
            'cms.disks.public.name' => 'remote-public',
            'cms.disks.private.name' => 'remote-private',
        ] );
        Storage::fake( 'remote-public' );
        Storage::fake( 'remote-private' );

        $file = File::forceCreate( [
            'disk' => 'public', 'lang' => 'en', 'mime' => 'image/jpeg',
            'name' => 'remote.jpg', 'path' => 'https://example.com/remote.jpg', 'editor' => 'test',
        ] );

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Remote files cannot be relocated' );

        FileResource::relocateMany( [$file->id], 'private', $this->user );
    }


    public function testRelocateFileRejectsHistoricalRemoteHotlink()
    {
        config( [
            'cms.disks.public.name' => 'history-remote-public',
            'cms.disks.private.name' => 'history-remote-private',
        ] );
        Storage::fake( 'history-remote-public' );
        Storage::fake( 'history-remote-private' );
        $file = new File();
        $file->setUniqueIds();
        $path = $file->dir() . '/current.txt';
        Storage::disk( 'history-remote-public' )->put( $path, 'current' );
        $file = File::forceCreate( [
            'id' => $file->id,
            'disk' => 'public',
            'mime' => 'text/plain',
            'name' => 'current.txt',
            'path' => $path,
            'editor' => 'test',
        ] );
        $file->versions()->forceCreate( [
            'editor' => 'test',
            'data' => ['path' => 'https://example.com/history.txt', 'previews' => []],
        ] );

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Remote files cannot be relocated' );

        FileResource::relocateMany( [$file->id], 'private', $this->user );
    }


    public function testRelocateFileRejectsPathOwnedByAnotherFile()
    {
        config( [
            'cms.disks.public.name' => 'shared-public',
            'cms.disks.private.name' => 'shared-private',
        ] );
        Storage::fake( 'shared-public' );
        Storage::fake( 'shared-private' );
        $owner = new File();
        $owner->setUniqueIds();
        $path = $owner->dir() . '/shared.txt';
        Storage::disk( 'shared-public' )->put( $path, 'shared' );

        File::forceCreate( [
            'id' => $owner->id,
            'disk' => 'public', 'mime' => 'text/plain', 'name' => 'first.txt',
            'path' => $path, 'editor' => 'test',
        ] );
        $file = File::forceCreate( [
            'disk' => 'public', 'mime' => 'text/plain', 'name' => 'second.txt',
            'path' => $path, 'editor' => 'test',
        ] );

        Event::fake( [PageInvalidated::class] );

        try {
            FileResource::relocateMany( [$file->id], 'private', $this->user );
            $this->fail( 'Expected a path owned by another File to be rejected' );
        } catch( Exception $e ) {
            $this->assertStringContainsString( 'is outside its UUID directory', $e->getMessage() );
        }

        $this->assertSame( 'public', $file->refresh()->disk );
        Storage::disk( 'shared-public' )->assertExists( $path );
        Storage::disk( 'shared-private' )->assertMissing( $path );
        Event::assertNotDispatched( PageInvalidated::class );
    }


    public function testRelocateFileRetryCompletesAfterSourceWasDeleted()
    {
        config( [
            'cms.disks.public.name' => 'retry-public',
            'cms.disks.private.name' => 'retry-private',
        ] );
        Storage::fake( 'retry-public' );
        Storage::fake( 'retry-private' );
        $file = new File();
        $file->setUniqueIds();
        $path = $file->dir() . '/retry.txt';
        Storage::disk( 'retry-private' )->put( $path, 'already copied' );

        $file = File::forceCreate( [
            'id' => $file->id, 'disk' => 'public', 'mime' => 'text/plain', 'name' => 'retry.txt',
            'path' => $path, 'editor' => 'test',
        ] );

        $moved = FileResource::relocateMany( [$file->id], 'private', $this->user )->firstOrFail();

        $this->assertSame( 'private', $moved->disk );
        Storage::disk( 'retry-public' )->assertMissing( $path );
        Storage::disk( 'retry-private' )->assertExists( $path );
    }


    public function testRelocateFilesMovesBatch()
    {
        config( [
            'cms.broadcast' => true,
            'cms.disks.public.name' => 'batch-public',
            'cms.disks.private.name' => 'batch-private',
        ] );
        Storage::fake( 'batch-public' );
        Storage::fake( 'batch-private' );
        Event::fake( [Bulk::class, Saved::class] );
        $files = collect();

        foreach( range( 1, 2 ) as $num )
        {
            $file = new File();
            $file->setUniqueIds();
            $path = $file->dir() . '/batch-' . $num . '.txt';
            Storage::disk( 'batch-public' )->put( $path, 'batch-' . $num );
            $files->push( File::forceCreate( [
                'id' => $file->id, 'disk' => 'public', 'mime' => 'text/plain',
                'name' => 'batch-' . $num . '.txt',
                'path' => $path, 'editor' => 'test',
            ] ) );
        }

        $moved = FileResource::relocateMany( $files->pluck( 'id' )->all(), 'private', $this->user );

        $this->assertSame( $files->pluck( 'id' )->all(), $moved->pluck( 'id' )->all() );
        $this->assertSame( ['private', 'private'], $moved->pluck( 'disk' )->all() );
        Event::assertNotDispatched( Saved::class );
        Event::assertDispatchedTimes( Bulk::class, 1 );
        Event::assertDispatched( Bulk::class, fn( Bulk $event ) =>
            $event->contentType === 'file'
            && $event->ids === $files->pluck( 'id' )->all()
            && $event->action === 'saved'
            && ( $event->data['disk'] ?? null ) === 'private'
        );

        foreach( $files as $file ) {
            Storage::disk( 'batch-public' )->assertMissing( $file->path );
            Storage::disk( 'batch-private' )->assertExists( $file->path );
        }
    }


    public function testRelocateFilesInvalidatesCompletedFilesWhenLaterFileFails()
    {
        config( [
            'cms.broadcast' => true,
            'cms.disks.public.name' => 'partial-public',
            'cms.disks.private.name' => 'partial-private',
        ] );
        Storage::fake( 'partial-public' );
        Storage::fake( 'partial-private' );
        $files = collect();

        foreach( ['stored', 'missing'] as $name )
        {
            $file = new File();
            $file->setUniqueIds();
            $path = $file->dir() . '/' . $name . '.txt';
            $files->push( File::forceCreate( [
                'id' => $file->id, 'disk' => 'public', 'mime' => 'text/plain',
                'name' => $name . '.txt', 'path' => $path, 'editor' => 'test',
            ] ) );
        }

        Storage::disk( 'partial-public' )->put( $files[0]->path, 'stored' );
        $page = PageView::firstOrFail();
        DB::connection( config( 'cms.db', 'sqlite' ) )->table( 'cms_page_file' )->updateOrInsert( [
            'variant_id' => $page->variant_id, 'file_id' => $files[0]->id,
        ] );
        Event::fake( [Bulk::class, PageInvalidated::class, Saved::class] );

        try {
            FileResource::relocateMany( $files->pluck( 'id' )->all(), 'private', $this->user );
            $this->fail( 'Expected the missing second file to stop relocation' );
        } catch( Exception $e ) {
            $this->assertStringContainsString( 'is missing from both storage disks', $e->getMessage() );
        }

        $this->assertSame( 'private', $files[0]->refresh()->disk );
        $this->assertSame( 'public', $files[1]->refresh()->disk );
        Storage::disk( 'partial-public' )->assertMissing( $files[0]->path );
        Storage::disk( 'partial-private' )->assertExists( $files[0]->path );
        Event::assertNotDispatched( Saved::class );
        Event::assertDispatchedTimes( Bulk::class, 1 );
        Event::assertDispatched( Bulk::class, fn( Bulk $event ) =>
            $event->contentType === 'file'
            && $event->ids === [$files[0]->id]
            && $event->action === 'saved'
            && ( $event->data['disk'] ?? null ) === 'private'
        );
        Event::assertDispatched( PageInvalidated::class, fn( PageInvalidated $event ) =>
            $event->domain === $page->domain && in_array( $page->path, $event->paths, true )
        );
    }


    public function testRelocateFilesRejectsMissingIdsBeforeMoving()
    {
        config( [
            'cms.disks.public.name' => 'preflight-public',
            'cms.disks.private.name' => 'preflight-private',
        ] );
        Storage::fake( 'preflight-public' );
        Storage::fake( 'preflight-private' );
        $file = new File();
        $file->setUniqueIds();
        $path = $file->dir() . '/preflight.txt';
        Storage::disk( 'preflight-public' )->put( $path, 'preflight' );

        $file = File::forceCreate( [
            'id' => $file->id,
            'disk' => 'public',
            'mime' => 'text/plain',
            'name' => 'preflight.txt',
            'path' => $path,
            'editor' => 'test',
        ] );

        try {
            FileResource::relocateMany(
                [$file->id, \Illuminate\Support\Str::uuid7()->toString()],
                'private',
                $this->user,
            );
            $this->fail( 'Expected a missing File to fail before relocation' );
        } catch( \Illuminate\Database\Eloquent\ModelNotFoundException ) {
        }

        $this->assertSame( 'public', $file->refresh()->disk );
        Storage::disk( 'preflight-public' )->assertExists( $path );
        Storage::disk( 'preflight-private' )->assertMissing( $path );
    }


    public function testRelocateFilesRejectsMoreThanOperationLimit()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'No more than 100 files may be relocated at once.' );

        FileResource::relocateMany(
            array_map( strval(...), range( 1, \Aimeos\Cms\Resource\Files::MAX_RELOCATE + 1 ) ),
            'private',
            $this->user,
        );
    }


    public function testRelocateFilesCountsUniqueIdsAgainstOperationLimit()
    {
        $file = File::firstOrFail();
        $ids = array_fill( 0, \Aimeos\Cms\Resource\Files::MAX_RELOCATE + 1, $file->id );

        $moved = FileResource::relocateMany( $ids, (string) $file->disk, $this->user );

        $this->assertSame( [$file->id], $moved->modelKeys() );
    }


    public function testFileVersionMovesTextToAuxOnCreate()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $description = ['en' => 'Description'];
        $transcription = ['en' => 'Transcription'];

        $version = $file->versions()->forceCreate( [
            'data' => compact( 'description', 'transcription' ),
            'aux' => ['keep' => 'value'],
            'editor' => 'tester',
        ] );

        $this->assertObjectNotHasProperty( 'description', $version->data );
        $this->assertObjectNotHasProperty( 'transcription', $version->data );
        $this->assertEquals( $description, (array) $version->aux->description );
        $this->assertEquals( $transcription, (array) $version->aux->transcription );
        $this->assertEquals( 'value', $version->aux->keep );
    }


    public function testSaveFileStoresTextInAuxAndPublishesIt()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $description = ['en' => 'Updated description'];
        $transcription = ['en' => 'Updated transcription'];

        $file->latest->aux = (array) $file->latest->aux + ['keep' => 'value'];
        $file->latest->saveQuietly();

        $file = FileResource::save( $file->id, compact( 'description', 'transcription' ), $this->user );

        $this->assertObjectNotHasProperty( 'description', $file->latest->data );
        $this->assertObjectNotHasProperty( 'transcription', $file->latest->data );
        $this->assertEquals( $description, (array) $file->latest->aux->description );
        $this->assertEquals( $transcription, (array) $file->latest->aux->transcription );
        $this->assertEquals( 'value', $file->latest->aux->keep );

        $file->publish( $file->latest );

        $this->assertEquals( $description, (array) $file->description );
        $this->assertEquals( $transcription, (array) $file->transcription );
    }


    public function testSaveFileReportsAuxConflict()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $baseId = $file->latest_id;

        FileResource::save( $file->id, ['description' => ['en' => 'Other editor']], $this->user, $baseId );
        $file = FileResource::save( $file->id, ['description' => ['en' => 'My edit']], $this->user, $baseId );

        $this->assertEquals( ['en' => 'My edit'], (array) $file->latest->aux->description );
        $this->assertEquals( ['en' => 'Other editor'], (array) $file->changed['aux']['description']['overwritten'] );
        $this->assertArrayNotHasKey( 'description', $file->changed['data'] ?? [] );
        $this->assertEquals( ['en' => 'My edit'], (array) $file->changed['latest']['aux']['description'] );
    }


    public function testBulkPageBestEffortSkipsMissing()
    {
        $page = $this->page( [['type' => 'heading', 'data' => ['title' => 'Hi']]] );

        // a non-existent id is silently skipped, the existing page is still saved
        $saved = Pages::bulk(
            [$page->id, \Illuminate\Support\Str::uuid7()->toString()],
            ['title' => 'Renamed'],
            $this->user
        );

        $this->assertCount( 1, $saved->ids );
        $this->assertEquals( $page->id, $saved->ids[0] );
        $this->assertArrayHasKey( $page->id, $saved->latest );
        $this->assertEquals( 'Renamed', $saved->data['title'] );
        // the missing id was attempted but not saved, so it is counted as failed
        $this->assertSame( 1, $saved->failed );
        $this->assertEquals( 'Renamed', ( (array) PageView::findOrFail( $page->id )->latest->data )['title'] );
    }


    public function testBulkPagePreservesUnchangedReferences()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $good = $this->page( [] );
        $bad = $this->page( [['type' => 'image', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]]] );
        $file->delete();

        $saved = Pages::bulk( [$good->id, $bad->id], ['title' => 'Renamed'], $this->user );

        $this->assertSame( [$good->id, $bad->id], $saved->ids );
        $this->assertSame( 0, $saved->failed );
        $this->assertSame( 'Renamed', PageView::findOrFail( $good->id )->latest->data->title );
        $bad = PageView::findOrFail( $bad->id );
        $this->assertSame( 'Renamed', $bad->latest->data->title );
        $this->assertTrue( DB::connection( config( 'cms.db', 'sqlite' ) )->table( 'cms_version_file' )
            ->where( 'version_id', $bad->latest_id )->where( 'file_id', $file->id )->exists() );
    }


    public function testBulkPageDoesNotRevalidateUnchangedReferences()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $content = [['type' => 'image', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]]];
        $pages = [$this->page( $content ), $this->page( $content )];
        $user = new \App\Models\User( [
            'name' => 'Restricted bulk page editor',
            'cmsperms' => ['page:view', 'page:save'],
        ] );

        $saved = Pages::bulk( collect( $pages )->pluck( 'id' )->all(), ['title' => 'Renamed'], $user );

        $this->assertSame( collect( $pages )->pluck( 'id' )->all(), $saved->ids );
        $this->assertSame( 0, $saved->failed );
        foreach( $pages as $page ) {
            $this->assertSame( [$file->id], $page->fresh()->latest->files()->pluck( 'cms_files.id' )->all() );
        }
    }


    public function testBulkPageReplacesChangedReferences()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $page = $this->page( [['type' => 'image', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]]] );

        Pages::bulk( [$page->id], [
            'content' => [['type' => 'heading', 'data' => ['title' => 'No image']]],
        ], $this->user );

        $this->assertNotContains( $file->id, PageView::findOrFail( $page->id )->latest->files()->pluck( 'cms_files.id' )->all() );
    }


    public function testBulkPageBoundsDescendantQueries()
    {
        $ids = [];

        foreach( range( 1, 51 ) as $num ) {
            $ids[] = Pages::add( [
                'lang' => 'en', 'name' => 'Root ' . $num, 'title' => 'Root ' . $num,
                'path' => 'res-' . $num . '-' . Utils::uid(), 'content' => [],
            ], $this->user, parent: $this->root()->id )->id;
        }

        // per 50 roots: subtree query; per 50 pages: load pages, latest versions and their refs; per page: create version, update page
        // settings are cached and not loaded by each request
        \Aimeos\Cms\Settings::get( 'cms.navdepth' );
        $this->expectsDatabaseQueryCount( 115 );

        $saved = Pages::bulk( $ids, ['title' => 'Renamed'], $this->user, descendants: true );

        $this->assertSame( $ids, $saved->ids );
    }


    public function testBulkPageProcessesInDepthFirstTreeOrder()
    {
        $mk = fn( string $name, string $parent ) => Pages::add(
            ['lang' => 'en', 'name' => $name, 'title' => $name, 'path' => 'res-' . Utils::uid(), 'content' => []],
            $this->user, parent: $parent
        );

        // tree: p -> [a -> [a1], b]; appendToNode keeps b to the right of a
        $p = $mk( 'P', $this->root()->id );
        $a = $mk( 'A', $p->id );
        $b = $mk( 'B', $p->id );
        $a1 = $mk( 'A1', $a->id );

        $saved = Pages::bulk( [$p->id, $a->id], ['title' => 'Renamed'], $this->user, descendants: true );

        // depth-first pre-order: a whole subtree before the next sibling, parents before children
        $this->assertSame( [$p->id, $a->id, $a1->id, $b->id], $saved->ids );
    }


    public function testInputLimitsAreEnforced()
    {
        $long = str_repeat( 'a', 256 );
        $page = $this->page( [] );
        $element = Element::firstOrFail();
        $file = File::firstOrFail();

        $calls = [
            fn() => Elements::add( ['lang' => 'en', 'type' => 'heading', 'name' => $long, 'data' => []], $this->user ),
            fn() => Elements::save( $element->id, ['name' => $long], $this->user ),
            fn() => Elements::bulk( [$element->id], ['lang' => 'zh-Hant-TW-x'], $this->user ),
            fn() => FileResource::add( UploadedFile::fake()->image( 'a.jpg' ), ['name' => $long, 'lang' => 'en'], $this->user ),
            fn() => FileResource::save( $file->id, ['name' => ['a']], $this->user ),
            fn() => FileResource::bulk( [$file->id], ['lang' => 'zh-Hant-TW-x'], $this->user ),
            fn() => Pages::add( ['lang' => 'en', 'name' => 'A', 'title' => $long, 'path' => 'res-' . Utils::uid()], $this->user ),
            fn() => Pages::save( $page->id, ['status' => 32768], $this->user ),
            fn() => Pages::bulk( [$page->id], ['tag' => str_repeat( 'a', 41 )], $this->user ),
        ];

        foreach( $calls as $idx => $call )
        {
            try {
                $call();
                $this->fail( 'Limit not enforced in call ' . $idx );
            } catch( Exception $e ) {
                $this->assertStringContainsString( 'Invalid value', $e->getMessage() );
            }
        }
    }


    public function testBulkElementCopiesUnchangedReferences()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'image', 'name' => 'Shared image',
            'data' => ['file' => ['id' => $file->id, 'type' => 'file']],
        ], $this->user );
        $previous = $element->latest_id;
        $file->delete();

        $saved = Elements::bulk( [$element->id], ['name' => 'Renamed'], $this->user );
        $element = Element::findOrFail( $element->id );

        $this->assertSame( 0, $saved->failed );
        $this->assertNotSame( $previous, $element->latest_id );
        $this->assertSame( [$file->id], $element->latest->files()->withTrashed()->pluck( 'cms_files.id' )->all() );
    }


    public function testBulkPageDescendantsOfOverlappingRoots()
    {
        $mk = fn( string $name, string $parent ) => Pages::add(
            ['lang' => 'en', 'name' => $name, 'title' => $name, 'path' => 'res-' . Utils::uid(), 'content' => []],
            $this->user, parent: $parent
        );

        $p = $mk( 'P', $this->root()->id );
        $a = $mk( 'A', $p->id );
        $a1 = $mk( 'A1', $a->id );
        $q = $mk( 'Q', $this->root()->id );

        // a child listed before its parent and a separate root are each saved once in tree order
        $saved = Pages::bulk( [$a1->id, $p->id, $q->id], ['title' => 'Renamed'], $this->user, descendants: true );

        $this->assertSame( [$p->id, $a->id, $a1->id, $q->id], $saved->ids );
        $this->assertSame( 2, PageView::findOrFail( $a1->id )->versions()->count() );
    }


    public function testBulkPageUsesScoutQueue()
    {
        $page = $this->page( [['type' => 'heading', 'data' => ['title' => 'Hi']]] );

        config( ['scout.driver' => 'cms', 'scout.queue' => true] );
        Queue::fake();

        Pages::bulk( [$page->id], ['title' => 'Renamed'], $this->user );

        Queue::assertPushed( IndexModels::class, 1 );
        Queue::assertPushed( IndexModels::class, fn( $job ) => $job->model === PageView::class
            && $job->ids === [$page->variant_id] && $job->keys );
    }


    public function testBulkPageQueuesOnePruneBatch()
    {
        $pages = [$this->page( [] ), $this->page( [] )];
        config( ['scout.queue' => true] );
        Queue::fake();

        Pages::bulk( collect( $pages )->pluck( 'id' )->all(), ['title' => 'Renamed'], $this->user );

        Queue::assertPushed( PruneVersions::class, 1 );
        Queue::assertPushed( PruneVersions::class, fn( $job ) => $job->model === PageView::class
            && $job->ids === collect( $pages )->pluck( 'variant_id' )->sort()->values()->all() );
    }


    public function testBulkFileQueuesOnePruneBatch()
    {
        $files = File::limit( 2 )->get();
        config( ['scout.queue' => true] );
        Queue::fake();

        FileResource::bulk( $files->modelKeys(), ['lang' => 'de'], $this->user );

        Queue::assertPushed( PruneVersions::class, 1 );
        Queue::assertPushed( PruneVersions::class, fn( $job ) => $job->model === File::class
            && $job->ids === collect( $files->modelKeys() )->sort()->values()->all() );
    }


    public function testBulkFileKeepsOthersIfOneFails()
    {
        ( new File() )->forceFill( ['id' => Str::uuid7()->toString(), 'name' => 'third', 'mime' => 'image/png', 'path' => 'https://example.com/a.png', 'previews' => []] )->add( 'test' );
        $files = File::orderBy( 'id' )->limit( 3 )->get();
        $ids = $files->reverse()->values()->modelKeys();
        $latest = $files->pluck( 'latest_id', 'id' );
        $failed = $ids[1];

        \Illuminate\Support\Facades\Exceptions::fake();
        \Aimeos\Cms\Models\Version::creating( function( $version ) use ( $failed ) {
            if( $version->versionable_id === $failed ) {
                throw new \RuntimeException( 'Test failure' );
            }
        } );

        $saved = FileResource::bulk( $ids, ['name' => 'Bulk'], $this->user );

        // the files are saved once in the passed order and the failure is reported once
        $this->assertSame( [$ids[0], $ids[2]], $saved->ids );
        $this->assertSame( 1, $saved->failed );
        $this->assertSame( $latest[$failed], File::findOrFail( $failed )->latest_id );
        \Illuminate\Support\Facades\Exceptions::assertReportedCount( 1 );

        foreach( $saved->ids as $id ) {
            $this->assertSame( $saved->latest[$id], File::findOrFail( $id )->latest_id );
            $this->assertSame( 'Bulk', File::findOrFail( $id )->latest->data->name );
        }
    }


    public function testBulkFileLocked()
    {
        $data = ['mime' => 'image/png', 'path' => 'https://example.com/a.png', 'previews' => []];
        $ids = array_map( fn( $i ) => (string) ( new File() )->forceFill( ['id' => Str::uuid7()->toString(), 'name' => 'f' . $i] + $data )->add( 'test' )->id, range( 1, 51 ) );
        $lock = \Illuminate\Support\Facades\Cache::lock( 'cms_storage_' . hash( 'sha256', \Aimeos\Cms\Tenancy::value() ), 300 );

        \Illuminate\Support\Facades\Exceptions::fake();
        \Illuminate\Support\Sleep::fake( syncWithCarbon: true );
        $this->assertTrue( $lock->get() );

        try {
            $time = now();
            $saved = FileResource::bulk( $ids, ['name' => 'Bulk'], $this->user );

            // waits once for all files instead of once per file or chunk
            $this->assertSame( 51, $saved->failed );
            $this->assertLessThan( 60, $time->diffInSeconds( now() ) );
            \Illuminate\Support\Facades\Exceptions::assertReportedCount( 1 );
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
            \Illuminate\Support\Sleep::fake( false );
            $lock->forceRelease();
        }
    }


    public function testBulkFileLockedLater()
    {
        $data = ['mime' => 'image/png', 'path' => 'https://example.com/a.png', 'previews' => []];
        $ids = array_map( fn( $i ) => (string) ( new File() )->forceFill( ['id' => Str::uuid7()->toString(), 'name' => 'f' . $i] + $data )->add( 'test' )->id, range( 1, 51 ) );
        $lock = \Illuminate\Support\Facades\Cache::lock( 'cms_storage_' . hash( 'sha256', \Aimeos\Cms\Tenancy::value() ), 300 );
        $count = 0;

        // taken by another process after the first chunk
        \Aimeos\Cms\Models\Version::created( function() use ( $lock, &$count ) {
            if( ++$count === 50 ) {
                $lock->forceRelease();
                $lock->get();
            }
        } );

        \Illuminate\Support\Facades\Exceptions::fake();
        \Illuminate\Support\Sleep::fake( syncWithCarbon: true );

        try {
            $saved = FileResource::bulk( $ids, ['name' => 'Bulk'], $this->user );

            // the result of the saved files isn't lost
            $this->assertSame( array_slice( $ids, 0, 50 ), $saved->ids );
            $this->assertSame( 1, $saved->failed );
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
            \Illuminate\Support\Sleep::fake( false );
            $lock->forceRelease();
        }
    }


    public function testBulkFileLockedInFallback()
    {
        $data = ['mime' => 'image/png', 'path' => 'https://example.com/a.png', 'previews' => []];
        $ids = array_map( fn( $i ) => (string) ( new File() )->forceFill( ['id' => Str::uuid7()->toString(), 'name' => 'f' . $i] + $data )->add( 'test' )->id, range( 1, 5 ) );
        $lock = \Illuminate\Support\Facades\Cache::lock( 'cms_storage_' . hash( 'sha256', \Aimeos\Cms\Tenancy::value() ), 600 );
        $count = 0;

        // the chunk fails at its last file, another process takes the lock after the first file saved alone
        \Aimeos\Cms\Models\Version::created( function( $version ) use ( $ids, $lock, &$count ) {
            if( ++$count === 5 ) {
                throw new \RuntimeException( 'Test failure' );
            }
            if( $count === 6 ) {
                $lock->forceRelease();
                $lock->get();
            }
        } );

        \Illuminate\Support\Facades\Exceptions::fake();
        \Illuminate\Support\Sleep::fake( syncWithCarbon: true );

        try {
            $time = now();
            $saved = FileResource::bulk( $ids, ['name' => 'Bulk'], $this->user );

            // the saved file is kept and only the next one and the clean up wait for the lock
            $this->assertSame( [$ids[0]], $saved->ids );
            $this->assertSame( 4, $saved->failed );
            $this->assertLessThan( 90, $time->diffInSeconds( now() ) );
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
            \Illuminate\Support\Sleep::fake( false );
            $lock->forceRelease();
        }
    }


    public function testFilesSavedOnceIfAfterCommitFails()
    {
        $ids = File::limit( 2 )->get()->modelKeys();
        $db = \Aimeos\Cms\DB::connection();
        $count = fn() => \Aimeos\Cms\Models\Version::whereIn( 'versionable_id', $ids )->count();
        $before = $count();

        // callbacks of nested transactions are executed first
        \Aimeos\Cms\Models\Version::created( fn() => $db->transaction( fn() => $db->afterCommit( fn() => throw new \RuntimeException( 'Test failure' ) ) ) );
        \Illuminate\Support\Facades\Exceptions::fake();

        $saved = FileResource::bulk( $ids, ['name' => 'Bulk'], $this->user );
        $this->assertSame( [$ids, 0], [$saved->ids, $saved->failed] );
        $this->assertSame( $before + 2, $count() );

        $this->assertCount( 2, FileResource::saveMany( array_fill_keys( $ids, ['name' => 'Many'] ), $this->user ) );
        $this->assertSame( $before + 4, $count() );
        \Illuminate\Support\Facades\Exceptions::assertReportedCount( 2 );
    }


    public function testDropFilesThrowsIfAfterCommitFails()
    {
        $file = File::firstOrFail();
        $db = \Aimeos\Cms\DB::connection();
        $done = false;

        // later callbacks like cleaning up the storage are skipped then, so users must be informed
        $db->beforeExecuting( function( $query ) use ( $db, &$done ) {
            if( !$done && str_starts_with( $query, 'update' ) ) {
                $done = true;
                $db->afterCommit( fn() => throw new \RuntimeException( 'Test failure' ) );
            }
        } );

        $this->assertThrows( fn() => FileResource::dropMany( [$file->id], $this->user ), \RuntimeException::class, 'Test failure' );
    }


    public function testSavePageLocksVariantFirst()
    {
        $page = $this->root();
        $db = \Aimeos\Cms\DB::connection();

        $db->flushQueryLog();
        $db->enableQueryLog();
        Pages::save( $page->id, ['title' => 'Locked'], $this->user );
        $queries = array_column( $db->getQueryLog(), 'query' );
        $db->disableQueryLog();

        // before the latest version is read, SQLite has no row locks
        // and without the page because its lock would cause deadlocks if the source is changed
        $this->assertStringContainsString( 'cms_page_variants', $queries[1] );
        $this->assertStringNotContainsString( 'cms_pages', $queries[1] );
        $this->assertStringNotContainsString( 'cms_page_view', $queries[0] . $queries[1] );

        if( in_array( $db->getDriverName(), ['mysql', 'mariadb', 'pgsql'] ) ) {
            $this->assertStringContainsString( 'for update', $queries[1] );
        }
    }


    public function testBulkFileStatements()
    {
        $data = ['mime' => 'image/png', 'path' => 'https://example.com/a.png', 'previews' => []];
        $ids = array_map( fn( $i ) => (string) ( new File() )->forceFill( ['id' => Str::uuid7()->toString(), 'name' => 'f' . $i] + $data )->add( 'test' )->id, range( 1, 100 ) );
        Queue::fake();

        // per 50 files: files and latest versions; per file: new version and update
        $this->expectsDatabaseQueryCount( 204, config( 'cms.db', 'sqlite' ) );
        FileResource::bulk( $ids, ['name' => 'Bulk'], $this->user );
    }


    public function testSaveManyFiles()
    {
        [$first, $second] = File::limit( 2 )->get()->all();
        $trashed = ( new File() )->forceFill( ['id' => Str::uuid7()->toString(), 'name' => 'trashed.jpg', 'mime' => 'image/jpeg', 'path' => 'https://example.com/a.jpg', 'previews' => []] )->add( 'test' );
        FileResource::save( $first->id, ['description' => ['en' => 'Old', 'de' => 'Alt'], 'name' => 'draft.jpg'], $this->user );
        $trashed->delete();

        $saved = FileResource::saveMany( [
            strtoupper( $first->id ) => ['description' => ['en' => 'Beach', 'de' => 'Strand']],
            $second->id => ['name' => 'harbour.jpg', 'lang' => 'de'],
            $trashed->id => ['meta' => ['focus' => [30, 60]]],
            Str::uuid7()->toString() => ['name' => 'Missing'],
            'invalid' => ['name' => 'Invalid'],
        ], $this->user );

        $this->assertEqualsCanonicalizing( [$first->id, $second->id, $trashed->id], $saved->pluck( 'id' )->all() );

        $latest = fn( File $file ) => File::withTrashed()->with( 'latest' )->findOrFail( $file->id )->latest;

        // other values of the draft are kept
        $this->assertEquals( (object) ['en' => 'Beach', 'de' => 'Strand'], $latest( $first )->aux->description );
        $this->assertSame( 'draft.jpg', $latest( $first )->data->name );
        $this->assertSame( ['harbour.jpg', 'de'], [$latest( $second )->data->name, $latest( $second )->lang] );
        $this->assertSame( [30, 60], $latest( $trashed )->data->meta->focus );
        $this->assertSame( [false, 'editor@testbench'], [$latest( $second )->published, $latest( $second )->editor] );
        $this->assertSame( $latest( $first )->id, $saved->firstWhere( 'id', $first->id )->latest_id );
    }


    public function testSaveManyFilesMergesConflicts()
    {
        [$first, $second] = File::limit( 2 )->get()->all();
        $base = FileResource::save( $first->id, ['name' => 'base.jpg', 'description' => ['en' => 'Beach']], $this->user )->latest_id;
        $other = FileResource::save( $first->id, ['name' => 'other.jpg', 'description' => ['en' => 'Beach', 'fr' => 'Plage']], $this->user );

        $saved = FileResource::saveMany( [
            $first->id => ['description' => ['en' => 'Beach', 'de' => 'Strand']],
            $second->id => ['name' => 'harbour.jpg'],
        ], $this->user, [strtoupper( $first->id ) => $base, $second->id => $second->latest_id] )->keyBy( 'id' );

        // same result as saving the file alone
        $latest = File::findOrFail( $first->id )->latest;
        $this->assertSame( 'other.jpg', $latest->data->name );
        $this->assertEquals( (object) ['en' => 'Beach', 'fr' => 'Plage', 'de' => 'Strand'], $latest->aux->description );

        $changed = $saved[$first->id]->changed;
        $this->assertSame( $other->latest->editor, $changed['editor'] );
        $this->assertSame( $latest->id, $changed['latest']['id'] );
        $this->assertArrayHasKey( 'description', $changed['aux'] );
        $this->assertNull( $saved[$second->id]->changed );
    }


    public function testSaveManyFilesStatements()
    {
        $data = ['mime' => 'image/png', 'path' => 'https://example.com/a.png', 'previews' => []];
        $ids = array_map( fn( $i ) => (string) ( new File() )->forceFill( ['id' => Str::uuid7()->toString(), 'name' => 'f' . $i] + $data )->add( 'test' )->id, range( 1, 100 ) );
        Queue::fake();

        // files and latest versions at once, the new version and the update of each file
        $this->expectsDatabaseQueryCount( 202, config( 'cms.db', 'sqlite' ) );
        FileResource::saveMany( array_map( fn( $id ) => ['name' => $id], array_combine( $ids, $ids ) ), $this->user );

        // pruned in batches
        Queue::assertPushed( PruneVersions::class, 2 );
    }


    public function testSaveManyFilesAllOrNothing()
    {
        [$first, $second] = File::limit( 2 )->get()->all();

        foreach( [['name' => str_repeat( 'a', 256 )], ['path' => 'other.jpg'], ['meta' => ['focus' => [200, 0]]]] as $input )
        {
            $this->assertThrows( fn() => FileResource::saveMany( [$first->id => ['name' => 'New'], $second->id => $input], $this->user ), InvalidInputException::class );
            $this->assertSame( $first->latest_id, File::findOrFail( $first->id )->latest_id );
        }

        $this->user->cmsperms = ['file:view'];
        $this->assertThrows( fn() => FileResource::saveMany( [$first->id => ['name' => 'New']], $this->user ), PermissionException::class );
        $this->assertCount( 0, Permission::system( fn() => FileResource::saveMany( [] ) ) );
    }


    public function testSaveManyFilesKeepsStoredTexts()
    {
        [$first, $second] = File::limit( 2 )->get()->all();
        $long = str_repeat( 'a', 10001 );
        $first->latest->forceFill( ['aux' => ['description' => ['en' => $long]]] )->saveQuietly();

        // unchanged texts stored before they were limited are accepted like in save()
        $saved = FileResource::saveMany( [$first->id => ['description' => ['en' => $long, 'de' => 'Neu']], $second->id => ['name' => 'New']], $this->user );
        $this->assertCount( 2, $saved );
        $this->assertSame( 'Neu', File::findOrFail( $first->id )->latest->aux->description->de );

        // but not new ones
        $latest = File::findOrFail( $second->id )->latest_id;
        $input = [$second->id => ['name' => 'Other'], $first->id => ['description' => ['de' => $long]]];
        $this->assertThrows( fn() => FileResource::saveMany( $input, $this->user ), InvalidInputException::class );
        $this->assertSame( $latest, File::findOrFail( $second->id )->latest_id );
    }


    public function testSaveManyFilesAnnouncesOnce()
    {
        $files = File::limit( 2 )->get();
        Event::fake( [Bulk::class, Saved::class] );

        $saved = FileResource::saveMany( $files->mapWithKeys( fn( File $file ) => [$file->id => ['name' => $file->id]] )->all(), $this->user );

        Event::assertNotDispatched( Saved::class );
        Event::assertDispatchedTimes( Bulk::class, 1 );
        Event::assertDispatched( Bulk::class, fn( Bulk $event ) => $event->contentType === 'file' && $event->action === 'saved'
            && $event->latest == $saved->pluck( 'latest_id', 'id' )->all() );

        FileResource::saveMany( [$files[0]->id => ['name' => 'Single']], $this->user );
        Event::assertDispatched( Saved::class, fn( Saved $event ) => $event->id === $files[0]->id && $event->data['name'] === 'Single' && !$event->published );
    }


    public function testSaveManyFilesIndexed()
    {
        $file = File::firstOrFail();
        config( ['scout.driver' => 'cms', 'scout.queue' => true] );
        Queue::fake();

        FileResource::saveMany( [$file->id => ['name' => 'New']], $this->user );
        Queue::assertPushed( IndexModels::class, fn( $job ) => $job->model === File::class && $job->ids === [$file->id] );
    }


    public function testScoutQueueDefersModelLoading()
    {
        $page = PageView::firstOrFail();
        config( ['scout.driver' => 'cms', 'scout.queue' => true] );
        Queue::fake();

        $this->expectsDatabaseQueryCount( 0 );

        Scout::index( PageView::class, [$page->id] );

        Queue::assertPushed( IndexModels::class, fn( $job ) => $job->model === PageView::class && $job->ids === [$page->id] );
    }


    public function testScoutDeferIndexesCollectedModelsAtOnce()
    {
        config( ['scout.driver' => 'cms', 'scout.queue' => true] );
        $queue = Queue::fake();

        Scout::defer( function() {
            Scout::index( PageView::class, ['a', 'b'], keys: true );
            Scout::index( PageView::class, ['b', 'c'], keys: true );
            Scout::index( File::class, ['f'] );

            Queue::assertNothingPushed();
            Scout::flush();
            Queue::assertPushed( IndexModels::class, 2 );

            Scout::index( PageView::class, ['d'], keys: true );
            Scout::defer( fn() => Scout::index( File::class, ['g'] ) );
            Queue::assertPushed( IndexModels::class, 2 );
        } );

        Scout::flush();
        Scout::index( File::class, ['h'] );

        $jobs = $queue->pushed( IndexModels::class )->map( fn( IndexModels $job ) => [$job->model, $job->ids, $job->keys] )->all();
        config( ['scout.driver' => 'collection', 'scout.queue' => false] );

        $this->assertEquals( [
            [PageView::class, ['a', 'b', 'c'], true],
            [File::class, ['f'], false],
            [PageView::class, ['d'], true],
            [File::class, ['g'], false],
            [File::class, ['h'], false],
        ], $jobs );
    }


    public function testIndexJobUsesCapturedTenant()
    {
        $page = $this->page( [['type' => 'heading', 'data' => ['title' => 'Indexed']]] );
        $tenant = Tenancy::value();
        $loaded = [];
        PageView::retrieved( function( PageView $page ) use ( &$loaded ) {
            $loaded[] = $page->tenant_id;
        } );
        $this->app->instance( Tenancy::class, new Tenancy( 'other' ) );
        config( ['scout.driver' => 'cms'] );

        ( new IndexModels( PageView::class, [$page->id], $tenant ) )->handle();

        $this->assertSame( 'other', Tenancy::value() );
        $this->assertContains( $tenant, $loaded );
        $this->assertNotContains( 'other', $loaded );
    }


    public function testLifecycleUsesOneScoutBatch()
    {
        $ids = [];

        Element::withoutSyncingToSearch( function() use ( &$ids ) {
            foreach( range( 1, 2 ) as $num ) {
                $element = Elements::add( [
                    'lang' => 'en', 'type' => 'text', 'name' => 'Lifecycle ' . $num,
                    'data' => ['text' => 'Lifecycle'],
                ], $this->user );
                $ids[] = $element->id;
            }
        } );

        config( ['scout.driver' => 'cms', 'scout.queue' => true, 'scout.soft_delete' => true] );

        Queue::fake();
        Elements::publishMany( $ids, $this->user );
        Queue::assertPushed( IndexModels::class, 1 );

        Queue::fake();
        Elements::dropMany( $ids, $this->user );
        Queue::assertPushed( IndexModels::class, 1 );

        Queue::fake();
        Elements::restoreMany( $ids, $this->user );
        Queue::assertPushed( IndexModels::class, 1 );

        Queue::fake();
        Elements::purgeMany( $ids, $this->user );
        Queue::assertPushed( RemoveFromSearch::class, 1 );
    }


    public function testFlatLifecycleUsesOneModelWritePerChunk()
    {
        Elements::add( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Second lifecycle element',
            'data' => ['text' => 'Lifecycle'],
        ], $this->user );
        Queue::fake();
        $ids = [];

        foreach( [Element::class => Elements::class, File::class => FileResource::class] as $model => $resource )
        {
            $ids[$resource] = $model::limit( 2 )->pluck( 'id' )->all();
            $this->assertCount( 2, $ids[$resource] );
        }

        $this->expectsDatabaseQueryCount( 21 );

        foreach( $ids as $resource => $modelIds ) {
            $resource::dropMany( $modelIds, $this->user );
            $resource::restoreMany( $modelIds, $this->user );
            $resource::purgeMany( $modelIds, $this->user );
        }
    }


    public function testPendingEvents()
    {
        $events = [];

        Event::listen( [Dropping::class, Restoring::class, Purging::class], function( Pending $event ) use ( &$events ) {
            $model = ['page' => PageView::class, 'element' => Element::class, 'file' => File::class][$event->contentType];
            // the items aren't changed yet
            $trashed = $model::withTrashed()->findOrFail( $event->ids[0] )->deleted_at !== null;
            $events[] = [$event::class, $trashed, $event->type()->value, $event->ids, $event->editor, $event->tenant];
        } );

        foreach( $this->pending() as $type => [$resource, , $id] )
        {
            $resource::dropMany( [$id], $this->user, ['id'] );
            // trashed already
            $resource::drop( $id, $this->user );
            $resource::restoreMany( [$id], $this->user, ['id'] );
            // not trashed any more
            $resource::restore( $id, $this->user );
            $resource::purgeMany( [$id], $this->user, ['id'] );

            $rest = [$type, [$id], Utils::editor( $this->user ), Tenancy::value()];
            $this->assertEquals( [[Dropping::class, false, ...$rest], [Restoring::class, true, ...$rest], [Purging::class, false, ...$rest]], $events );
            $events = [];
        }
    }


    public function testPendingEventsRejected()
    {
        $rejected = null;

        Event::listen( [Dropping::class, Restoring::class, Purging::class], function( Pending $event ) use ( &$rejected ) {
            if( $event::class === $rejected ) {
                throw new ConflictException( 'Rejected' );
            }
        } );

        foreach( $this->pending() as [$resource, $model, $id] )
        {
            $rejected = Dropping::class;
            $this->assertThrows( fn() => $resource::drop( $id, $this->user ), ConflictException::class, 'Rejected' );
            $this->assertNull( $model::findOrFail( $id )->deleted_at );

            $rejected = Purging::class;
            $this->assertThrows( fn() => $resource::purge( $id, $this->user ), ConflictException::class, 'Rejected' );
            $this->assertNotNull( $model::findOrFail( $id )->latest );

            $resource::drop( $id, $this->user );

            $rejected = Restoring::class;
            $this->assertThrows( fn() => $resource::restore( $id, $this->user ), ConflictException::class, 'Rejected' );
            $this->assertNotNull( $model::withTrashed()->findOrFail( $id )->deleted_at );
        }
    }


    public function testPendingEventsOfVariants()
    {
        $id = (string) Pages::add( ['lang' => 'en', 'name' => 'Variants', 'title' => 'Variants', 'path' => 'pending-variants'], $this->user )->id;
        Variants::add( $id, 'de', $this->user );
        $events = [];
        $rejected = null;

        Event::listen( [Dropping::class, Restoring::class, Purging::class], function( Pending $event ) use ( &$events, &$rejected ) {
            if( $event::class === $rejected ) {
                throw new ConflictException( 'Rejected' );
            }
            $events[] = [$event::class, $event->contentType, $event->ids, $event->lang];
        } );

        $variant = fn() => PageVariant::withTrashed()->where( 'page_id', $id )->where( 'lang', 'de' )->firstOrFail();

        $rejected = Dropping::class;
        $this->assertThrows( fn() => Variants::drop( $id, 'de', $this->user ), ConflictException::class, 'Rejected' );
        $this->assertNull( $variant()->deleted_at );

        $rejected = Restoring::class;
        Variants::drop( $id, 'de', $this->user );
        $this->assertThrows( fn() => Variants::restore( $id, 'de', $this->user ), ConflictException::class, 'Rejected' );
        $this->assertNotNull( $variant()->deleted_at );

        $rejected = Purging::class;
        Variants::restore( $id, 'de', $this->user );
        $this->assertThrows( fn() => Variants::purge( $id, 'de', $this->user ), ConflictException::class, 'Rejected' );
        $this->assertNotNull( $variant() );

        $rejected = null;
        Variants::purge( $id, 'de', $this->user );

        $this->assertEquals( [
            [Dropping::class, 'page', [$id], 'de'],
            [Restoring::class, 'page', [$id], 'de'],
            [Purging::class, 'page', [$id], 'de'],
        ], $events );
    }


    public function testPublishingEvent()
    {
        [$page, $file] = $this->draft();
        $events = [];

        Event::listen( Publishing::class, function( Publishing $event ) use ( &$events ) {
            $this->assertFalse( (bool) Version::findOrFail( current( $event->versions ) )->published );
            $events[] = [$event->contentType, $event->ids, $event->versions, $event->lang, $event->at, $event->editor, $event->tenant];
        } );

        $rest = [Utils::editor( $this->user ), Tenancy::value()];
        $versions = [(string) $page->id => (string) $page->latest_id];
        $at = now()->addDay()->format( 'Y-m-d H:i:s' );

        Pages::publish( $page->id, $this->user, $at );
        $this->assertEquals( [['page', [$page->id], $versions, 'en', $at, ...$rest]], $events );

        // the file is published together with the page
        $events = [];
        Pages::publish( $page->id, $this->user );
        $this->assertEquals( [
            ['file', [$file->id], [(string) $file->id => (string) $file->latest_id], null, null, ...$rest],
            ['page', [$page->id], $versions, 'en', null, ...$rest],
        ], $events );

        // published already
        $events = [];
        Pages::publish( $page->id, $this->user );
        $this->assertEquals( [], $events );
    }


    public function testDroppingEventForRestoredSubpages()
    {
        $page = Pages::add( ['lang' => 'en', 'name' => 'Page', 'title' => 'Page', 'path' => 'dropping-page'], $this->user );
        $sub = Pages::add( ['lang' => 'en', 'name' => 'Sub', 'title' => 'Sub', 'path' => 'dropping-sub'], $this->user, parent: $page->id );
        $events = [];

        Pages::drop( $page->id, $this->user );
        Event::listen( Dropping::class, function( Dropping $event ) use ( &$events ) {
            $events[] = $event->ids;
        } );

        // nothing is changed
        Pages::drop( $page->id, $this->user );
        $this->assertEquals( [], $events );

        // the subpage is trashed again
        Pages::restore( $sub->id, $this->user );
        Pages::drop( $page->id, $this->user );
        $this->assertEquals( [[$page->id]], $events );
        $this->assertNull( PageView::find( $sub->id ) );
    }


    public function testPublishedItemsOfAllTypesAnnouncedIfListenerFails()
    {
        [$page, $file] = $this->draft();
        $ids = [];

        Event::listen( Published::class, function( Published $event ) use ( &$ids ) {
            $ids[] = $event->id;

            if( count( $ids ) === 1 ) {
                throw new \RuntimeException( 'Listener failed' );
            }
        } );

        $this->assertThrows( fn() => Pages::publish( $page->id, $this->user ), \RuntimeException::class, 'Listener failed' );
        $this->assertEqualsCanonicalizing( [(string) $page->id, (string) $file->id], $ids );
        $this->assertTrue( (bool) PageView::findOrFail( $page->id )->latest?->published );
    }


    public function testPublishingEventSeparatesLanguages()
    {
        $ids = [];

        foreach( ['en', 'de'] as $lang ) {
            $ids[$lang] = (string) Pages::add( ['lang' => $lang, 'name' => $lang, 'title' => $lang, 'path' => 'publishing-' . $lang], $this->user )->id;
        }

        $events = [];
        Event::listen( Publishing::class, function( Publishing $event ) use ( &$events ) {
            $events[$event->lang] = $event->ids;
        } );

        // the published pages are announced for all languages even if a listener fails
        $langs = [];
        Event::listen( Bulk::class, function( Bulk $event ) use ( &$langs ) {
            $langs[] = current( $event->langs );

            if( count( $langs ) === 1 ) {
                throw new \RuntimeException( 'Listener failed' );
            }
        } );

        $this->assertThrows( fn() => Pages::publishMany( array_values( $ids ), $this->user ), \RuntimeException::class, 'Listener failed' );
        $this->assertEquals( ['en' => [$ids['en']], 'de' => [$ids['de']]], $events );
        $this->assertEqualsCanonicalizing( ['en', 'de'], $langs );
    }


    public function testPublishingRejected()
    {
        [$page, $file] = $this->draft();
        $type = 'page';

        Event::listen( Publishing::class, function( Publishing $event ) use ( &$type ) {
            if( $event->contentType === $type ) {
                throw new ConflictException( 'Rejected' );
            }
        } );

        $this->assertThrows( fn() => Pages::publish( $page->id, $this->user, now()->addDay()->format( 'Y-m-d H:i:s' ) ), ConflictException::class, 'Rejected' );
        $this->assertNull( Version::findOrFail( $page->latest_id )->publish_at );

        // neither the page nor its file is published, regardless which one is rejected
        foreach( ['page', 'file'] as $type )
        {
            $this->assertThrows( fn() => Pages::publish( $page->id, $this->user ), ConflictException::class, 'Rejected' );
            $this->assertEquals( 0, Version::whereIn( 'id', [$page->latest_id, $file->latest_id] )->where( 'published', true )->count() );
        }
    }


    public function testPublishingListenerErrorDoesntStopOtherVersions()
    {
        $ids = [];

        foreach( ['A', 'B', 'C'] as $num => $name )
        {
            $ids[$name] = (string) Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => $name, 'data' => ['text' => $name]], $this->user )->id;
            Elements::publish( $ids[$name], $this->user, now()->addMinutes( $num + 1 )->format( 'Y-m-d H:i:s' ) );
        }

        $this->travel( 10 )->minutes();
        $announced = [];

        Event::listen( Publishing::class, function( Publishing $event ) use ( $ids ) {
            if( $event->ids === [$ids['B']] ) {
                throw new \TypeError( 'Listener failed' );
            }
        } );
        Event::listen( Bulk::class, function( Bulk $event ) use ( &$announced ) {
            array_push( $announced, ...$event->ids );
        } );

        Exceptions::fake();
        $this->artisan( 'cms:publish' )->assertExitCode( 1 );
        Exceptions::assertReported( \TypeError::class );

        $live = array_filter( $ids, fn( $id ) => (bool) Element::findOrFail( $id )->latest?->published );
        $this->assertEquals( ['A', 'C'], array_keys( $live ) );
        $this->assertEqualsCanonicalizing( [$ids['A'], $ids['C']], array_values( array_intersect( $announced, $ids ) ) );
    }


    public function testPublishingInsertedVersionReplacesRejectedScheduledVersion()
    {
        $id = (string) Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Old', 'data' => ['text' => 'Old']], $this->user )->id;
        Elements::publish( $id, $this->user, now()->addMinute()->format( 'Y-m-d H:i:s' ) );
        $this->travel( 2 )->minutes();

        // not published by the scheduler yet, versions of importers are inserted as published
        DB::transaction( function() use ( $id ) {
            $element = Element::findOrFail( $id );
            $version = $element->newDraft( ['lang' => 'en', 'editor' => 'import', 'published' => true, 'data' => ['lang' => 'en', 'type' => 'text', 'name' => 'New'], 'aux' => ['data' => ['text' => 'New']]] );
            $version->publishing = true;
            $element->publish( $version );
        } );

        $this->assertEquals( 'New', Element::findOrFail( $id )->name );
        $this->artisan( 'cms:publish' )->assertExitCode( 0 );
        $this->assertEquals( 'New', Element::findOrFail( $id )->name );
    }


    public function testPublishingReplacesRejectedScheduledVersion()
    {
        $add = fn( string $name ) => (string) Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => $name, 'data' => ['text' => $name]], $this->user )->id;
        [$id, $other, $later] = [$add( 'Old' ), $add( 'Other' ), $add( 'Later' )];

        Elements::publishMany( [$id, $other], $this->user, now()->addMinute()->format( 'Y-m-d H:i:s' ) );
        Elements::publish( $later, $this->user, now()->addDay()->format( 'Y-m-d H:i:s' ) );
        $this->travel( 2 )->minutes();

        $reject = true;
        Event::listen( Publishing::class, function( Publishing $event ) use ( &$reject, $id, $other ) {
            if( $reject && array_intersect( $event->ids, [$id, $other] ) ) {
                throw new ConflictException( 'Rejected' );
            }
        } );

        $this->artisan( 'cms:publish' )->assertExitCode( 1 );
        $reject = false;

        foreach( [$id => 'New', $later => 'Newer'] as $key => $name ) {
            Elements::save( $key, ['name' => $name], $this->user );
            Elements::publish( $key, $this->user );
        }

        // the rejected version doesn't replace the newer one, those of other items are published
        $this->artisan( 'cms:publish' )->assertExitCode( 0 );
        $this->assertEquals( 'New', Element::findOrFail( $id )->name );
        $this->assertEquals( 'Other', Element::findOrFail( $other )->name );

        // versions which aren't due yet stay scheduled
        $this->assertEquals( 'Newer', Element::findOrFail( $later )->name );
        $this->assertEquals( 1, Version::where( 'versionable_id', $later )->where( 'published', false )->whereNotNull( 'publish_at' )->count() );
    }


    public function testPublishingRejectedForScheduledVersion()
    {
        [$page] = $this->draft();
        Pages::publish( $page->id, $this->user, now()->addMinute()->format( 'Y-m-d H:i:s' ) );
        $this->travel( 2 )->minutes();

        $reject = true;
        $events = [];
        Event::listen( Publishing::class, function( Publishing $event ) use ( &$events, &$reject, $page ) {
            // other pages are scheduled by the seeder
            if( $event->ids === [(string) $page->id] )
            {
                $events[] = [$event->ids, $event->at, $event->editor];

                if( $reject ) {
                    throw new ConflictException( 'Rejected' );
                }
            }
        } );

        $this->artisan( 'cms:publish' )->assertExitCode( 1 );
        $this->assertFalse( (bool) Version::findOrFail( $page->latest_id )->published );

        // tried again by the next run
        $reject = false;
        $this->artisan( 'cms:publish' )->assertExitCode( 0 );
        $this->assertTrue( (bool) Version::findOrFail( $page->latest_id )->published );

        $event = [[(string) $page->id], null, Utils::editor( $this->user )];
        $this->assertEquals( [$event, $event], $events );
    }


    public function testPurgeElementsDeletesVersions()
    {
        $add = fn( string $name ) => (string) Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => $name, 'data' => ['text' => 'Text']], $this->user )->id;
        $ids = [$add( 'A' ), $add( 'B' ), $add( 'C' )];
        $kept = $add( 'Kept' );
        $events = [];

        Event::listen( Purged::class, function( Purged $event ) use ( &$events ) {
            $events[] = [$event->contentType, $event->id, $event->published];
        } );

        Elements::publish( $ids[2], $this->user );
        Elements::purge( $ids[2], $this->user );
        Elements::purgeMany( array_slice( $ids, 0, 2 ), $this->user );

        $this->assertEquals( [['element', $ids[2], true]], $events );
        $this->assertEquals( [$kept], Version::whereIn( 'versionable_id', [...$ids, $kept] )->pluck( 'versionable_id' )->all() );
    }


    public function testPurgeFilesAllOrNothing()
    {
        $ids = File::limit( 2 )->pluck( 'id' )->map( strval( ... ) )->all();
        $this->assertCount( 2, $ids );

        $fail = true;
        DB::listen( function( $query ) use ( &$fail ) {
            if( $fail && str_starts_with( $query->sql, 'delete' ) && str_contains( $query->sql, 'cms_files' ) ) {
                throw new \RuntimeException( 'Database failed' );
            }
        } );

        $this->assertThrows( fn() => FileResource::purgeMany( $ids, $this->user ), \RuntimeException::class, 'Database failed' );
        $this->assertEquals( 2, File::whereIn( 'id', $ids )->count() );
        $this->assertEquals( 2, File::whereIn( 'id', $ids )->has( 'latest' )->count() );

        // announced too if only one of the files exists
        $fail = false;
        $events = [];
        Event::listen( Bulk::class, function( Bulk $event ) use ( &$events ) {
            $events[] = [$event->action, $event->ids];
        } );

        FileResource::purgeMany( [$ids[0], (string) Str::uuid7()], $this->user );
        $this->assertEquals( [['purged', [$ids[0]]]], $events );
    }


    public function testRestoringRejectedLaterRestoresNothing()
    {
        $ids = [];

        for( $num = 0; $num < 101; $num++ ) {
            $ids[] = (string) Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Element ' . $num, 'data' => ['text' => 'Text']], $this->user )->id;
        }

        Elements::dropMany( $ids, $this->user );
        $sizes = [];

        Event::listen( Restoring::class, function( Restoring $event ) use ( &$sizes ) {
            $sizes[] = count( $event->ids );

            if( count( $sizes ) === 2 ) {
                throw new ConflictException( 'Rejected' );
            }
        } );

        $this->assertThrows( fn() => Elements::restoreMany( $ids, $this->user ), ConflictException::class );
        $this->assertEquals( [100, 1], $sizes );
        $this->assertEquals( 101, Element::onlyTrashed()->whereIn( 'id', $ids )->count() );
    }


    public function testSingleLifecycle()
    {
        Queue::fake();

        $element = Element::where( 'type', 'footer' )->firstOrFail();

        $dropped = Elements::drop( $element->id, $this->user );
        $this->assertEquals( $element->id, $dropped->id );
        $this->assertNotNull( $dropped->deleted_at );

        $restored = Elements::restore( $element->id, $this->user );
        $this->assertEquals( $element->id, $restored->id );
        $this->assertNull( $restored->deleted_at );

        $page = PageView::whereNotNull( 'parent_id' )->firstOrFail();

        $this->assertEquals( $page->id, Pages::drop( $page->id, $this->user )->id );
        $this->assertEquals( $page->id, Pages::purge( $page->id, $this->user )->id );
        $this->assertNull( PageView::withTrashed()->find( $page->id ) );
    }


    public function testSingleLifecycleNotFound()
    {
        Queue::fake();

        $this->expectException( \Illuminate\Database\Eloquent\ModelNotFoundException::class );
        FileResource::drop( Str::uuid7()->toString(), $this->user );
    }


    public function testFlatLifecycleProjectsRequestedFields()
    {
        Queue::fake();

        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $dropped = Elements::dropMany(
            [$element->id], $this->user, ['id', 'deleted_at'],
        )->firstOrFail();

        $this->assertArrayNotHasKey( 'data', $dropped->getAttributes() );
        $this->assertArrayNotHasKey( 'name', $dropped->getAttributes() );

        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $purged = FileResource::purgeMany( [$file->id], $this->user, ['id'] )->firstOrFail();

        $this->assertArrayHasKey( 'path', $purged->getAttributes() );
        $this->assertArrayHasKey( 'previews', $purged->getAttributes() );
        $this->assertArrayNotHasKey( 'description', $purged->getAttributes() );
        $this->assertArrayNotHasKey( 'transcription', $purged->getAttributes() );
    }


    public function testFlatLifecycleLocksIdsInGlobalOrder()
    {
        $ids = array_map(
            fn( int $num ) => sprintf( '00000000-0000-0000-0000-%012d', $num ),
            range( 1, 101 ),
        );
        $time = now();

        DB::connection( config( 'cms.db', 'sqlite' ) )->table( 'cms_elements' )->insert(
            array_map( fn( string $id ) => [
                'id' => $id,
                'tenant_id' => Tenancy::value(),
                'type' => 'text',
                'lang' => 'en',
                'name' => $id,
                'data' => '{}',
                'latest_id' => null,
                'editor' => 'test',
                'created_at' => $time,
                'updated_at' => $time,
                'deleted_at' => null,
            ], $ids ),
        );
        Queue::fake();

        $items = Elements::dropMany( array_reverse( $ids ), $this->user );

        $this->assertSame( $ids, $items->pluck( 'id' )->all() );
    }


    public function testPublishBatchesModelAndVersionWrites()
    {
        $ids = [];

        foreach( range( 1, 2 ) as $num ) {
            $element = Elements::add( [
                'lang' => 'en', 'type' => 'text', 'name' => 'Before ' . $num,
                'data' => ['text' => 'Before'],
            ], $this->user );
            Elements::save( $element->id, ['name' => 'After ' . $num], $this->user );
            $ids[] = $element->id;
        }

        Element::withoutSyncingToSearch( fn() => Element::whereIn( 'id', $ids )
            ->update( ['updated_at' => '2000-01-01 00:00:00'] ) );
        $this->expectsDatabaseQueryCount( 4 );

        $items = Elements::publishMany( $ids, $this->user );

        $this->assertSame( ['After 1', 'After 2'], $items->sortBy( 'name' )->pluck( 'name' )->all() );
    }


    public function testPublishSingleItems()
    {
        $page = $this->page( [] );
        Pages::save( $page->id, ['title' => 'Published'], $this->user );

        $element = Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Single', 'data' => ['text' => 'Text']], $this->user );
        $file = File::firstOrFail();
        FileResource::save( $file->id, ['name' => 'Published file'], $this->user );

        $this->assertEquals( 'Published', Pages::publish( $page->id, $this->user )->title );
        $this->assertEquals( 'Single', Elements::publish( $element->id, $this->user )->name );
        $this->assertEquals( 'Published file', FileResource::publish( $file->id, $this->user )->name );
        $this->assertTrue( (bool) PageView::findOrFail( $page->id )->latest?->published );
    }


    public function testPublishSingleMissing()
    {
        $this->expectException( \Illuminate\Database\Eloquent\ModelNotFoundException::class );
        Pages::publish( 'missing', $this->user );
    }


    public function testRelocateSingleMissing()
    {
        $this->expectException( \Illuminate\Database\Eloquent\ModelNotFoundException::class );
        FileResource::relocate( 'missing', 'private', $this->user );
    }


    public function testBulkReturnsResult()
    {
        $page = $this->page( [] );

        $result = Pages::bulk( [$page->id], ['title' => 'Renamed'], $this->user );

        $this->assertInstanceOf( BulkResult::class, $result );
        $this->assertSame( [$page->id], $result->ids );
        $this->assertSame( 0, $result->failed );
    }


    public function testExceptionTypes()
    {
        $page = $this->page( [] );

        $this->assertThrows( fn() => Pages::save( $page->id, ['lang' => 'zh-Hant-TW-x'], $this->user ), InvalidInputException::class );
        $this->assertThrows( fn() => Elements::bulk( [], ['type' => 'text'], $this->user ), InvalidInputException::class );
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $user = new \App\Models\User( ['name' => 'Restricted', 'cmsperms' => ['page:view', 'page:save']] );
        $content = [['type' => 'image', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]]];
        $this->assertThrows( fn() => Pages::save( $page->id, ['content' => $content], $user ), PermissionException::class );
        Variants::add( $page->id, 'de', $this->user );
        $this->assertThrows( fn() => Variants::add( $page->id, 'de', $this->user ), ConflictException::class );
    }


    public function testMethodsCheckPermissions()
    {
        $page = $this->page( [] );
        $element = Elements::add( ['lang' => 'en', 'type' => 'text', 'name' => 'Perm', 'data' => ['text' => 'Text']], $this->user );
        $user = new \App\Models\User( ['name' => 'Viewer', 'cmsperms' => ['page:view', 'element:view', 'file:view']] );

        $this->assertThrows( fn() => Pages::add( ['name' => 'New', 'path' => 'perm-new'], $user ), PermissionException::class );
        $this->assertThrows( fn() => Pages::save( $page->id, ['title' => 'Changed'], $user ), PermissionException::class );
        $this->assertThrows( fn() => Pages::move( $page->id, $user ), PermissionException::class );
        $this->assertThrows( fn() => Pages::drop( $page->id, $user ), PermissionException::class );
        $this->assertThrows( fn() => Elements::save( $element->id, ['name' => 'Changed'], $user ), PermissionException::class );
        $this->assertThrows( fn() => Elements::purge( $element->id, $user ), PermissionException::class );
        $this->assertThrows( fn() => Variants::add( $page->id, 'de', $user ), PermissionException::class );
        $this->assertThrows( fn() => Variants::dropMany( [$page->id], 'de', $user ), PermissionException::class );
        $this->assertThrows( fn() => Variants::save( $page->id, 'en', ['title' => 'Changed'], $user ), PermissionException::class );
        $this->assertThrows( fn() => Variants::revert( $page->id, 'en', ['title' => 'Changed'], $user ), PermissionException::class );
        $this->assertThrows( fn() => Variants::bulk( [$page->id], 'en', ['title' => 'Changed'], $user ), PermissionException::class );
        $this->assertThrows( fn() => Variants::publish( $page->id, 'en', $user ), PermissionException::class );

        // without user, the call is anonymous outside Permission::system()
        $this->assertThrows( fn() => Pages::save( $page->id, ['title' => 'Anonymous'] ), PermissionException::class );
        $this->assertEquals( 'Trusted', Permission::system( fn() => Pages::save( $page->id, ['title' => 'Trusted'] ) )->latest?->data->title );
    }


    public function testSystemKeepsConfig()
    {
        $config = fn( string $title ) => ['website' => ['type' => 'website', 'data' => ['title' => $title], 'files' => []]];

        $page = Permission::system( fn() => Pages::add( [
            'lang' => 'en', 'name' => 'Config', 'path' => 'res-config', 'config' => $config( 'Added' ),
        ], parent: $this->root()->id ) );
        $this->assertEquals( 'Added', $page->latest->aux->config->{'website'}->data->title );

        Permission::system( fn() => Pages::publish( $page->id ) );
        $page = Permission::system( fn() => Pages::save( $page->id, ['config' => $config( 'Saved' )], latestId: $page->latest_id ) );
        $this->assertEquals( 'Saved', $page->latest->aux->config->{'website'}->data->title );

        $editor = new \App\Models\User( ['name' => 'Editor', 'cmsperms' => ['page:view', 'page:save']] );
        $page = Pages::save( $page->id, ['config' => $config( 'Editor' )], $editor, $page->latest_id );
        $this->assertEquals( 'Saved', $page->latest->aux->config->{'website'}->data->title );
    }


    public function testPageLifecycleChecksActionPermissions()
    {
        $page = $this->page( [] );
        $dropper = new \App\Models\User( ['name' => 'Dropper', 'cmsperms' => ['page:drop']] );
        $keeper = new \App\Models\User( ['name' => 'Keeper', 'cmsperms' => ['page:keep']] );
        $purger = new \App\Models\User( ['name' => 'Purger', 'cmsperms' => ['page:purge']] );

        $this->assertThrows( fn() => Pages::drop( $page->id, $keeper ), PermissionException::class );
        $this->assertNotNull( Pages::drop( $page->id, $dropper )->deleted_at );

        $this->assertThrows( fn() => Pages::restore( $page->id, $dropper ), PermissionException::class );
        $this->assertNull( Pages::restore( $page->id, $keeper )->deleted_at );

        $this->assertThrows( fn() => Pages::purge( $page->id, $keeper ), PermissionException::class );
        Pages::purge( $page->id, $purger );
        $this->assertNull( PageView::withTrashed()->find( $page->id ) );
    }


    public function testPublishBatchesRootAndDependencyVersions()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $file->latest()->update( ['published' => false] );
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'image', 'name' => 'Dependency',
            'data' => ['file' => ['id' => $file->id, 'type' => 'file']],
        ], $this->user );
        $page = $this->page( [[
            'type' => 'reference', 'refid' => $element->id, 'group' => 'main',
        ]] );
        $this->expectsDatabaseQueryCount( 14 );

        Pages::publishMany( [$page->id], $this->user );

        $versionIds = [$file->latest_id, $element->latest_id, $page->latest_id];

        $this->assertSame( 3, Version::whereIn( 'id', $versionIds )->where( 'published', true )->count() );
    }


    public function testPublishSkipsPublishedLatestVersions()
    {
        $published = Elements::add( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Published',
            'data' => ['text' => 'Published'],
        ], $this->user );
        $draft = Elements::add( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Draft',
            'data' => ['text' => 'Draft'],
        ], $this->user );

        Elements::publishMany( [$published->id], $this->user );
        Element::withoutSyncingToSearch( fn() => Element::whereKey( $published->id )
            ->update( ['updated_at' => '2000-01-01 00:00:00'] ) );

        config( ['scout.driver' => 'cms', 'scout.queue' => true] );
        Queue::fake();

        Elements::publishMany( [$published->id, $draft->id], $this->user );

        $this->assertSame( '2000-01-01 00:00:00', (string) $published->fresh()->updated_at );
        $this->assertTrue( (bool) $draft->latest->fresh()->published );
        Queue::assertPushed( IndexModels::class, fn( $job ) => $job->ids === [$draft->id] );
    }


    public function testPublishDoesNotSchedulePublishedLatestVersion()
    {
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Published',
            'data' => ['text' => 'Published'],
        ], $this->user );

        Elements::publishMany( [$element->id], $this->user );
        Elements::publishMany( [$element->id], $this->user, '2030-01-01 00:00:00' );

        $latest = $element->latest->fresh();
        $this->assertNull( $latest->publish_at );
        $this->assertSame( 0, $latest->data->scheduled );
    }


    public function testWhereLatestMatchesScheduledState()
    {
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Scheduled filter',
            'data' => ['text' => 'Scheduled'],
        ], $this->user );

        Elements::publishMany( [$element->id], $this->user, '2030-01-01 00:00:00' );

        $this->assertContains( $element->id, Element::whereLatest( ['scheduled' => 1] )->pluck( 'id' )->all() );
        $this->assertNotContains( $element->id, Element::whereLatest( ['scheduled' => 0] )->pluck( 'id' )->all() );
        $this->assertContains( $element->id, Element::whereLatest( ['scheduled' => [0, 1]] )->pluck( 'id' )->all() );
    }


    public function testPublishBatchesScheduleWrites()
    {
        Elements::add( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Scheduled second',
            'data' => ['text' => 'Scheduled'],
        ], $this->user );
        $ids = Element::limit( 2 )->pluck( 'id' )->all();
        $this->expectsDatabaseQueryCount( 2 );

        $items = Elements::publishMany( $ids, $this->user, '2030-01-01 00:00:00' );

        $this->assertCount( 2, $items );
        $this->assertTrue( $items->every(
            fn( Element $item ) => (string) $item->latest?->publish_at === '2030-01-01 00:00:00',
        ) );
    }


    public function testPublishAllowsAlreadyPublishedDependenciesWithoutPublishRights()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $file->latest()->update( ['published' => false] );
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'image', 'name' => 'Published dependency',
            'data' => ['file' => ['id' => $file->id, 'type' => 'file']],
        ], $this->user );
        Elements::publishMany( [$element->id], $this->user );
        $page = $this->page( [[
            'type' => 'reference', 'refid' => $element->id, 'group' => 'main',
        ]] );
        $user = new \App\Models\User( [
            'name' => 'Page publisher',
            'cmsperms' => ['publisher', '!element:publish', '!file:publish'],
        ] );

        Pages::publishMany( [$page->id], $user );

        $this->assertTrue( (bool) $page->latest->fresh()->published );
    }


    public function testPublishRejectsDeniedElementDependency()
    {
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Denied dependency',
            'data' => ['text' => 'Draft'],
        ], $this->user );
        $page = $this->page( [[
            'type' => 'reference', 'refid' => $element->id, 'group' => 'main',
        ]] );
        $user = new \App\Models\User( [
            'name' => 'Restricted page publisher',
            'cmsperms' => ['publisher', '!element:publish'],
        ] );

        try {
            Pages::publishMany( [$page->id], $user );
            $this->fail( 'Expected the unpublished element dependency to be denied' );
        } catch( Exception $e ) {
            $this->assertSame( 'Insufficient permissions', $e->getMessage() );
        }

        $this->assertFalse( (bool) $page->latest->fresh()->published );
        $this->assertFalse( (bool) $element->latest->fresh()->published );
    }


    public function testPublishRejectsDeniedNestedFileDependency()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $file->latest()->update( ['published' => false] );
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'image', 'name' => 'File dependency',
            'data' => ['file' => ['id' => $file->id, 'type' => 'file']],
        ], $this->user );
        $page = $this->page( [[
            'type' => 'reference', 'refid' => $element->id, 'group' => 'main',
        ]] );
        $user = new \App\Models\User( [
            'name' => 'Restricted page publisher',
            'cmsperms' => ['publisher', '!file:publish'],
        ] );

        try {
            Pages::publishMany( [$page->id], $user );
            $this->fail( 'Expected the unpublished file dependency to be denied' );
        } catch( Exception $e ) {
            $this->assertSame( 'Insufficient permissions', $e->getMessage() );
        }

        $this->assertFalse( (bool) $page->latest->fresh()->published );
        $this->assertFalse( (bool) $element->latest->fresh()->published );
        $this->assertFalse( (bool) $file->latest->fresh()->published );
    }


    public function testScheduleRejectsDeniedPublishedElementDependency()
    {
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Published dependency',
            'data' => ['text' => 'Published'],
        ], $this->user );
        Elements::publishMany( [$element->id], $this->user );
        $page = $this->page( [[
            'type' => 'reference', 'refid' => $element->id, 'group' => 'main',
        ]] );
        $user = new \App\Models\User( [
            'name' => 'Restricted page publisher',
            'cmsperms' => ['publisher', '!element:publish'],
        ] );

        try {
            Pages::publishMany( [$page->id], $user, '2030-01-01 00:00:00' );
            $this->fail( 'Expected the scheduled published element dependency to be denied' );
        } catch( Exception $e ) {
            $this->assertSame( 'Insufficient permissions', $e->getMessage() );
        }

        $this->assertNull( $page->latest->fresh()->publish_at );
        $this->assertTrue( (bool) $element->latest->fresh()->published );
    }


    public function testScheduleRequiresFilePublishForElementDependencies()
    {
        $element = Elements::add( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Mutable dependency',
            'data' => ['text' => 'No file yet'],
        ], $this->user );
        Elements::publishMany( [$element->id], $this->user );
        $page = $this->page( [[
            'type' => 'reference', 'refid' => $element->id, 'group' => 'main',
        ]] );
        $user = new \App\Models\User( [
            'name' => 'Restricted page publisher',
            'cmsperms' => ['publisher', '!file:publish'],
        ] );

        try {
            Pages::publishMany( [$page->id], $user, '2030-01-01 00:00:00' );
            $this->fail( 'Expected a mutable element dependency to require file publication rights' );
        } catch( Exception $e ) {
            $this->assertSame( 'Insufficient permissions', $e->getMessage() );
        }

        $this->assertNull( $page->latest->fresh()->publish_at );
    }


    public function testScheduleRejectsDeniedPublishedFileDependency()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $file->latest()->update( ['published' => true] );
        $page = $this->page( [['type' => 'image', 'data' => [
            'file' => ['id' => $file->id, 'type' => 'file'],
        ]]] );
        $user = new \App\Models\User( [
            'name' => 'Restricted page publisher',
            'cmsperms' => ['publisher', '!file:publish'],
        ] );

        try {
            Pages::publishMany( [$page->id], $user, '2030-01-01 00:00:00' );
            $this->fail( 'Expected the scheduled file dependency to be denied' );
        } catch( Exception $e ) {
            $this->assertSame( 'Insufficient permissions', $e->getMessage() );
        }

        $this->assertNull( $page->latest->fresh()->publish_at );
        $this->assertTrue( (bool) $file->latest->fresh()->published );
    }


    public function testPublishSkipsUnchangedPagePivots()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $content = [['type' => 'image', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]]];
        $pages = [$this->page( $content ), $this->page( $content )];
        PageVariant::whereKey( $pages[0]->variant_id )->toBase()->update( ['updated_at' => '2000-01-01 00:00:00'] );
        Event::fake( [PageInvalidated::class] );
        $this->expectsDatabaseQueryCount( 14 );

        Pages::publishMany( collect( $pages )->pluck( 'id' )->all(), $this->user );

        foreach( $pages as $page ) {
            $this->assertSame( [$file->id], $page->fresh()->files()->pluck( 'cms_files.id' )->all() );
            Event::assertDispatched( PageInvalidated::class, fn( PageInvalidated $event ) =>
                $event->domain === (string) $page->domain
                && in_array( (string) $page->path, $event->paths, true )
            );
        }

        // The routes are invalidated once per domain and the published file is also used by another page of the fixtures
        Event::assertDispatchedTimes( PageInvalidated::class, collect( $pages )->pluck( 'domain' )->unique()->count() + 1 );
    }


    public function testPublishSynchronizesChangedPagePivots()
    {
        $target = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $other = File::where( 'mime', 'image/tiff' )->firstOrFail();
        $content = [['type' => 'image', 'data' => ['file' => ['id' => $target->id, 'type' => 'file']]]];
        $page = $this->page( $content );
        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $db->table( 'cms_page_file' )->where( 'variant_id', $page->variant_id )->delete();
        $db->table( 'cms_page_file' )->insert( ['variant_id' => $page->variant_id, 'file_id' => $other->id] );
        $this->expectsDatabaseQueryCount( 14 );

        Pages::publishMany( [$page->id], $this->user );

        $this->assertSame( [$target->id], PageView::findOrFail( $page->id )->files()->pluck( 'cms_files.id' )->all() );
    }


    public function testPublishInvalidatesPreviousAndCurrentRoutes()
    {
        $page = $this->page( [] );
        $previous = ['domain' => (string) $page->domain, 'path' => (string) $page->path];
        $page = Pages::save( $page->id, ['path' => 'changed-route'], $this->user );
        Event::fake( [PageInvalidated::class] );

        Pages::publishMany( [$page->id], $this->user );

        Event::assertDispatched( PageInvalidated::class, fn( PageInvalidated $event ) =>
            $event->domain === $previous['domain']
            && $event->paths === [$previous['path'], 'changed-route']
        );
        Event::assertDispatchedTimes( PageInvalidated::class, 1 );
    }


    public function testPublishDirectUsesPublication()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $page = $this->page( [['type' => 'image', 'data' => [
            'file' => ['id' => $file->id, 'type' => 'file'],
        ]]] );
        $version = $page->latest()->firstOrFail();
        Event::fake( [PageInvalidated::class] );

        $page->publish( $version );

        $this->assertTrue( (bool) $version->refresh()->published );
        $this->assertSame( [$file->id], $page->files()->pluck( 'cms_files.id' )->all() );
        Event::assertDispatched( PageInvalidated::class, fn( PageInvalidated $event ) =>
            $event->domain === (string) $page->domain
            && $event->paths === [(string) $page->path]
        );
        // The published file is also used by other pages of the fixtures
        Event::assertDispatchedTimes( PageInvalidated::class, 2 );
    }


    public function testPublishDirectUsesAttachedReferences()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $page = $this->page( [['type' => 'image', 'data' => [
            'file' => ['id' => $file->id, 'type' => 'file'],
        ]]] );
        $version = $page->latest;
        $this->assertSame( ['files' => [$file->id], 'elements' => []], $version->attached );

        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $db->enableQueryLog();
        $page->publish( $version );
        $queries = collect( $db->getQueryLog() )->pluck( 'query' );
        $db->disableQueryLog();

        // the references attached by newDraft() aren't read again
        $this->assertEmpty( $queries->filter( fn( $sql ) => str_contains( $sql, '"cms_version_file"' ) || str_contains( $sql, '"cms_version_element"' ) ) );
        $this->assertTrue( (bool) $version->refresh()->published );
        $this->assertSame( [$file->id], $page->files()->pluck( 'cms_files.id' )->all() );
    }


    public function testPublishUnreferencedFileSkipsInvalidation()
    {
        $file = ( new File() )->forceFill( ['mime' => 'image/png', 'name' => 'new.png', 'path' => 'https://example.com/new.png', 'editor' => 'test'] );
        $file->save();
        $snapshot = File::snapshot( $file->toArray() );
        $version = $file->versions()->forceCreate( ['data' => $snapshot['data'], 'aux' => $snapshot['aux'], 'editor' => 'test'] );
        $file->forceFill( ['latest_id' => $version->id] );
        $version->unreferenced = true;
        Queue::fake();

        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $db->enableQueryLog();
        $file->publish( $version );
        $queries = collect( $db->getQueryLog() )->pluck( 'query' );
        $db->disableQueryLog();

        // new files can't be used by published content yet
        $this->assertEmpty( $queries->filter( fn( $sql ) => str_contains( $sql, '"cms_page_file"' ) ) );
        $this->assertTrue( (bool) $version->refresh()->published );
        Queue::assertNotPushed( InvalidatePages::class );
    }


    public function testPublishInsertedAsPublished()
    {
        // the file is inserted in its final state with the ID of the version published right away
        $file = ( new File() )->forceFill( ['mime' => 'image/png', 'name' => 'new.png', 'path' => 'https://example.com/new.png', 'editor' => 'test'] );
        $file->forceFill( ['latest_id' => ( new Version() )->newUniqueId()] )->save();
        $snapshot = File::snapshot( $file->toArray() );

        DB::connection( config( 'cms.db', 'sqlite' ) )->transaction( function() use ( $file, $snapshot ) {
            $version = $file->versions()->forceCreate( ['id' => $file->latest_id, 'data' => $snapshot['data'], 'aux' => $snapshot['aux'], 'editor' => 'test', 'published' => true] );
            $version->publishing = true;
            $version->unreferenced = true;

            $db = DB::connection( config( 'cms.db', 'sqlite' ) );
            $db->enableQueryLog();
            $file->publish( $version );
            $queries = collect( $db->getQueryLog() )->pluck( 'query' );
            $db->disableQueryLog();

            // neither the version nor the file in its final state are updated
            $this->assertEmpty( $queries->filter( fn( $sql ) => str_starts_with( $sql, 'update' ) ) );
            $this->assertFalse( $version->publishing );
            $this->assertFalse( $version->isDirty() );
        } );

        $this->assertTrue( (bool) Version::findOrFail( $file->latest_id )->published );
        $this->assertSame( 'new.png', File::findOrFail( $file->id )->name );
    }


    public function testPublishInsertedAsPublishedRollsBack()
    {
        $file = ( new File() )->forceFill( ['mime' => 'image/png', 'name' => 'new.png', 'path' => 'https://example.com/new.png', 'editor' => 'test'] );
        $file->save();
        $snapshot = File::snapshot( $file->toArray() );
        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $id = null;

        try
        {
            $db->transaction( function() use ( $file, $snapshot, &$id ) {
                $version = $file->versions()->forceCreate( ['data' => $snapshot['data'], 'aux' => $snapshot['aux'], 'editor' => 'test', 'published' => true] );
                $version->publishing = true;
                $id = $version->id;

                $file->publish( $version );
                throw new \RuntimeException( 'failed' );
            } );
        }
        catch( \RuntimeException $e ) {}

        // the version inserted as published is rolled back with the failed publication
        $this->assertNotNull( $id );
        $this->assertNull( Version::find( $id ) );
    }


    public function testPublishPublishedVersionIsSkipped()
    {
        $page = $this->page( [['type' => 'text', 'data' => ['text' => 'Test']]] );
        $version = $page->latest()->firstOrFail();
        $page->publish( $version );
        $version->refresh();

        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $db->enableQueryLog();
        $page->publish( $version );
        $queries = $db->getQueryLog();
        $db->disableQueryLog();

        // only versions inserted as published are applied again
        $this->assertSame( [], $queries );
    }


    public function testPublishNewPageSkipsStaleTranslations()
    {
        // identifier quoting differs per database, e.g. `stale`, "stale" or [stale]
        $stale = fn( $sql ) => (bool) preg_match( '/[`"\[]stale[`"\]] = /', $sql );
        $db = DB::connection( config( 'cms.db', 'sqlite' ) );

        foreach( [false, true] as $unreferenced )
        {
            $page = $this->page( [['type' => 'text', 'data' => ['text' => 'Test']]] );
            $version = $page->latest()->firstOrFail();
            $version->unreferenced = $unreferenced;

            $db->enableQueryLog();
            $page->publish( $version );
            $queries = collect( $db->getQueryLog() )->pluck( 'query' );
            $db->flushQueryLog();
            $db->disableQueryLog();

            // new pages have no translations which could become stale
            $this->assertSame( !$unreferenced, $queries->contains( $stale ), $unreferenced ? 'new page' : 'existing page' );
            $this->assertTrue( (bool) $version->refresh()->published );
        }
    }


    public function testPublishElementInvalidatesPages()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $paths = $element->bypages()->pluck( 'path' )->all();
        $this->assertNotEmpty( $paths );

        $element = Elements::save( $element->id, ['data' => ['type' => 'footer', 'text' => 'Changed']], $this->user );
        Event::fake( [PageInvalidated::class] );

        $element->publish( $element->latest()->firstOrFail() );

        $this->assertEqualsCanonicalizing( $paths, Event::dispatched( PageInvalidated::class )->flatMap( fn( $args ) => $args[0]->paths )->all() );
    }


    public function testDropElementInvalidatesPages()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $paths = $element->bypages()->pluck( 'path' )->all();
        Event::fake( [PageInvalidated::class] );

        Elements::dropMany( [$element->id], $this->user );

        $this->assertEqualsCanonicalizing( $paths, Event::dispatched( PageInvalidated::class )->flatMap( fn( $args ) => $args[0]->paths )->all() );
    }


    public function testPurgeElementInvalidatesPages()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $paths = $element->bypages()->pluck( 'path' )->all();
        Event::fake( [PageInvalidated::class] );

        Elements::purgeMany( [$element->id], $this->user );

        $this->assertEqualsCanonicalizing( $paths, Event::dispatched( PageInvalidated::class )->flatMap( fn( $args ) => $args[0]->paths )->all() );
    }


    public function testPurgeDroppedElementSkipsPages()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        Elements::dropMany( [$element->id], $this->user );
        Event::fake( [PageInvalidated::class] );

        Elements::purgeMany( [$element->id], $this->user );

        Event::assertNotDispatched( PageInvalidated::class );
    }


    public function testPurgeElementQueued()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $this->sharedPages( $element );

        $count = $element->bypages()->count();
        Queue::fake( [InvalidatePages::class] );
        Event::fake( [PageInvalidated::class] );

        Elements::purgeMany( [$element->id], $this->user );

        Event::assertNotDispatched( PageInvalidated::class );
        Queue::assertPushed( InvalidatePages::class, function( InvalidatePages $job ) {
            $job->handle();
            return true;
        } );
        $this->assertCount( $count, Event::dispatched( PageInvalidated::class )->flatMap( fn( $args ) => $args[0]->paths )->unique() );
    }


    public function testInvalidateRefsQueued()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $this->sharedPages( $element );

        $count = $element->bypages()->count();
        Queue::fake( [InvalidatePages::class] );
        Event::fake( [PageInvalidated::class] );

        Invalidation::refs( [$element->id] );

        Event::assertNotDispatched( PageInvalidated::class );
        Queue::assertPushed( InvalidatePages::class, function( InvalidatePages $job ) {
            $job->handle();
            return true;
        } );
        $this->assertCount( $count, Event::dispatched( PageInvalidated::class )->flatMap( fn( $args ) => $args[0]->paths )->unique() );
    }


    public function testPublicationKeepsIdsAsIs()
    {
        $publication = new Publication();
        $track = new \ReflectionMethod( Publication::class, 'track' );
        $ids = [' Mixed,ID ', ' mixed,id '];

        foreach( $ids as $id )
        {
            $model = new class extends Base {
                public function getIdAttribute( ?string $value ) : ?string
                {
                    return $value;
                }
            };
            $version = new Version();
            $version->id = Utils::uid();
            $model->id = $id;
            $track->invoke( $publication, $model, $version );
        }

        $property = new \ReflectionProperty( Publication::class, 'models' );
        $models = $property->getValue( $publication );

        $this->assertSame( $ids, array_keys( $models[$model::class] ) );
    }


    public function testDropInvalidatesPageRoutes()
    {
        $pages = [$this->page( [] ), $this->page( [] )];
        $pages[] = Pages::add( [
            'lang' => 'en', 'name' => 'Child', 'title' => 'Child', 'path' => 'res-' . Utils::uid(),
            'content' => [],
        ], $this->user, parent: (string) $pages[0]->id );
        Event::fake( [PageInvalidated::class] );

        Pages::dropMany( collect( $pages )->take( 2 )->pluck( 'id' )->all(), $this->user );

        foreach( collect( $pages )->groupBy( 'domain' ) as $domain => $items ) {
            Event::assertDispatched( PageInvalidated::class, fn( PageInvalidated $event ) =>
                $event->domain === (string) $domain
                && collect( $event->paths )->sort()->values()->all()
                    === $items->pluck( 'path' )->sort()->values()->all()
            );
        }

        Event::assertDispatchedTimes(
            PageInvalidated::class,
            collect( $pages )->pluck( 'domain' )->unique()->count(),
        );
    }


    public function testPurgeInvalidatesPageRoutes()
    {
        $page = $this->page( [] );
        $child = Pages::add( [
            'lang' => 'en', 'name' => 'Child', 'title' => 'Child', 'path' => 'res-' . Utils::uid(),
            'content' => [],
        ], $this->user, parent: (string) $page->id );
        Event::fake( [PageInvalidated::class] );

        Pages::purgeMany( [$page->id], $this->user );

        $pages = collect( [$page, $child] );

        foreach( $pages->groupBy( 'domain' ) as $domain => $items ) {
            Event::assertDispatched( PageInvalidated::class, fn( PageInvalidated $event ) =>
                $event->domain === (string) $domain
                && collect( $event->paths )->sort()->values()->all()
                    === $items->pluck( 'path' )->sort()->values()->all()
            );
        }

        Event::assertDispatchedTimes( PageInvalidated::class, $pages->pluck( 'domain' )->unique()->count() );
    }


    public function testPageLifecycleSkipsLargeColumns()
    {
        $actions = [
            'drop' => fn( PageView $page ) => Pages::dropMany( [$page->id], $this->user, ['id'] ),
            'purge' => fn( PageView $page ) => Pages::purgeMany( [$page->id], $this->user, ['id'] ),
            'restore' => function( PageView $page ) {
                $page->page->delete();
                return Pages::restoreMany( [$page->id], $this->user, ['id'] );
            },
        ];

        foreach( $actions as $action => $run )
        {
            $page = $this->page( [['type' => 'text', 'data' => ['text' => str_repeat( 'x', 1000 )]]] );
            $item = $run( $page )->firstOrFail();

            $this->assertArrayHasKey( 'id', $item->getAttributes(), $action );
            $this->assertArrayNotHasKey( 'content', $item->getAttributes(), $action );
            $this->assertArrayNotHasKey( 'meta', $item->getAttributes(), $action );
        }
    }


    public function testPublishRejectsCumulativeReferenceWork()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $page = $this->page( [['type' => 'image', 'data' => [
            'file' => ['id' => $file->id, 'type' => 'file'],
        ]]] );
        $publication = new Publication();
        $references = ( new \ReflectionProperty( Publication::class, 'references' ) )->getValue( $publication );
        ( new \ReflectionProperty( \Aimeos\Cms\PublishReferences::class, 'work' ) )->setValue( $references, PageView::MAX_BULK );
        $version = $page->latest()->firstOrFail();
        $this->expectsDatabaseQueryCount( 1 );

        try {
            $publication->prepare( collect( [$version] ) );
            $this->fail( 'The cumulative reference limit was not enforced' );
        } catch( Exception $e ) {
            $this->assertStringContainsString( 'No more than 1000 items', $e->getMessage() );
        }

    }


    public function testBulkElementBestEffortSkipsFailing()
    {
        $keep = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $drop = File::where( 'mime', 'image/tiff' )->firstOrFail();

        $good = Elements::add( [
            'lang' => 'en', 'type' => 'image', 'name' => 'Good',
            'data' => ['file' => ['id' => $keep->id, 'type' => 'file']],
        ], $this->user );

        $bad = Elements::add( [
            'lang' => 'en', 'type' => 'image', 'name' => 'Bad',
            'data' => ['file' => ['id' => $drop->id, 'type' => 'file']],
        ], $this->user );

        // saving $bad fails; unchanged references are copied, so a vanished file wouldn't fail anymore
        Element::saving( function( Element $element ) use ( $bad ) {
            if( $element->id === $bad->id ) {
                throw new \RuntimeException( 'Save failed' );
            }
        } );

        $saved = Elements::bulk( [$good->id, $bad->id], ['lang' => 'de'], $this->user );

        // best effort: the good element is committed and returned, the failing one is rolled back
        $this->assertCount( 1, $saved->ids );
        $this->assertEquals( $good->id, $saved->ids[0] );
        $this->assertArrayHasKey( $good->id, $saved->latest );
        $this->assertArrayNotHasKey( $bad->id, $saved->latest );
        // the element whose save threw is counted as failed, not silently dropped
        $this->assertSame( 1, $saved->failed );
        $this->assertEquals( 'de', Element::findOrFail( $good->id )->latest->lang );
        $this->assertEquals( 'en', Element::findOrFail( $bad->id )->latest->lang );
    }


    public function testBulkLimit()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'No more than 1000 items' );

        Pages::bulk(
            array_map( strval(...), range( 1, PageView::MAX_BULK + 1 ) ),
            ['title' => 'Renamed'],
            $this->user,
        );
    }


    public function testFileVersionCleanupWaitsForCommit()
    {
        config( ['cms.disks.public.name' => 'version-cleanup', 'cms.versions' => 1] );
        Storage::fake( 'version-cleanup' );

        $file = new File();
        $file->setUniqueIds();
        $dir = $file->dir();
        $file = File::forceCreate( [
            'id' => $file->id,
            'lang' => 'en', 'mime' => 'application/octet-stream', 'name' => 'cleanup.bin',
            'path' => $dir . '/current.bin', 'editor' => 'test',
        ] );
        $paths = [];

        foreach( range( 1, 205 ) as $num )
        {
            $path = $dir . '/version-' . $num . '.bin';
            Storage::disk( 'version-cleanup' )->put( $path, 'content' );
            $paths[] = $path;

            $file->versions()->forceCreate( [
                'lang' => 'en', 'editor' => 'test',
                'data' => ['path' => $path, 'previews' => []],
            ] );
        }

        try {
            DB::connection( config( 'cms.db', 'sqlite' ) )->transaction( function() use ( $file ) {
                $file->removeVersions();
                throw new \RuntimeException( 'rollback' );
            } );
        } catch( \RuntimeException $e ) {
            $this->assertSame( 'rollback', $e->getMessage() );
        }

        $this->assertSame( 205, $file->versions()->count() );
        foreach( $paths as $path ) {
            Storage::disk( 'version-cleanup' )->assertExists( $path );
        }

        $file->removeVersions();

        $this->assertSame( 1, $file->versions()->count() );
        Storage::disk( 'version-cleanup' )->assertExists( end( $paths ) );
        foreach( array_slice( $paths, 0, -1 ) as $path ) {
            Storage::disk( 'version-cleanup' )->assertMissing( $path );
        }
    }


    public function testFileCleanupJobsAreBounded()
    {
        Queue::fake( [DeleteFilePaths::class] );
        $method = new \ReflectionMethod( File::class, 'deletePaths' );
        $id = ( new File() )->newUniqueId();
        $paths = collect( array_map(
            fn( $num ) => 'cms/test/' . $id . '/' . $num . '.bin',
            range( 1, 205 ),
        ) );

        $method->invoke( null, $paths, 'test' );

        Queue::assertPushed( DeleteFilePaths::class, 3 );
        Queue::assertPushed( DeleteFilePaths::class, fn( $job ) => $job->tenant === 'test'
            && count( $job->paths ) <= 100 );
    }


    public function testFileCleanupQueriesAllFilesTogether()
    {
        config( ['cms.disks.public.name' => 'cleanup-batch'] );
        $storage = Storage::fake( 'cleanup-batch' );
        $paths = $kept = [];

        foreach( range( 1, 3 ) as $num )
        {
            $file = new File();
            $file->setUniqueIds();
            $dir = $file->dir();
            array_push( $paths, $dir . '/current.txt', $dir . '/old.txt', $dir . '/unused.txt' );

            // the last file doesn't exist any more
            if( $num < 3 )
            {
                File::forceCreate( [
                    'id' => $file->id, 'disk' => 'public', 'mime' => 'text/plain', 'name' => 'a.txt',
                    'path' => $dir . '/current.txt', 'editor' => 'test',
                ] )->versions()->forceCreate( ['editor' => 'test', 'data' => ['path' => $dir . '/old.txt', 'previews' => []]] );

                array_push( $kept, $dir . '/current.txt', $dir . '/old.txt' );
            }
        }

        foreach( $paths as $path ) {
            $storage->put( $path, 'x' );
        }

        DB::enableQueryLog();
        ( new DeleteFilePaths( 'test', $paths ) )->handle();

        // two queries for the referenced paths and one size update for each existing file
        $this->assertLessThanOrEqual( 4, count( DB::getQueryLog() ) );
        $storage->assertExists( $kept );
        $storage->assertMissing( array_values( array_diff( $paths, $kept ) ) );
    }


    public function testFileCleanupJobsAreCombinedAcrossDisks()
    {
        config( ['cms.versions' => 1] );
        Queue::fake( [DeleteFilePaths::class] );
        $files = collect();

        foreach( ['public', 'public', 'private', 'private'] as $num => $disk )
        {
            $file = new File();
            $file->setUniqueIds();
            $dir = $file->dir();
            $file = File::forceCreate( [
                'id' => $file->id,
                'disk' => $disk, 'mime' => 'text/plain', 'name' => 'cleanup-' . $num . '.txt',
                'path' => $dir . '/current-' . $num . '.txt', 'editor' => 'test',
            ] );
            foreach( range( 1, 2 ) as $version ) {
                $file->versions()->forceCreate( [
                    'editor' => 'test',
                    'data' => [
                        'path' => $dir . '/cleanup-' . $num . '-' . $version . '.txt',
                        'previews' => [],
                    ],
                ] );
            }
            $files->push( $file );
        }

        File::pruneVersions( 'test', $files->pluck( 'id' )->all() );

        Queue::assertPushed( DeleteFilePaths::class, 1 );
        Queue::assertPushed( DeleteFilePaths::class, fn( DeleteFilePaths $job ) =>
            $job->tenant === 'test' && count( $job->paths ) === 4
        );

        Queue::fake( [DeleteFilePaths::class] );

        File::forceDeleteMany( ( new File() )->newCollection( $files->all() ) );

        Queue::assertPushed( DeleteFilePaths::class, 1 );
        Queue::assertPushed( DeleteFilePaths::class, fn( DeleteFilePaths $job ) => count( $job->paths ) === 8 );
    }


    public function testFileCleanupOnlyDeletesUnownedTenantPaths()
    {
        config( ['cms.disks.public.name' => 'guarded-cleanup'] );
        Storage::fake( 'guarded-cleanup' );

        $file = new File();
        $file->setUniqueIds();
        $dir = $file->dir();
        $owned = $dir . '/owned.bin';
        $versioned = $dir . '/versioned.bin';
        $orphan = $dir . '/orphan.bin';
        $legacy = 'cms/test/legacy.bin';
        $foreign = 'cms/other/foreign.bin';

        foreach( [$owned, $versioned, $orphan, $legacy, $foreign] as $path ) {
            Storage::disk( 'guarded-cleanup' )->put( $path, 'content' );
        }

        $file = File::forceCreate( [
            'id' => $file->id,
            'lang' => 'en', 'mime' => 'application/octet-stream', 'name' => 'owned.bin',
            'path' => $owned, 'editor' => 'test',
        ] );
        $file->versions()->forceCreate( [
            'lang' => 'en', 'editor' => 'test',
            'data' => ['path' => $versioned, 'previews' => []],
        ] );

        Event::fake( [FilesRemoved::class] );

        ( new DeleteFilePaths( 'test', [$owned, $versioned, $orphan, $legacy, $foreign] ) )->handle();

        Event::assertDispatched( FilesRemoved::class, fn( FilesRemoved $event ) =>
            $event->tenant === 'test' && $event->paths === [$orphan]
        );
        Storage::disk( 'guarded-cleanup' )->assertExists( $owned );
        Storage::disk( 'guarded-cleanup' )->assertExists( $versioned );
        Storage::disk( 'guarded-cleanup' )->assertMissing( $orphan );
        Storage::disk( 'guarded-cleanup' )->assertExists( $legacy );
        Storage::disk( 'guarded-cleanup' )->assertExists( $foreign );
    }


    public function testFileCleanupChecksOnlyUuidPathOwner()
    {
        config( ['cms.disks.public.name' => 'owned-cleanup'] );
        Storage::fake( 'owned-cleanup' );
        $file = new File();
        $file->setUniqueIds();
        $current = $file->dir() . '/current.bin';
        $orphan = $file->dir() . '/orphan.bin';
        Storage::disk( 'owned-cleanup' )->put( $current, 'current' );
        Storage::disk( 'owned-cleanup' )->put( $orphan, 'orphan' );

        $file = File::forceCreate( [
            'id' => $file->id, 'disk' => 'public', 'mime' => 'application/octet-stream',
            'name' => 'current.bin', 'path' => $current, 'editor' => 'test',
        ] );

        // two queries for the referenced paths, one for updating the size of the file
        $this->expectsDatabaseQueryCount( 3 );

        ( new DeleteFilePaths( 'test', [$current, $orphan] ) )->handle();

        Storage::disk( 'owned-cleanup' )->assertExists( $current );
        Storage::disk( 'owned-cleanup' )->assertMissing( $orphan );
    }


    public function testFileCleanupDeletesOrphansFromBothLogicalDisks()
    {
        config( [
            'cms.disks.public.name' => 'race-cleanup-public',
            'cms.disks.private.name' => 'race-cleanup-private',
        ] );
        Storage::fake( 'race-cleanup-public' );
        Storage::fake( 'race-cleanup-private' );
        $file = new File();
        $file->setUniqueIds();
        $current = $file->dir() . '/current.bin';
        $orphan = $file->dir() . '/orphan.bin';

        Storage::disk( 'race-cleanup-private' )->put( $current, 'current' );
        Storage::disk( 'race-cleanup-public' )->put( $orphan, 'orphan' );
        Storage::disk( 'race-cleanup-private' )->put( $orphan, 'orphan' );

        File::forceCreate( [
            'id' => $file->id, 'disk' => 'private', 'mime' => 'application/octet-stream',
            'name' => 'current.bin', 'path' => $current, 'editor' => 'test',
        ] );

        ( new DeleteFilePaths( 'test', [$orphan] ) )->handle();

        Storage::disk( 'race-cleanup-public' )->assertMissing( $orphan );
        Storage::disk( 'race-cleanup-private' )->assertMissing( $orphan );
        Storage::disk( 'race-cleanup-private' )->assertExists( $current );
    }


    public function testFileCleanupCanonicalizesPathsBeforeOwnershipChecks()
    {
        config( ['cms.disks.public.name' => 'canonical-cleanup'] );
        Storage::fake( 'canonical-cleanup' );
        $file = new File();
        $file->setUniqueIds();
        $path = $file->dir() . '/owned.bin';
        Storage::disk( 'canonical-cleanup' )->put( $path, 'content' );

        File::forceCreate( [
            'id' => $file->id,
            'lang' => 'en', 'mime' => 'application/octet-stream', 'name' => 'owned.bin',
            'path' => $path, 'editor' => 'test',
        ] );

        ( new DeleteFilePaths(
            'test', [str_replace( 'cms/test/', 'cms//test/./', $path )],
        ) )->handle();

        Storage::disk( 'canonical-cleanup' )->assertExists( $path );
    }


    public function testDefaultTenantCleanupRejectsNestedTenantPaths()
    {
        config( ['cms.disks.public.name' => 'default-cleanup'] );
        Storage::fake( 'default-cleanup' );
        Storage::disk( 'default-cleanup' )->put( 'cms/other/foreign.bin', 'content' );

        ( new DeleteFilePaths( '', ['cms/other/foreign.bin'] ) )->handle();

        Storage::disk( 'default-cleanup' )->assertExists( 'cms/other/foreign.bin' );
    }


    public function testFileSaveQueuesVersionCleanup()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        Queue::fake( [PruneVersions::class] );

        FileResource::save( $file->id, ['name' => 'Cleanup queued'], $this->user );

        Queue::assertPushed( PruneVersions::class, 1 );
        Queue::assertPushed( PruneVersions::class, fn( $job ) => $job->model === File::class
            && $job->tenant === $file->tenant_id && $job->ids === [$file->id] );
    }


    public function testRemoveVersionsDropsCompleteBacklog()
    {
        config( ['cms.versions' => 2] );

        $element = Element::forceCreate( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Versions',
            'data' => ['text' => 'Versions'], 'editor' => 'test',
        ] );

        foreach( range( 1, 15 ) as $num ) {
            $element->versions()->forceCreate( [
                'lang' => 'en', 'editor' => 'test',
                'data' => ['name' => 'Version ' . $num],
            ] );
        }

        $element->removeVersions();

        $this->assertSame( 2, $element->versions()->count() );
    }


    public function testPruneVersionsStreamsCompleteBacklogOnce()
    {
        config( ['cms.versions' => 2] );

        $element = Element::forceCreate( [
            'lang' => 'en', 'type' => 'text', 'name' => 'Queued versions',
            'data' => ['text' => 'Versions'], 'editor' => 'test',
        ] );

        foreach( range( 1, 505 ) as $num ) {
            $element->versions()->forceCreate( [
                'lang' => 'en', 'editor' => 'test',
                'data' => ['name' => 'Version ' . $num],
            ] );
        }

        ( new PruneVersions( Element::class, (string) $element->tenant_id, [$element->id] ) )->handle();

        $this->assertSame( 2, $element->versions()->count() );
    }


    public function testReferenceLimit()
    {
        $content = array_map( fn( $num ) => ['type' => 'reference', 'refid' => 'ref-' . $num], range( 1, PageView::MAX_BULK + 1 ) );

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'No more than 1000 items' );

        \Aimeos\Cms\Resource\Support\Refs::page( ['content' => $content] );
    }


    /**
     * Creates a draft page below the root node with the given content.
     *
     * @param array<int, array<string, mixed>> $content Content blocks
     * @return PageView
     */
    protected function page( array $content ) : PageView
    {
        return Pages::add( [
            'lang' => 'en', 'domain' => '', 'name' => 'Test', 'title' => 'Test', 'path' => 'res-' . Utils::uid(),
            'content' => $content,
        ], $this->user, parent: $this->root()->id );
    }


    /**
     * Passes a file with previews to the callback, whose preview sizes have been changed afterwards.
     */
    protected function previews( \Closure $fcn ) : void
    {
        config( ['cms.disks.public.name' => 'previews-save', 'cms.image.preview-sizes' => [['width' => 480]]] );
        Storage::fake( 'previews-save' );

        try
        {
            $file = FileResource::add( UploadedFile::fake()->image( 'photo.jpg', 1200, 600 ), [], $this->user );

            config( ['cms.image.preview-sizes' => [['width' => 480], ['width' => 720]]] );

            $fcn( $file );
        }
        finally
        {
            config( [
                'cms.disks.public.name' => 'public',
                'cms.image.preview-sizes' => [
                    ['width' => 480, 'height' => 270],
                    ['width' => 720, 'height' => 405],
                    ['width' => 960, 'height' => 540],
                    ['width' => 1920, 'height' => 1080],
                ],
            ] );
        }
    }


    /**
     * Adds 251 pages using the element by bulk insert instead of creating them through the model.
     */
    protected function sharedPages( Element $element ) : void
    {
        $db = DB::connection( config( 'cms.db', 'sqlite' ) );
        $row = (array) PageView::where( 'id', $element->bypages()->value( 'id' ) )->toBase()->first();
        $rows = [];

        for( $i = 0; $i < 251; $i++ ) {
            $id = (string) Str::uuid7();
            $rows[] = ['id' => $id, 'variant_id' => $id, 'path' => 'shared-' . $i] + $row;
        }

        // SQL Server allows max. 2100 bound parameters per statement
        foreach( array_chunk( $rows, 50 ) as $chunk )
        {
            $this->insertViewRows( $chunk );
            $db->table( 'cms_page_element' )->insert( array_map( fn( $row ) => ['variant_id' => $row['variant_id'], 'element_id' => $element->id], $chunk ) );
        }
    }


    /**
     * Inserts page rows in the format of the page view into the page and variant tables.
     *
     * @param array<int, array<string, mixed>> $rows Raw rows of the page view
     */
    protected function insertViewRows( array $rows ) : void
    {
        Page::query()->insert( array_map( fn( $row ) => PageViewSchema::pageValues( $row ), $rows ) );
        PageVariant::query()->insert( array_map( fn( $row ) => PageViewSchema::variantValues( $row, true )
            + ['page_id' => $row['id'], 'tenant_id' => $row['tenant_id']], $rows ) );
    }


    public function testPageSaveAtTrustsPassedPagesOnlyWhileSaving() : void
    {
        $parent = Page::findOrFail( PageView::where( 'tag', 'root' )->firstOrFail()->id );
        $rgt = $parent->getRgt();

        $node = new Page( ['source' => 'en'] );
        $this->assertTrue( $node->saveAt( parent: $parent ) );

        // the position of the parent isn't re-read while saving but afterwards again
        $this->assertSame( $rgt, $parent->getRgt() );
        $parent->refreshNode();
        $this->assertSame( $rgt + 2, $parent->getRgt() );
        $this->assertSame( $parent->id, $node->parent_id );
    }


    /**
     * Returns an unpublished page using an unpublished file.
     *
     * @return array{0: PageView, 1: File}
     */
    protected function draft() : array
    {
        $file = new File();
        $file->forceFill( ['name' => 'draft.jpg', 'mime' => 'image/jpeg', 'path' => 'https://example.com/draft.jpg', 'lang' => 'en'] );
        $file->setUniqueIds();
        $file->add( 'test' );

        $page = Pages::add( [
            'lang' => 'en', 'name' => 'Draft', 'title' => 'Draft', 'path' => 'draft-page',
            'content' => [['id' => 'abc', 'type' => 'image', 'group' => 'main', 'data' => ['file' => ['id' => (string) $file->id, 'type' => 'file']]]],
        ], $this->user );

        return [$page, $file];
    }


    /**
     * Returns the resource, model and ID of one item for each content type.
     *
     * @return array<string, array{0: class-string, 1: class-string<Base>, 2: string}>
     */
    protected function pending() : array
    {
        return [
            'page' => [Pages::class, PageView::class, (string) PageView::whereNotNull( 'parent_id' )->firstOrFail()->id],
            'element' => [Elements::class, Element::class, (string) Element::firstOrFail()->id],
            'file' => [FileResource::class, File::class, (string) File::firstOrFail()->id],
        ];
    }
}
