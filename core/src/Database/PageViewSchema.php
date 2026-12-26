<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Database;

use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\DB;
use Aimeos\Cms\Query\PageBuilder;


/**
 * Read-only view joining the page tree and all its language variants, and the tables its columns are stored in.
 *
 * Databases refuse to change tables used by a view (SQLite rebuilds the table, PostgreSQL
 * can't change column types), so migrations changing columns used by the view must drop
 * the view before and create it again afterwards. Until then, the PageView model can't be used.
 */
class PageViewSchema
{
    /** @var array<string, string> Page view columns of the variant columns which are also stored in cms_pages, and their real names */
    private const ALIAS_FIELDS = ['variant_id' => 'id', 'variant_deleted_at' => 'deleted_at'];

    /** @var list<string> Columns stored in both tables, the page view contains the ones of the variants */
    public const SHARED_FIELDS = ['created_at', 'updated_at'];


    /**
     * Creates the view or replaces an existing one.
     */
    public static function create() : void
    {
        $db = DB::connection();

        // tenant condition lets the tenant scope use the variant indexes
        $sql = $db->table( 'cms_pages as p' )->select( self::columns() )
            ->join( 'cms_page_variants as v', fn( $join ) => $join->on( 'v.page_id', '=', 'p.id' )->on( 'v.tenant_id', '=', 'p.tenant_id' ) )
            ->toSql();

        // MERGE keeps locking reads on the view locking the rows of the tables in MySQL
        $algorithm = in_array( $db->getDriverName(), ['mysql', 'mariadb'], true ) ? 'ALGORITHM=MERGE ' : '';

        self::drop();
        $db->statement( 'CREATE ' . $algorithm . 'VIEW ' . $db->getQueryGrammar()->wrapTable( PageBuilder::VIEW ) . ' AS ' . $sql );
    }


    /**
     * Returns the columns of the view selected from the pages aliased "p" and the variants aliased "v".
     *
     * @return list<string> Qualified column names including their aliases
     */
    public static function columns() : array
    {
        $cols = array_map( fn( $col ) => 'p.' . $col, Page::FIELDS );

        foreach( self::variantFields() as $alias => $col ) {
            $cols[] = $alias === $col ? 'v.' . $col : 'v.' . $col . ' as ' . $alias;
        }

        array_push( $cols, ...array_map( fn( $col ) => 'v.' . $col, self::SHARED_FIELDS ) );

        return $cols;
    }


    /**
     * Drops the view if it exists.
     */
    public static function drop() : void
    {
        $db = DB::connection();
        $db->statement( 'DROP VIEW IF EXISTS ' . $db->getQueryGrammar()->wrapTable( PageBuilder::VIEW ) );
    }


    /**
     * Returns the values of the page view columns stored in the cms_pages table.
     *
     * @param array<string, mixed> $values Column/value pairs of the page view
     * @return array<string, mixed> Column/value pairs of the page
     */
    public static function pageValues( array $values ) : array
    {
        return array_intersect_key( $values, array_flip( [...Page::FIELDS, ...self::SHARED_FIELDS] ) );
    }


    /**
     * Returns the page view columns stored in the cms_page_variants table besides the timestamps.
     *
     * @return array<string, string> Page view column names as keys and the variant column names as values
     */
    public static function variantFields() : array
    {
        return array_combine( PageVariant::FIELDS, PageVariant::FIELDS ) + self::ALIAS_FIELDS;
    }


    /**
     * Returns the values of the page view columns stored in the cms_page_variants table by their variant column names.
     *
     * @param array<string, mixed> $values Column/value pairs of the page view
     * @param bool $shared TRUE to include the columns stored in both tables, e.g. the timestamps
     * @return array<string, mixed> Column/value pairs of the variant
     */
    public static function variantValues( array $values, bool $shared = false ) : array
    {
        $result = [];

        foreach( self::variantFields() as $col => $name )
        {
            if( array_key_exists( $col, $values ) ) {
                $result[$name] = $values[$col];
            }
        }

        return $shared ? $result + array_intersect_key( $values, array_flip( self::SHARED_FIELDS ) ) : $result;
    }


    /**
     * Returns the values stored in the cms_page_variants table by their page view column names.
     *
     * @param array<string, mixed> $values Column/value pairs of the variant
     * @return array<string, mixed> Column/value pairs of the page view including the columns stored in both tables
     */
    public static function viewValues( array $values ) : array
    {
        $result = [];

        foreach( self::variantFields() as $col => $name )
        {
            if( array_key_exists( $name, $values ) ) {
                $result[$col] = $values[$name];
            }
        }

        return $result + array_intersect_key( $values, array_flip( self::SHARED_FIELDS ) );
    }
}
