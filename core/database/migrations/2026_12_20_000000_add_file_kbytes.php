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
     * Adds the KiB of the stored files to existing installations, filled by the cms:sizes command.
     *
     * The index covers the sum of the sizes per tenant for checking the storage quota.
     */
    public function up(): void
    {
        $schema = Schema::connection( \Aimeos\Cms\DB::name() );

        if( $schema->hasColumn( 'cms_files', 'kbytes' ) ) {
            return;
        }

        $schema->table( 'cms_files', function( Blueprint $table ) {
            $table->unsignedInteger( 'kbytes' )->default( 0 )->after( 'previews' );
            $table->index( ['tenant_id', 'kbytes'] );
        } );
    }
};
