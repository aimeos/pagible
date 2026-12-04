<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;


return new class extends Migration
{
    private const INDEX = 'cms_page_access_tenant_id_value_index';


    public function down(): void
    {
        $schema = Schema::connection( \Aimeos\Cms\DB::name() );

        if( $schema->hasIndex( 'cms_page_access', self::INDEX ) ) {
            $schema->table( 'cms_page_access', fn( Blueprint $table ) => $table->dropIndex( self::INDEX ) );
        }
    }


    public function up(): void
    {
        $schema = Schema::connection( \Aimeos\Cms\DB::name() );

        // the access values used by page restrictions are listed per tenant
        if( !$schema->hasIndex( 'cms_page_access', self::INDEX ) ) {
            $schema->table( 'cms_page_access', fn( Blueprint $table ) => $table->index( ['tenant_id', 'value'], self::INDEX ) );
        }
    }
};
