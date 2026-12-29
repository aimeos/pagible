<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Database\PageLangs;
use Aimeos\Cms\DB;
use Aimeos\Cms\Facades\Pages;
use Aimeos\Cms\Facades\Variants;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;


class PageLangsTest extends CoreTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp(): void
    {
        parent::setUp();

        config( ['cms.locales' => 'en,de,de-CH,fr'] );

        $this->user = new \App\Models\User( [
            'name' => 'Test editor',
            'email' => 'editor@testbench',
            'password' => 'secret',
            'cmsperms' => \Aimeos\Cms\Permission::all(),
        ] );
    }


    public function testCopy()
    {
        $page = $this->page();
        Variants::add( $page->id, 'de', $this->user );
        Variants::publish( $page->id, 'de', $this->user );

        $copy = Pages::copy( $page->id, $this->user );

        $this->assertCount( 2, $this->langs( $copy->id ) );
        $this->assertSynced();
    }


    public function testDirect()
    {
        $page = $this->page();
        Variants::add( $page->id, 'de', $this->user );
        Variants::add( $page->id, 'fr', $this->user );

        // updates by query and conditions which don't match any more afterwards
        PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->where( 'status', 0 )->update( ['status' => 1] );
        $this->assertEqualsCanonicalizing( ['en', 'de', '!fr'], array_keys( $this->langs( $page->id ) ) );

        PageVariant::where( 'page_id', $page->id )->where( 'lang', 'fr' )->orderBy( 'lang' )->delete();
        $this->assertEqualsCanonicalizing( ['en', 'de', '~fr'], array_keys( $this->langs( $page->id ) ) );

        PageVariant::onlyTrashed()->where( 'page_id', $page->id )->restore();
        $this->assertEqualsCanonicalizing( ['en', 'de', '!fr'], array_keys( $this->langs( $page->id ) ) );

        PageVariant::where( 'page_id', $page->id )->where( 'lang', 'fr' )->forceDelete();
        $this->assertEqualsCanonicalizing( ['en', 'de'], array_keys( $this->langs( $page->id ) ) );

        // changes by model
        $variant = PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->firstOrFail();
        $variant->forceFill( ['lang' => 'de-CH'] )->save();
        $this->assertEqualsCanonicalizing( ['en', 'de-CH'], array_keys( $this->langs( $page->id ) ) );

        $variant->delete();
        $this->assertEqualsCanonicalizing( ['en', '~de-CH'], array_keys( $this->langs( $page->id ) ) );

        $variant->restore();
        $this->assertEqualsCanonicalizing( ['en', 'de-CH'], array_keys( $this->langs( $page->id ) ) );

        $variant->forceDelete();
        $this->assertEquals( ['en'], array_keys( $this->langs( $page->id ) ) );
        $this->assertSynced();
    }


    public function testMigration()
    {
        $page = $this->page();
        Variants::add( $page->id, 'de', $this->user );
        $langs = $this->langs( $page->id );

        DB::connection()->table( 'cms_pages' )->update( ['langs' => null] );

        $migration = require dirname( __DIR__ ) . '/database/migrations/2026_12_25_000000_add_page_langs.php';
        $migration->up();

        $this->assertEquals( $langs, $this->langs( $page->id ) );
    }


    public function testOperations()
    {
        $page = $this->page();
        $source = $this->langs( $page->id );
        $this->assertCount( 1, $source );

        Variants::add( $page->id, 'de', $this->user );
        $this->assertArrayHasKey( '!de', $this->langs( $page->id ) );

        Variants::save( $page->id, 'de', ['status' => 1], $this->user );
        $this->assertArrayHasKey( '!de', $this->langs( $page->id ), 'Drafts must not change the published variants' );

        Variants::publish( $page->id, 'de', $this->user );
        $this->assertArrayHasKey( 'de', $this->langs( $page->id ) );
        $this->assertEquals( 'de', PageView::visible( 'de-CH' )->findOrFail( $page->id )->lang );

        Variants::drop( $page->id, 'de', $this->user );
        $this->assertEqualsCanonicalizing( ['en', '~de'], array_keys( $this->langs( $page->id ) ) );
        $this->assertEquals( 'de', PageView::fallback( 'de-CH', true )->findOrFail( $page->id )->lang );
        $this->assertEquals( 'en', PageView::visible( 'de-CH' )->findOrFail( $page->id )->lang );

        Variants::restore( $page->id, 'de', $this->user );
        $this->assertArrayHasKey( 'de', $this->langs( $page->id ) );

        Variants::save( $page->id, 'de', ['lang' => 'fr'], $this->user );
        Variants::publish( $page->id, 'de', $this->user );
        $this->assertArrayHasKey( 'fr', $this->langs( $page->id ) );
        $this->assertArrayNotHasKey( 'de', $this->langs( $page->id ) );

        Variants::purge( $page->id, 'fr', $this->user );
        $this->assertEquals( $source, $this->langs( $page->id ) );
        $this->assertSynced();
    }


    public function testOutdated()
    {
        $page = $this->page();
        Variants::add( $page->id, 'de', $this->user );
        Variants::save( $page->id, 'de', ['status' => 1], $this->user );
        Variants::publish( $page->id, 'de', $this->user );
        $this->assertEquals( 'de', PageView::live( null, 'de' )->findOrFail( $page->id )->lang );

        // visitors must not see trashed variants if the variant IDs haven't been updated
        DB::connection()->table( 'cms_page_variants' )->where( 'page_id', $page->id )->where( 'lang', 'de' )->update( ['deleted_at' => now()] );
        $this->assertNull( PageView::live( null, 'de' )->find( $page->id ) );

        PageLangs::sync( [$page->id] );
        $this->assertEquals( 'en', PageView::live( null, 'de' )->findOrFail( $page->id )->lang );
    }


    public function testPrune()
    {
        config( ['cms.prune' => 30] );

        $page = $this->page();
        Variants::add( $page->id, 'de', $this->user );
        Variants::drop( $page->id, 'de', $this->user );
        $this->assertArrayHasKey( '~de', $this->langs( $page->id ) );

        PageVariant::onlyTrashed()->update( ['deleted_at' => now()->subDays( 31 )] );
        ( new PageVariant() )->pruneAll();

        $this->assertEquals( ['en'], array_keys( $this->langs( $page->id ) ) );
        $this->assertEquals( 'en', PageView::fallback( 'de', true )->findOrFail( $page->id )->lang );
    }


    public function testPruneFailedTenant()
    {
        config( ['cms.prune' => 30] );
        Exceptions::fake();

        $pages = [$this->page(), $this->page()];

        foreach( $pages as $page ) {
            Variants::add( $page->id, 'de', $this->user );
            Variants::drop( $page->id, 'de', $this->user );
        }

        PageVariant::onlyTrashed()->update( ['deleted_at' => now()->subDays( 31 )] );
        // sorted by ID, so the variant of the tenant which can't be initialized is the first one
        DB::connection()->table( 'cms_page_variants' )->where( 'page_id', $pages[0]->id )->update( ['tenant_id' => 'other'] );

        $this->manageTenancy();

        try {
            $this->assertEquals( 2, ( new PageVariant() )->pruneAll() );
        } finally {
            $this->manageTenancy( false );
        }

        Exceptions::assertReportedCount( 1 );
        $this->assertEquals( ['en'], array_keys( $this->langs( $pages[1]->id ) ) );
    }


    public function testPublishSource()
    {
        $langs = ['de', 'de', 'fr'];
        $pages = array_map( fn() => $this->page(), $langs );

        foreach( $pages as $idx => $page ) {
            Pages::save( $page->id, ['lang' => $langs[$idx]], $this->user );
        }

        $db = DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();

        $published = Pages::publishMany( array_column( $pages, 'id' ), $this->user )->keyBy( 'id' );

        $queries = array_filter( array_column( $db->getQueryLog(), 'query' ), fn( $sql ) => preg_match( '/^update \S*cms_pages\S* set \S*source\S* =/', $sql ) );
        $db->disableQueryLog();

        // one statement per language, not per page
        $this->assertCount( 2, $queries );

        foreach( $pages as $idx => $page )
        {
            $this->assertEquals( $langs[$idx], $published[$page->id]->source );
            $this->assertEquals( $langs[$idx], $db->table( 'cms_pages' )->where( 'id', $page->id )->value( 'source' ) );
            $this->assertEquals( [$langs[$idx]], array_keys( $this->langs( $page->id ) ) );
        }

        $this->assertSynced();
    }


    public function testQualified()
    {
        $page = $this->page();
        Variants::add( $page->id, 'de', $this->user );

        PageVariant::where( 'page_id', $page->id )->where( 'lang', 'de' )->update( ['cms_page_variants.status' => 1] );
        $this->assertEqualsCanonicalizing( ['en', 'de'], array_keys( $this->langs( $page->id ) ) );

        PageVariant::join( 'cms_versions as ver', 'ver.id', '=', 'cms_page_variants.latest_id' )
            ->where( 'cms_page_variants.page_id', $page->id )->where( 'cms_page_variants.lang', 'de' )->delete();
        $this->assertEqualsCanonicalizing( ['en', '~de'], array_keys( $this->langs( $page->id ) ) );
        $this->assertSynced();
    }


    public function testRandom()
    {
        mt_srand( 4321 );

        $ids = [];

        for( $i = 0; $i < 6; $i++ )
        {
            $ids[] = $id = $this->page()->id;
            Variants::add( $id, 'de', $this->user );
            Variants::add( $id, 'de-CH', $this->user );
        }

        for( $round = 0; $round < 10; $round++ )
        {
            foreach( PageVariant::withTrashed()->whereIn( 'page_id', $ids )->get() as $variant )
            {
                $variant->forceFill( [
                    'status' => mt_rand( 0, 2 ),
                    // source variants can't be trashed
                    'deleted_at' => $variant->lang !== 'en' && mt_rand( 0, 2 ) === 0 ? now() : null,
                ] )->save();
            }

            $variants = PageVariant::withTrashed()->whereIn( 'page_id', $ids )->get()->groupBy( 'page_id' );

            foreach( ['de-CH', 'de', 'en', 'fr', 'invalid!'] as $lang )
            {
                foreach( ['fallback', 'visible', 'trashed'] as $mode )
                {
                    $expected = $variants->map( function( $list ) use ( $lang, $mode ) {
                        $list = $list->keyBy( 'lang' );

                        foreach( Utils::chain( $lang ) as $code )
                        {
                            if( isset( $list[$code] ) && ( $mode === 'trashed' || !$list[$code]->trashed() && ( $mode === 'fallback' || $list[$code]->status !== 0 ) ) ) {
                                return (string) $list[$code]->id;
                            }
                        }

                        return (string) $list['en']->id;
                    } );

                    $query = $mode === 'visible' ? PageView::visible( $lang ) : PageView::fallback( $lang, $mode === 'trashed' );
                    $actual = $query->whereIn( 'id', $ids )->pluck( 'variant_id', 'id' );
                    $this->assertEquals( $expected->sortKeys()->all(), $actual->sortKeys()->all(), "Round $round, $mode $lang" );
                }
            }
        }

        mt_srand();
        $this->assertSynced();
    }


    public function testRebuild()
    {
        $page = $this->page();
        $langs = $this->langs( $page->id );
        $table = fn() => DB::connection()->table( 'cms_pages' );

        $table()->update( ['langs' => null] );
        PageLangs::rebuild( 'other' );
        $this->assertNull( $table()->where( 'id', $page->id )->value( 'langs' ) );

        PageLangs::rebuild( (string) $page->tenant_id );
        $this->assertEquals( $langs, $this->langs( $page->id ) );
    }


    /**
     * Checks that rebuilding the variant IDs doesn't change them.
     */
    protected function assertSynced() : void
    {
        $values = fn() => DB::connection()->table( 'cms_pages' )->orderBy( 'id' )->pluck( 'langs', 'id' )
            ->map( function( $json ) {
                $list = json_decode( (string) $json, true );
                ksort( $list );
                return $list;
            } )->all();

        $before = $values();
        PageLangs::rebuild();
        $this->assertEquals( $values(), $before );
    }


    /**
     * Returns the variant IDs stored in the page.
     *
     * @return array<string, string>
     */
    protected function langs( string $id ) : array
    {
        return (array) json_decode( (string) DB::connection()->table( 'cms_pages' )->where( 'id', $id )->value( 'langs' ), true );
    }


    protected function page() : PageView
    {
        $page = Pages::add( ['lang' => 'en', 'name' => 'Test', 'title' => 'Test', 'path' => Utils::uid(), 'status' => 1], $this->user );

        return Pages::publish( $page->id, $this->user );
    }
}
