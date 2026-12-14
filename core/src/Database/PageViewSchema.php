<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Database;

use Aimeos\Cms\Models\Page;
use Aimeos\Cms\DB;
use Aimeos\Cms\Query\PageBuilder;


/**
 * Read-only view joining the page tree and all its language variants.
 *
 * Databases refuse to change tables used by a view (SQLite rebuilds the table, PostgreSQL
 * can't change column types), so migrations changing columns used by the view must drop
 * the view before and create it again afterwards. Until then, the PageView model can't be used.
 */
class PageViewSchema
{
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

        foreach( PageBuilder::variantFields() as $alias => $col ) {
            $cols[] = $alias === $col ? 'v.' . $col : 'v.' . $col . ' as ' . $alias;
        }

        array_push( $cols, ...array_map( fn( $col ) => 'v.' . $col, PageBuilder::SHARED_FIELDS ) );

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
}
