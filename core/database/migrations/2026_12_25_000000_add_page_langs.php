<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


use Aimeos\Cms\Database\PageLangs;
use Aimeos\Cms\Database\PageViewSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;


/**
 * Adds the variant IDs by language to the pages, which are used by the language fallback.
 */
return new class extends Migration
{
    public function down(): void
    {
        // tables used by a view can't be changed in all databases
        PageViewSchema::drop();

        Schema::connection( \Aimeos\Cms\DB::name() )->table( 'cms_pages', fn( Blueprint $table ) => $table->dropColumn( 'langs' ) );

        PageViewSchema::create();
    }


    public function up(): void
    {
        $schema = Schema::connection( \Aimeos\Cms\DB::name() );

        if( !$schema->hasColumn( 'cms_pages', 'langs' ) ) {
            $schema->table( 'cms_pages', fn( Blueprint $table ) => $table->jsonb( 'langs' )->nullable() );
        }

        PageLangs::rebuild();
    }
};
