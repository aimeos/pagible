<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Validation;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;


class LanguageMigrationTest extends CoreTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected string $seeder = TestSeeder::class;


    public function testFixesElements(): void
    {
        $db = \Aimeos\Cms\DB::connection();
        $element = Element::firstOrFail();
        $data = $element->latest()->firstOrFail()->data;

        $db->table( 'cms_elements' )->where( 'id', $element->id )->update( ['lang' => 'EN'] );
        $db->table( 'cms_versions' )->where( 'id', $element->latest_id )
            ->update( ['lang' => 'en_US', 'data' => json_encode( ['lang' => 'en_US'] + (array) $data )] );

        $this->migrate();

        $element = Element::with( 'latest' )->findOrFail( $element->id );

        $this->assertSame( 'en', $element->lang );
        $this->assertSame( 'en-US', $element->latest->lang );
        $this->assertEquals( ['lang' => 'en-US'] + (array) $data, (array) $element->latest->data );
    }


    public function testFixesFiles(): void
    {
        $db = \Aimeos\Cms\DB::connection();
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $texts = ['en' => 'Photo', 'EN' => 'Old', 'pt_BR' => 'Foto', 'de' => null, 'fr' => 12, 'english' => 'A photo', 'es' => ['nested']];

        $db->table( 'cms_files' )->where( 'id', $file->id )->update( [
            'lang' => 'english', 'description' => json_encode( $texts ), 'transcription' => json_encode( ['A photo'] ),
        ] );
        $db->table( 'cms_versions' )->where( 'id', $file->latest_id )->update( [
            'aux' => json_encode( ['description' => $texts, 'transcription' => new \stdClass(), 'keep' => new \stdClass()] ),
        ] );

        Log::spy();
        $this->migrate();

        // the nested text and the ones of unknown languages if the default language already has a text
        Log::shouldHaveReceived( 'warning' )->with( 'Pagible: Removed text "english" from the description of file ' . $file->id )->once();
        Log::shouldHaveReceived( 'warning' )->with( 'Pagible: Removed text "es" from the description of file ' . $file->id )->once();
        Log::shouldHaveReceived( 'warning' )->with( 'Pagible: Removed text "EN" from the description of file ' . $file->id )->once();

        $expected = ['en' => 'Photo', 'pt-BR' => 'Foto', 'de' => null, 'fr' => '12'];
        $file = File::with( 'latest' )->findOrFail( $file->id );

        $this->assertNull( $file->lang );
        $this->assertEquals( (object) $expected, $file->description );
        $this->assertEquals( (object) ['en' => 'A photo'], $file->transcription );
        $this->assertEquals( (object) $expected, $file->latest->aux->description );
        $this->assertEquals( new \stdClass(), $file->latest->aux->keep );

        // the fixed values can be saved again
        Validation::limits( File::class, $file->toArray() );
    }


    public function testKeepsTextsOfUnknownLanguages(): void
    {
        $db = \Aimeos\Cms\DB::connection();
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $texts = json_encode( ['english' => 'Ein Foto', 'fr' => 'Une photo'] );

        $db->table( 'cms_files' )->where( 'id', $file->id )->update( ['lang' => 'DE', 'description' => $texts] );
        $db->table( 'cms_versions' )->where( 'id', $file->latest_id )
            ->update( ['lang' => 'de', 'aux' => json_encode( ['description' => json_decode( $texts )] )] );

        $this->migrate();

        $file = File::with( 'latest' )->findOrFail( $file->id );
        $expected = (object) ['de' => 'Ein Foto', 'fr' => 'Une photo'];

        $this->assertEquals( $expected, $file->description );
        $this->assertEquals( $expected, $file->latest->aux->description );
    }


    public function testKeepsValidRows(): void
    {
        $db = \Aimeos\Cms\DB::connection();
        $page = PageView::firstOrFail();
        $rows = fn() => array_map( fn( $table ) => $db->table( $table )->orderBy( 'id' )->get()->all(), ['cms_elements', 'cms_files', 'cms_versions'] );

        // versions of pages aren't changed
        $db->table( 'cms_versions' )->where( 'id', $page->latest_id )->update( ['lang' => 'en_US'] );
        $before = $rows();

        $this->migrate();

        $this->assertEquals( $before, $rows() );
    }


    private function migrate(): void
    {
        ( require dirname( __DIR__ ) . '/database/migrations/2026_12_25_000000_fix_file_element_languages.php' )->up();
    }
}
