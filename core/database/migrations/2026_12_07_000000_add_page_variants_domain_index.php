<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;


return new class extends Migration
{
    private const INDEX = 'cms_page_variants_tenant_id_deleted_at_domain_index';


    public function down(): void
    {
        $schema = Schema::connection( \Aimeos\Cms\DB::name() );

        if( $schema->hasIndex( 'cms_page_variants', self::INDEX ) ) {
            $schema->table( 'cms_page_variants', fn( Blueprint $table ) => $table->dropIndex( self::INDEX ) );
        }
    }


    public function up(): void
    {
        $schema = Schema::connection( \Aimeos\Cms\DB::name() );

        // the distinct page domains are listed per tenant for multi-domain routing
        if( !$schema->hasIndex( 'cms_page_variants', self::INDEX ) ) {
            $schema->table( 'cms_page_variants', fn( Blueprint $table ) => $table->index( ['tenant_id', 'deleted_at', 'domain'], self::INDEX ) );
        }
    }
};
