<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import;

use Illuminate\Database\Connection;


/**
 * Lists the tables and their columns of the source database.
 *
 * All tables of the current schema are listed lazily by one query instead of one query per table. Laravel 12+ lists
 * the tables of all schemas if no schema is passed, Laravel 11 only the ones of the current schema.
 */
class Tables
{
    /** @var array<string, bool>|null */
    protected ?array $tables = null;

    /** @var array<string, list<string>> Column names by table name */
    protected array $columns = [];
    /** @var array<string, array<string, int>> Positions by table name and lower-cased column name */
    protected array $lower = [];


    /**
     * @param Connection $db Connection to the source database
     */
    public function __construct( protected Connection $db )
    {
    }


    /**
     * Returns the columns of the table.
     *
     * @param string $table Table name without the connection table prefix
     * @return list<string> Column names or an empty list if the table doesn't exist
     */
    public function columns( string $table ): array
    {
        return $this->columns[$table] ??= $this->has( $table ) ? array_values( $this->db->getSchemaBuilder()->getColumnListing( $table ) ) : [];
    }


    /**
     * Tests if the table exists and contains the column, ignoring the case of the column name.
     *
     * @param string $table Table name without the connection table prefix
     * @param string $column Column name
     */
    public function hasColumn( string $table, string $column ): bool
    {
        $this->lower[$table] ??= array_flip( array_map( strtolower( ... ), $this->columns( $table ) ) );
        return isset( $this->lower[$table][strtolower( $column )] );
    }


    /**
     * Tests if the table exists.
     *
     * @param string $table Table name without the connection table prefix
     */
    public function has( string $table ): bool
    {
        if( $this->tables === null )
        {
            $schema = $this->db->getSchemaBuilder();
            $rows = method_exists( $schema, 'getCurrentSchemaName' ) ? $schema->getTables( $schema->getCurrentSchemaName() ) : $schema->getTables();
            $prefix = strtolower( $this->db->getTablePrefix() );
            $this->tables = [];

            foreach( $rows as $row ) {
                if( str_starts_with( $name = strtolower( $row['name'] ), $prefix ) ) {
                    $this->tables[substr( $name, strlen( $prefix ) )] = true;
                }
            }
        }

        return isset( $this->tables[strtolower( $table )] );
    }
}
