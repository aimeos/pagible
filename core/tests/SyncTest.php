<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Events\Bulk;
use Aimeos\Cms\Exception;
use Aimeos\Cms\Exceptions\PermissionException;
use Aimeos\Cms\Translation\Hashes;
use Aimeos\Cms\Facades\Elements;
use Aimeos\Cms\Facades\Pages;
use Aimeos\Cms\Facades\Variants;
use Aimeos\Cms\Translation\Sync;
use Aimeos\Cms\Utils;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\Version;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;


class SyncTest extends CoreTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected $seeder = TestSeeder::class;

    /** @var array<int, array<int, string>> Texts sent to the translate callback */
    protected array $sent = [];


    protected function setUp(): void
    {
        parent::setUp();

        $this->sent = [];
        $this->user = new \App\Models\User([
            'name' => 'Test editor',
            'email' => 'editor@testbench',
            'password' => 'secret',
            'cmsperms' => \Aimeos\Cms\Permission::all(),
        ]);
    }


    public function testTranslateCreatesVariant()
    {
        $page = $this->page();
        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );

        $variant = PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->firstOrFail();
        $source = PageView::with( 'latest' )->findOrFail( $page->id );

        $this->assertEquals( 'de', $de->lang );
        $this->assertEquals( Utils::AIDRAFT, $de->latest->editor );
        $this->assertEquals( 0, $variant->status );
        $this->assertFalse( $variant->stale );
        $this->assertEquals( Hashes::page( (array) $source->latest->data, $source->latest->aux->content,
            $source->latest->aux->meta, $source->latest->aux->config ), $variant->hashes );

        // draft only, with matching element IDs
        $this->assertEquals( [], (array) $variant->content );
        $this->assertEquals( ['el1', 'el2'], array_column( (array) $de->latest->aux->content, 'id' ) );
        $this->assertEquals( '[de] Hello', $de->latest->aux->content[0]->data->text );
        $this->assertEquals( '[de] Title', $de->latest->data->title );
        $this->assertEquals( '[de] Name', $de->latest->data->name );
        $this->assertEquals( 'de-' . $page->path, $variant->path );
        $this->assertEquals( 'de-' . $page->path, $de->latest->data->path );

        // the source is unchanged
        $this->assertEquals( 'Hello', PageView::with( 'latest' )->findOrFail( $page->id )->latest->aux->content[0]->data->text );
    }


    public function testHashesStale()
    {
        $source = ['el:a' => '11111111', 'meta:seo' => '22222222'];

        $this->assertFalse( Hashes::stale( $source, ['meta:seo' => '22222222', 'el:a' => '11111111'] ) );
        $this->assertTrue( Hashes::stale( $source, ['el:a' => '11111111', 'meta:seo' => ''] ) );
        $this->assertTrue( Hashes::stale( $source, ['el:a' => '11111111'] ) );
        $this->assertTrue( Hashes::stale( $source, $source + ['el:b' => '33333333'] ) );
        $this->assertTrue( Hashes::stale( $source, $source + ['meta:old' => '44444444'] ) );
        $this->assertTrue( Hashes::stale( $source, $source + ['config:old' => '55555555'] ) );
        $this->assertTrue( Hashes::stale( ['el:a' => '0e1'], ['el:a' => '0e2'] ) );
    }


    public function testTranslateWatchEvent()
    {
        $page = $this->page();
        $events = [];

        Event::listen( Bulk::class, function( Bulk $event ) use ( &$events ) { $events[] = $event; } );

        Variants::translate( $page->id, 'de', $this->user, $this->translator() );
        Variants::translate( $page->id, 'fr', $this->user );
        Variants::ignoreMany( [$page->id], 'fr', $this->user );

        $this->assertEquals( ['added', 'added', 'ignored'], array_map( fn( $e ) => $e->action, $events ) );
        $this->assertEquals( [$page->id => 'de'], $events[0]->langs );
        $this->assertEquals( [$page->id], $events[0]->ids );
        $this->assertEquals( ['de'], $events[0]->log()['fields']['langs'] );
        $this->assertEquals( 'page.ignored', $events[2]->broadcastAs() );
    }


    public function testTranslateMergeOrder()
    {
        $page = $this->page( [
            ['id' => 'e1', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'One']],
            ['id' => 'e2', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'Two']],
            ['id' => 'e3', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'Three']],
            ['id' => 'e4', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'Four']],
        ] );
        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );

        // the translation adds x1 after e2 and x0 at the start, edits e4 and deletes e3
        $content = array_column( (array) $de->latest->aux->content, null, 'id' );
        $content['e4']->data->text = 'Vier';
        Variants::save( $page->id, 'de', ['content' => [
            ['id' => 'x0', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'Nur DE start']],
            $content['e1'], $content['e2'],
            ['id' => 'x1', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'Nur DE']],
            $content['e4'],
        ]], $this->user );

        // the source edits e1, deletes e2, adds n1 and moves e4 to the start of another group
        Pages::save( $page->id, ['content' => [
            ['id' => 'e4', 'type' => 'text', 'group' => 'footer', 'data' => ['text' => 'Four']],
            ['id' => 'e1', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'One changed']],
            ['id' => 'n1', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'New']],
            ['id' => 'e3', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'Three']],
        ]], $this->user );

        $this->sent = [];
        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );
        $content = (array) $de->latest->aux->content;

        // x1 followed e2 which is gone, so it stays after e1
        $this->assertEquals( ['x0', 'e4', 'e1', 'x1', 'n1'], array_column( $content, 'id' ) );
        $this->assertEquals( ['main', 'footer', 'main', 'main', 'main'], array_column( $content, 'group' ) );
        $this->assertEquals( 'Vier', $content[1]->data->text );
        $this->assertEquals( '[de] One changed', $content[2]->data->text );
        $this->assertEquals( 'Nur DE', $content[3]->data->text );
        $this->assertEquals( '[de] New', $content[4]->data->text );

        // only changed items are sent for translation
        $this->assertEquals( [['One changed', 'New']], $this->sent );
        $this->assertFalse( PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->value( 'stale' ) );
    }


    public function testTranslateLocalizedReference()
    {
        $el = fn( $name ) => Elements::add( ['type' => 'text', 'name' => $name, 'data' => ['text' => $name]], $this->user )->id;
        [$sharedEn, $sharedDe, $sharedNew, $otherEn, $otherNew] = array_map( $el, ['shared-en', 'shared-de', 'shared-new', 'other-en', 'other-new'] );

        $page = $this->page( [
            ['id' => 'r1', 'type' => 'reference', 'refid' => $sharedEn],
            ['id' => 'r2', 'type' => 'reference', 'refid' => $otherEn],
        ] );
        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );

        $content = (array) $de->latest->aux->content;
        $content[0]->refid = $sharedDe;
        $this->savePage( $page->id, ['content' => $content], 'de' );

        $this->savePage( $page->id, ['content' => [
            ['id' => 'r1', 'type' => 'reference', 'refid' => $sharedNew],
            ['id' => 'r2', 'type' => 'reference', 'refid' => $otherNew],
        ]] );

        $this->sent = [];
        $content = (array) Variants::translate( $page->id, 'de', $this->user, $this->translator() )->latest->aux->content;

        $this->assertEquals( $sharedDe, $content[0]->refid );
        $this->assertEquals( $otherNew, $content[1]->refid );
        $this->assertEquals( [], $this->sent );
    }


    public function testTranslateNotLinked()
    {
        $page = $this->page();
        Variants::add( $page->id, 'de', $this->user );
        $this->savePage( $page->id, ['content' => [
            ['id' => 'imp1', 'type' => 'text', 'data' => ['text' => 'Importiert']],
        ]], 'de' );

        PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->update( ['hashes' => '{}'] );

        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );

        $this->assertEquals( ['el1', 'el2'], array_column( (array) $de->latest->aux->content, 'id' ) );
        $this->assertNotEmpty( PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->firstOrFail()->hashes );
    }


    public function testTranslateUntranslatedCopy()
    {
        $page = $this->page();
        $de = Variants::translate( $page->id, 'de', $this->user );
        $variant = PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->firstOrFail();

        $this->assertTrue( $variant->stale );
        $this->assertSame( '', $variant->hashes['el:el1'] );
        $this->assertSame( '', $variant->hashes['page:title'] );
        $this->assertSame( '', $variant->hashes['page:slug'] );
        $this->assertNotSame( '', $variant->hashes['page:order'] );
        $this->assertNotSame( '', $variant->hashes['page:type'] );
        $this->assertEquals( 'Hello', $de->latest->aux->content[0]->data->text );
        $this->assertEquals( 'editor@testbench', $de->latest->editor );
        $this->assertEquals( $page->path . '-de', $variant->path );

        // the next translation with AI translates the copied texts
        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );

        $this->assertEquals( '[de] Hello', $de->latest->aux->content[0]->data->text );
        $this->assertFalse( PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->value( 'stale' ) );
        $this->assertArrayNotHasKey( 'page:slug', PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->firstOrFail()->hashes );

        // the copied path gets the translated slug
        $this->assertEquals( Utils::slugify( '[de] ' . str_replace( '-', ' ', $page->path ) ), $de->latest->data->path );
    }


    public function testTranslateWithoutReferencePermissions()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $element = Element::firstOrFail();
        $content = [
            ['id' => 'el1', 'type' => 'image', 'group' => 'main', 'data' => ['file' => ['id' => $file->id, 'type' => 'file']]],
            ['id' => 'el2', 'type' => 'reference', 'group' => 'main', 'refid' => $element->id],
        ];
        $page = $this->page( $content );
        $user = new \App\Models\User( [
            'name' => 'Translator', 'email' => 'translator@testbench', 'password' => 'secret',
            'cmsperms' => array_values( array_diff( \Aimeos\Cms\Permission::all(), ['file:view', 'element:view'] ) ),
        ] );

        // the references are taken over from the source for new and existing variants
        foreach( ['First', 'Second'] as $title )
        {
            Pages::save( $page->id, ['title' => $title], $this->user );
            $de = Variants::translate( $page->id, 'de', $user, $this->translator() );

            $this->assertSame( '[de] ' . $title, $de->latest->data->title );
            $this->assertSame( [$file->id], $de->latest->files()->pluck( 'cms_files.id' )->all() );
            $this->assertSame( [$element->id], $de->latest->elements()->pluck( 'cms_elements.id' )->all() );
        }

        // the translation state is saved together with the new version
        Pages::save( $page->id, ['title' => 'Third'], $this->user );
        $updates = 0;
        DB::connection( config( 'cms.db' ) )->listen( function( $query ) use ( &$updates ) {
            $updates += (int) preg_match( '/^update \W?cms_page_variants\W/i', $query->sql );
        } );
        Variants::translate( $page->id, 'de', $user, $this->translator() );

        $this->assertSame( 1, $updates );
        $this->assertFalse( PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->value( 'stale' ) );

        // but users can't add references to the variant themselves
        $other = File::where( 'id', '!=', $file->id )->firstOrFail();
        $content[0]['data']['file']['id'] = $other->id;

        $this->expectException( PermissionException::class );
        Variants::save( $page->id, 'de', ['content' => $content], $user );
    }


    public function testTranslateUntranslatedCopyKeepsChangedPath()
    {
        $page = $this->page();
        Variants::translate( $page->id, 'de', $this->user );
        $this->savePage( $page->id, ['path' => 'eigener-pfad'], 'de' );

        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );

        $this->assertEquals( '[de] Hello', $de->latest->aux->content[0]->data->text );
        $this->assertEquals( 'eigener-pfad', $de->latest->data->path );
    }


    public function testTranslateSkipsDataFields()
    {
        $page = $this->page( [
            ['id' => 'p1', 'type' => 'pricing', 'data' => ['title' => 'Plans', 'items' => [
                ['id' => 'i1', 'name' => 'Basic', 'features' => '* Fast', 'prices' => [
                    ['id' => 'pr1', 'kind' => 'subscription', 'currency' => 'EUR', 'reference' => 'price_123',
                        'label' => 'Monthly', 'unit' => 'month'],
                ]],
            ]]],
            ['id' => 'c1', 'type' => 'code', 'data' => ['language' => 'php', 'text' => 'echo "Hello";']],
            ['id' => 'h1', 'type' => 'html', 'data' => ['text' => '<p>Raw</p>']],
            ['id' => 't1', 'type' => 'table', 'data' => ['title' => 'Table', 'table' => [['Head', ''], ['Cell', '42']]]],
        ] );

        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );
        $content = (array) $de->latest->aux->content;
        $item = $content[0]->data->items[0];

        $this->assertEquals( '[de] Basic', $item->name );
        $this->assertEquals( '[de] * Fast', $item->features );
        $this->assertEquals( '[de] Monthly', $item->prices[0]->label );
        $this->assertEquals( 'EUR', $item->prices[0]->currency );
        $this->assertEquals( 'price_123', $item->prices[0]->reference );
        $this->assertEquals( 'month', $item->prices[0]->unit );
        $this->assertEquals( 'echo "Hello";', $content[1]->data->text );
        $this->assertEquals( '<p>Raw</p>', $content[2]->data->text );
        $this->assertEquals( [['[de] Head', ''], ['[de] Cell', '[de] 42']], $content[3]->data->table );

        $this->assertNotContains( 'echo "Hello";', $this->sent[0] );
        $this->assertNotContains( '<p>Raw</p>', $this->sent[0] );
    }


    public function testTranslateRewritesLinks()
    {
        Route::get( '{path?}', fn() => '' )->where( 'path', '.*' )->name( 'cms.page' );
        Route::getRoutes()->refreshNameLookups();

        $about = $this->page();
        $other = $this->page();
        $de = Variants::translate( $about->id, 'de', $this->user, $this->translator() );
        $dePath = PageVariant::where( 'page_id', $about->id )->where( 'lang', 'de' )->value( 'path' );

        $page = $this->page( [
            ['id' => 'h1', 'type' => 'hero', 'data' => ['title' => 'Hero', 'buttons' => [
                ['label' => 'About', 'url' => '/' . $about->path . '?a=1#team'],
                ['label' => 'Other', 'url' => '/' . $other->path],
                ['label' => 'Absolute', 'url' => url( $about->path )],
                ['label' => 'External', 'url' => 'https://example.org/' . $about->path],
            ]]],
            ['id' => 't1', 'type' => 'text', 'data' => ['text' => "[About](/{$about->path}) and [Other](/{$other->path})\n\n[ref]: /{$about->path}"]],
        ], ['to' => '/' . $about->path] );

        $result = Variants::translate( $page->id, 'de', $this->user, $this->translator() );
        $content = (array) $result->latest->aux->content;
        $buttons = $content[0]->data->buttons;

        $this->assertNotEquals( $about->path, $dePath );
        $this->assertEquals( '/' . $dePath . '?a=1#team', $buttons[0]->url );
        $this->assertEquals( '/' . $other->path, $buttons[1]->url );
        $this->assertEquals( url( $dePath ), $buttons[2]->url );
        $this->assertEquals( 'https://example.org/' . $about->path, $buttons[3]->url );
        $this->assertEquals( "[de] [About](/{$dePath}) and [Other](/{$other->path})\n\n[ref]: /{$dePath}", $content[1]->data->text );
        $this->assertEquals( '/' . $dePath, $result->latest->data->to );
    }


    public function testTranslateMetaAndConfig()
    {
        $page = $this->page( null, [
            'meta' => [
                'meta-tags' => ['type' => 'meta-tags', 'data' => ['description' => 'About us', 'keywords' => 'cms'], 'files' => []],
                'canonical' => ['type' => 'canonical', 'data' => ['url' => 'https://example.com/about'], 'files' => []],
            ],
            'config' => ['website' => ['type' => 'website', 'data' => ['title' => 'My site'], 'files' => []]],
            'theme' => 'cms',
        ] );

        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );

        $this->assertEquals( '[de] About us', $de->latest->aux->meta->{'meta-tags'}->data->description );
        $this->assertObjectNotHasProperty( 'canonical', $de->latest->aux->meta );
        $this->assertEquals( 'My site', $de->latest->aux->config->{'website'}->data->title );

        // the translation uses another theme and keeps it with "Ignore changes"
        $this->savePage( $page->id, ['theme' => 'other'], 'de' );
        $this->savePage( $page->id, ['theme' => 'new', 'config' => [
            'website' => ['type' => 'website', 'data' => ['title' => 'New title'], 'files' => []],
        ]] );
        Pages::publishMany( [$page->id], $this->user );

        $this->assertTrue( PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->value( 'stale' ) );

        $de = Variants::ignoreMany( [$page->id], 'de', $this->user )->firstOrFail();
        $variant = PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->firstOrFail();

        $this->assertFalse( $variant->stale );
        $this->assertFalse( $de->stale );
        $this->assertEquals( 'other', PageView::language( 'de' )->with( 'latest' )->findOrFail( $page->id )->latest->data->theme );

        $this->savePage( $page->id, ['name' => 'Renamed'] );
        $this->sent = [];
        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );

        $this->assertEquals( 'other', $de->latest->data->theme );
        $this->assertEquals( '[de] Renamed', $de->latest->data->name );
        $this->assertEquals( [['Renamed']], $this->sent );
    }


    public function testTranslateKeepsConfigWithoutPermission()
    {
        $config = fn( string $title ) => ['website' => ['type' => 'website', 'data' => ['title' => $title], 'files' => []]];
        $page = $this->page( null, ['config' => $config( 'My site' )] );
        Variants::translate( $page->id, 'de', $this->user, $this->translator() );

        $this->savePage( $page->id, ['name' => 'Renamed', 'config' => $config( 'New title' )] );

        $user = new \App\Models\User( [
            'name' => 'Translator',
            'email' => 'translator@testbench',
            'password' => 'secret',
            'cmsperms' => array_values( array_diff( \Aimeos\Cms\Permission::all(), ['page:config'] ) ),
        ] );
        $de = Variants::translate( $page->id, 'de', $user, $this->translator() );

        $this->assertEquals( '[de] Renamed', $de->latest->data->name );
        $this->assertEquals( 'My site', $de->latest->aux->config->{'website'}->data->title );
    }


    public function testTranslateKeepsPathAndDomain()
    {
        $page = $this->page();
        Variants::translate( $page->id, 'de', $this->user, $this->translator() );
        $this->savePage( $page->id, ['path' => 'eigener-pfad'], 'de' );

        $this->savePage( $page->id, ['title' => 'New title', 'path' => 'new-path'] );
        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );

        $this->assertEquals( '[de] New title', $de->latest->data->title );
        $this->assertEquals( 'eigener-pfad', $de->latest->data->path );
    }


    public function testTranslatePathPrefixAndCollision()
    {
        $parent = $this->page();
        $child = Pages::add( ['lang' => 'en', 'name' => 'Child', 'title' => 'Child', 'path' => 'child'],
            $this->user, parent: $parent->id );

        Variants::translate( $parent->id, 'de', $this->user, $this->translator() );
        $this->savePage( $parent->id, ['path' => 'eltern'], 'de' );
        Variants::publishMany( [$parent->id], 'de', $this->user );

        PageVariant::forceCreate( ['page_id' => $this->root()->id, 'lang' => 'de', 'path' => 'eltern/de-child', 'domain' => '', 'tenant_id' => 'test'] );

        Variants::translate( $child->id, 'de', $this->user, $this->translator() );

        $this->assertEquals( 'eltern/de-child-de', PageVariant::where( 'page_id', $child->id )->where( 'lang', 'de' )->value( 'path' ) );
    }


    public function testTranslateLongTexts()
    {
        $parent = $this->page();
        $child = Pages::add( ['lang' => 'en', 'name' => str_repeat( 'Child ', 20 ), 'title' => str_repeat( 'Child ', 20 ), 'path' => 'child'],
            $this->user, parent: $parent->id );

        Variants::translate( $parent->id, 'de', $this->user, $this->translator() );
        $this->savePage( $parent->id, ['path' => str_repeat( 'p', 200 )], 'de' );
        Variants::publishMany( [$parent->id], 'de', $this->user );

        // generated texts longer than the columns are shortened instead of failing
        $de = Variants::translate( $child->id, 'de', $this->user, fn( array $texts ) => array_map( fn() => str_repeat( 'x', 300 ), $texts ) );
        $path = (string) PageVariant::where( 'page_id', $child->id )->where( 'lang', 'de' )->value( 'path' );

        $this->assertEquals( 255, mb_strlen( (string) $de->latest?->data->title ) );
        $this->assertEquals( 255, mb_strlen( (string) $de->latest?->data->name ) );
        $this->assertStringStartsWith( str_repeat( 'p', 200 ) . '/xxx', $path );
        $this->assertLessThanOrEqual( 255 - mb_strlen( '-de-99' ), mb_strlen( $path ) );
    }


    public function testTranslateExcessiveTexts()
    {
        $page = $this->page();

        // AI output much longer than the source is cut off
        $de = Variants::translate( $page->id, 'de', $this->user, fn( array $texts ) => array_map( fn() => str_repeat( 'x', 100000 ), $texts ) );
        $texts = array_column( array_map( fn( $el ) => (array) $el->data, (array) $de->latest?->aux->content ), 'text' );

        $this->assertNotEmpty( $texts );

        foreach( $texts as $text ) {
            $this->assertLessThan( 1000, mb_strlen( $text ) );
        }
    }


    public function testTranslateScheduledVariant()
    {
        $page = $this->page();
        Variants::translate( $page->id, 'de', $this->user, $this->translator() );
        Variants::publishMany( [$page->id], 'de', $this->user, now()->addDay()->toDateTimeString() );

        $scheduled = PageView::language( 'de' )->findOrFail( $page->id )->latest_id;

        $this->savePage( $page->id, ['title' => 'Changed'] );
        $de = Variants::translate( $page->id, 'de', $this->user, $this->translator() );

        $this->assertNotEquals( $scheduled, $de->latest_id );
        $this->assertNotNull( Version::findOrFail( $scheduled )->publish_at );
        $this->assertEquals( '[de] Changed', $de->latest->data->title );
    }


    public function testTranslateMergesEditorDraft()
    {
        $page = $this->page();
        Variants::translate( $page->id, 'de', $this->user, $this->translator() );
        $this->savePage( $page->id, ['title' => 'Changed'] );

        // an editor saves while the translation runs
        $translate = function( array $texts, string $to ) use ( $page ) {
            $this->savePage( $page->id, ['name' => 'Von Hand'], 'de' );
            return array_map( fn( $text ) => "[$to] $text", $texts );
        };

        $de = Variants::translate( $page->id, 'de', $this->user, $translate );

        $this->assertEquals( '[de] Changed', $de->latest->data->title );
        $this->assertEquals( 'Von Hand', $de->latest->data->name );
    }


    public function testTranslateMergesEditorDraftForType()
    {
        $content = fn( string $type, string $text ) => ['content' => [['id' => 'el1', 'type' => $type, 'group' => 'main', 'data' => ['text' => $text]]]];

        // translated texts can be the same, e.g. for names
        $page = $this->page( $content( 'text', 'A' )['content'] );
        Variants::translate( $page->id, 'de', $this->user, fn( array $texts ) => $texts );
        $this->savePage( $page->id, ['title' => 'Changed'] + $content( 'html', 'A' ) );

        // the type is from the source and the text from the editor who saved during the translation
        $de = Variants::translate( $page->id, 'de', $this->user, function( array $texts ) use ( $page, $content ) {
            $this->savePage( $page->id, $content( 'text', '<p>A<unknown>B</unknown></p>' ), 'de' );
            return $texts;
        } );

        $this->assertSame( 'html', $de->latest->aux->content[0]->type );
        $this->assertSame( '<p>AB</p>', $de->latest->aux->content[0]->data->text );
    }


    public function testTranslateErrors()
    {
        $page = $this->page();

        $this->expectException( Exception::class );
        Variants::translate( $page->id, 'en', $this->user, $this->translator() );
    }


    public function testTranslateTrashedVariant()
    {
        $page = $this->page();
        Variants::add( $page->id, 'de', $this->user );
        Variants::drop( $page->id, 'de', $this->user );

        $this->expectException( Exception::class );
        Variants::translate( $page->id, 'de', $this->user, $this->translator() );
    }


    public function testSavePageRestore()
    {
        $page = $this->page();
        Variants::translate( $page->id, 'de', $this->user );
        Variants::ignoreMany( [$page->id], 'de', $this->user )->firstOrFail();

        $de = Variants::save( $page->id, 'de', ['title' => 'Alt'], $this->user );
        $this->assertFalse( (bool) $de->stale );

        $de = Variants::revert( $page->id, 'de', ['title' => 'Restored'], $this->user );
        $variant = PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->firstOrFail();

        $this->assertTrue( (bool) $de->stale );
        $this->assertTrue( $variant->stale );
        $this->assertEquals( 'Restored', $de->latest->data->title );
    }


    public function testSavePageRestoreSource()
    {
        $page = $this->page();
        Variants::translate( $page->id, 'de', $this->user );
        Variants::ignoreMany( [$page->id], 'de', $this->user )->firstOrFail();

        $en = Variants::revert( $page->id, 'en', ['title' => 'Restored'], $this->user );

        $this->assertFalse( (bool) $en->stale );
        $this->assertFalse( PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->firstOrFail()->stale );
    }


    public function testIgnoreChangesSource()
    {
        $this->expectException( Exception::class );
        Variants::ignoreMany( [$this->page()->id], 'en', $this->user )->firstOrFail();
    }


    protected function page( ?array $content = null, array $input = [] ) : PageView
    {
        return Pages::add( $input + [
            'lang' => 'en', 'domain' => '', 'name' => 'Name', 'title' => 'Title', 'path' => 'var-' . substr( md5( uniqid() ), 0, 8 ),
            'content' => $content ?? [
                ['id' => 'el1', 'type' => 'text', 'data' => ['text' => 'Hello']],
                ['id' => 'el2', 'type' => 'heading', 'data' => ['title' => 'Heading', 'level' => 2]],
            ],
        ], $this->user, parent: $this->root()->id );
    }


    protected function savePage( string $id, array $input, ?string $lang = null ) : PageView
    {
        return $lang !== null ? Variants::save( $id, $lang, $input, $this->user ) : Pages::save( $id, $input, $this->user );
    }


    protected function translator() : \Closure
    {
        return function( array $texts, string $to ) {
            $this->sent[] = $texts;
            return array_map( fn( $text ) => "[$to] $text", $texts );
        };
    }
}
