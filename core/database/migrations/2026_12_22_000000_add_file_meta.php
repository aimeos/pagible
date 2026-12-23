<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keeps the compatibility migration irreversible because new installs own the column in the base migration.
     */
    public function down(): void
    {
    }


    /**
     * Adds the meta data of the files like the focal point of images to existing installations.
     */
    public function up(): void
    {
        $schema = Schema::connection( \Aimeos\Cms\DB::name() );

        if( !$schema->hasColumn( 'cms_files', 'meta' ) )
        {
            $schema->table( 'cms_files', function( Blueprint $table ) {
                $table->json( 'meta' )->nullable();
            } );
        }
    }
};
