<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;


return new class extends Migration
{
    public function up(): void
    {
        Schema::connection( \Aimeos\Cms\DB::name() )->create( 'cms_settings', function( Blueprint $table ) {
            $table->string( 'tenant_id', 250 );
            $table->string( 'key', 100 );
            $table->json( 'value' );
            $table->string( 'editor' );
            $table->timestamps();

            $table->primary( ['tenant_id', 'key'] );
        } );
    }


    public function down(): void
    {
        Schema::connection( \Aimeos\Cms\DB::name() )->dropIfExists( 'cms_settings' );
    }
};
