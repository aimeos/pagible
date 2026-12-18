<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


use Aimeos\Cms\Database\PageViewSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var int Maximum length of the page and file tags, e.g. for UUIDs */
    private const LENGTH = 40;


    /**
     * Keeps the compatibility migration irreversible because new installs own the columns in the base migrations.
     */
    public function down(): void
    {
    }


    /**
     * Adds the file tag to existing installations and widens the page tags and the generated tag column of the versions.
     */
    public function up(): void
    {
        $name = \Aimeos\Cms\DB::name();
        $schema = Schema::connection( $name );
        $db = DB::connection( $name );

        if( !$schema->hasColumn( 'cms_files', 'tag' ) )
        {
            $schema->table( 'cms_files', function( Blueprint $table ) {
                $table->string( 'tag', self::LENGTH )->default( '' )->after( 'name' );
                $table->index( ['tag', 'tenant_id'] );
            } );
        }

        // SQLite doesn't enforce string lengths
        if( $db->getDriverName() === 'sqlite' ) {
            return;
        }

        if( !$this->skip( $schema, 'cms_page_variants', 'tag' ) )
        {
            // PostgreSQL can't change columns used by the page view
            PageViewSchema::drop();
            $schema->table( 'cms_page_variants', fn( Blueprint $table ) => $table->string( 'tag', self::LENGTH )->change() );
            PageViewSchema::create();
        }

        // page and file versions share the generated tag column
        if( $this->skip( $schema, 'cms_versions', 'data_tag' ) ) {
            return;
        }

        match( $db->getDriverName() ) {
            'mysql', 'mariadb' => $db->statement( "ALTER TABLE cms_versions MODIFY COLUMN data_tag VARCHAR(" . self::LENGTH . ") GENERATED ALWAYS AS (JSON_UNQUOTE(JSON_EXTRACT(data, '$.tag'))) VIRTUAL" ),
            'sqlsrv' => $this->sqlsrv( $db ),
            default => null,
        };
    }


    /**
     * Tests if the column needs no change because it already has the tag length or doesn't exist.
     */
    private function skip( Builder $schema, string $table, string $column ): bool
    {
        $col = collect( $schema->getColumns( $table ) )->firstWhere( 'name', $column );
        return !$col || str_contains( (string) $col['type'], '(' . self::LENGTH . ')' );
    }


    /**
     * Replaces the computed tag column because SQL Server can't alter computed columns.
     */
    private function sqlsrv( Connection $db ): void
    {
        $db->statement( 'ALTER TABLE cms_versions DROP COLUMN data_tag' );
        $db->statement( "ALTER TABLE cms_versions ADD data_tag AS CAST(JSON_VALUE(data, '$.tag') AS VARCHAR(" . self::LENGTH . "))" );
    }
};
