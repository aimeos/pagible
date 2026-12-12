<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

use Illuminate\Database\Migrations\Migration;


return new class extends Migration
{
    private const FIELDS = ['status', 'cache'];


    public function down(): void
    {
    }


    public function up(): void
    {
        $db = \Aimeos\Cms\DB::connection();

        if( $db->getDriverName() !== 'pgsql' ) {
            return;
        }

        // filters compare the JSON values as text, indexes casted to smallint are never used
        foreach( self::FIELDS as $field )
        {
            $idx = "cms_versions_data_{$field}_tenant_id_id_index";
            $def = $db->selectOne( 'SELECT indexdef FROM pg_indexes WHERE schemaname = current_schema() AND indexname = ?', [$idx] );

            if( $def && str_contains( $def->indexdef, '::smallint' ) )
            {
                $db->statement( "DROP INDEX $idx" );
                $db->statement( "CREATE INDEX $idx ON cms_versions ((data->>'$field'), tenant_id, id)" );
            }
        }
    }
};
