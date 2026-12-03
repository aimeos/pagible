<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\SharedElements;
use Aimeos\Cms\Models\Element;
use Illuminate\Support\Facades\DB;


/**
 * Tests fetching the shared elements of the importers at once.
 */
class SharedElementsTest extends ImportTestAbstract
{
    public function testFetchPicksTheElementsSaveUses(): void
    {
        $element = fn( string $name, string $lang, string $editor, ?string $deleted = null ) => Element::forceCreate( [
            'lang' => $lang, 'type' => 'text', 'name' => $name, 'data' => ['type' => 'text', 'text' => $name], 'editor' => $editor, 'deleted_at' => $deleted,
        ] )->id;

        // live elements come first even if elements of the importer were trashed later
        $element( 'Live', 'en', 'importer', '2026-03-01 00:00:00' );
        $live = $element( 'Live', 'en', 'editor@example.com' );
        // the element trashed last by the importer is restored
        $element( 'Trashed', 'en', 'importer', '2026-01-01 00:00:00' );
        $trashed = $element( 'Trashed', 'en', 'importer', '2026-02-01 00:00:00' );
        // elements trashed by other editors aren't used
        $element( 'Other', 'en', 'editor@example.com', '2026-03-01 00:00:00' );
        $de = $element( 'Live', 'de', 'importer' );

        DB::connection()->enableQueryLog();
        $found = SharedElements::fetch( ['Live', 'Trashed', 'Other', 'Missing'], 'importer' );
        $queries = count( DB::connection()->getQueryLog() );
        DB::connection()->flushQueryLog();
        DB::connection()->disableQueryLog();

        $this->assertSame( 1, $queries );
        $this->assertSame( ['Live', 'Trashed'], array_keys( $found ) );
        $this->assertEquals( ['de' => $de, 'en' => $live], array_map( fn( $item ) => $item->id, $found['Live'] ) );
        $this->assertSame( $trashed, $found['Trashed']['en']->id ?? null );
        $this->assertSame( ['Live' => ['en' => $live]], array_map( fn( $list ) => array_map( fn( $item ) => $item->id, $list ), SharedElements::fetch( ['Live'], 'importer', 'en' ) ) );

        // save() returns the same elements with and without the fetched ones
        foreach( ['Live' => $live, 'Trashed' => $trashed] as $name => $id )
        {
            $text = Elements::create( 'text', ['text' => $name] );

            $this->assertSame( $id, SharedElements::save( $name, 'en', $text, [], 'importer', $found[$name]['en'] ) );
            $this->assertSame( $id, SharedElements::save( $name, 'en', $text, [], 'importer' ) );
        }

        // known misses create new elements without looking them up again
        DB::connection()->enableQueryLog();
        $id = SharedElements::save( 'Other', 'en', Elements::create( 'text', ['text' => 'New'] ), [], 'importer', false );
        $lookups = collect( DB::connection()->getQueryLog() )->filter( fn( $query ) => str_starts_with( $query['query'], 'select' ) && str_contains( $query['query'], '"name"' ) );
        DB::connection()->flushQueryLog();
        DB::connection()->disableQueryLog();

        $this->assertCount( 0, $lookups );
        $this->assertSame( 'New', Element::findOrFail( $id )->data->text ?? null );
        $this->assertSame( $id, SharedElements::fetch( ['Other'], 'importer', 'en' )['Other']['en']->id ?? null );
    }
}
