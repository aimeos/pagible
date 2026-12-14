<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Query;

use Aimeos\Cms\Database\PageViewSchema;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\PageStatus;
use Aimeos\Cms\Utils;
use Illuminate\Contracts\Database\Query\Expression as ExpressionContract;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;


/**
 * Base query builder for the page view
 *
 * Pages are stored in two tables: cms_pages contains the tree structure and
 * cms_page_variants one row per page and language. The builder reads from the
 * cms_page_view view joining both tables and a condition added by the Variant
 * scope selects the variant of each page. Language fallbacks replace the view
 * by a derived table of the same name. The view is read-only, the Page
 * model writes the tree columns to cms_pages and the PageVariant model the
 * language specific ones to cms_page_variants.
 */
class PageBuilder extends Builder
{
    /** @var string Name of the view joining the pages and their variants */
    public const VIEW = 'cms_page_view';

    /** @var int Maximum number of rows read by queries with the SQL Server join hint */
    private const HINT_ROWS = 1000;

    /** @var array<string, string> Page view columns of the variant columns which are also stored in cms_pages, and their real names */
    private const ALIAS_FIELDS = ['variant_id' => 'id', 'variant_deleted_at' => 'deleted_at'];

    /** @var list<string> Columns stored in both tables, the page view contains the ones of the variants */
    public const SHARED_FIELDS = ['created_at', 'updated_at'];

    /** @var array{0: string, 1: string|null, 2: bool}|null Mode, value and trashed flag of the variant condition */
    private ?array $variant = null;

    /** @var bool TRUE if the page view is replaced by the derived table of a language fallback */
    private bool $derived = false;

    /** @var string|null Query hint added while a query of the language fallback is executed, "sqlsrv", "sqlsrv-order" or "mysql" */
    private ?string $hint = null;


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
     * Set the table which the query is targeting.
     *
     * The variant condition only applies to the page view, so it's removed if another table
     * is used or the page view is aliased. The nested set builds subqueries on the page view, e.g. for
     * has('ancestors') or whereAncestorOf(), and the condition would refer to the row of the outer query.
     *
     * @param \Closure|Builder|\Illuminate\Contracts\Database\Query\Expression|string $table
     * @param string|null $as
     * @return $this
     */
    public function from( $table, $as = null )
    {
        if( $this->variant !== null )
        {
            $this->wheres = self::withoutVariant( $this->wheres );
            $this->variant = null;
        }

        $this->derived = false;

        return parent::from( $table, $as );
    }


    /**
     * Uses the page view and selects the variant by the given mode.
     *
     * The condition selecting the variants is added by the Variant scope when the query is executed,
     * so the where clauses of the query are grouped and can't bypass the condition.
     *
     * @param string $mode "source" for the source language, "lang" for one language, "fallback" for one language
     *  or the source language if a page has no variant in that language, "visible" for one language or the source
     *  language if a page has no published and enabled variant in that language, "variant" for one variant ID or "all"
     * @param string|null $value Language code or variant ID depending on the mode
     * @param bool $trashed Include soft-deleted variants
     * @return static Same builder for fluent interface
     */
    public function variants( string $mode, ?string $value = null, bool $trashed = false ) : static
    {
        if( !in_array( $mode, ['source', 'lang', 'fallback', 'visible', 'variant', 'all'], true ) ) {
            throw new \InvalidArgumentException( sprintf( 'Invalid page variant mode "%1$s"', $mode ) );
        }

        $this->from( self::VIEW );
        $this->variant = [$mode, $value, $trashed];

        return $this;
    }


    /**
     * Returns the variant condition of the query.
     *
     * @return array{0: string, 1: string|null, 2: bool}|null Mode, value and trashed flag or NULL if no variant is selected
     */
    public function variant() : ?array
    {
        return $this->variant;
    }


    /**
     * Adds a basic where clause, reading the variants of a tag by their index first.
     *
     * Only a few pages have a tag but databases like SQLite read all pages of the view before
     * checking the tag of their variants, so the variant IDs of the tag are selected by a subquery.
     *
     * @param \Closure|string|array<mixed>|\Illuminate\Contracts\Database\Query\Expression $column
     * @param mixed $operator
     * @param mixed $value
     * @param string $boolean
     * @return $this
     */
    public function where( $column, $operator = null, $value = null, $boolean = 'and' )
    {
        if( !in_array( $column, ['tag', self::VIEW . '.tag'], true ) || !$this->viewed() ) {
            return parent::where( $column, $operator, $value, $boolean );
        }

        [$value, $operator] = $this->prepareValueAndOperator( $value, $operator, func_num_args() === 2 );

        if( $operator === '=' && is_string( $value ) && $value !== '' ) {
            return $this->whereIn( self::VIEW . '.variant_id', fn( $q ) => $q->select( 'id' )->from( 'cms_page_variants' )->where( 'tag', $value ), $boolean );
        }

        return parent::where( $column, $operator, $value, $boolean );
    }


    /**
     * Adds the condition selecting the variants of the pages in the page view.
     *
     * @return static Same builder for fluent interface
     */
    public function whereVariant() : static
    {
        if( $this->variant === null ) {
            return $this;
        }

        // an already applied condition is replaced
        $this->wheres = self::withoutVariant( $this->wheres );

        if( $this->derived )
        {
            $this->from = self::VIEW;
            $this->derived = false;
        }

        [$mode, $value, $trashed] = $this->variant;
        $col = fn( string $name ) => self::VIEW . '.' . $name;
        $cond = $this->forNestedWhere();
        $literal = $this->literal( $value );

        switch( $mode )
        {
            case 'source':
                $cond->whereColumn( $col( 'lang' ), '=', $col( 'source' ) );
                $trashed = true;
                break;
            case 'lang':
                $cond->where( $col( 'lang' ), '=', $literal );
                break;
            case 'fallback':
            case 'visible':
                // "visible" only uses published and enabled variants of the language
                $this->fromFallback( (string) $value, $mode === 'visible', $trashed && $mode !== 'visible' );
                // the joins skip trashed variants and source variants can't be trashed, an additional condition
                // for trashed variants makes MySQL scan all variants and sort them instead of using the page order
                $trashed = true;
                break;
            case 'variant':
                $cond->where( $col( 'variant_id' ), '=', $literal );
                $trashed = true;
                break;
        }

        if( !$trashed ) {
            $cond->whereNull( $col( 'variant_deleted_at' ) );
        }

        // without bindings, the condition can be removed without updating the bindings of the query
        if( !empty( $cond->getBindings() ) ) {
            throw new \LogicException( 'The page variant condition must not use bindings' );
        }

        if( !empty( $cond->wheres ) ) {
            $this->wheres[] = ['type' => 'Nested', 'query' => $cond, 'boolean' => 'and', 'variant' => true];
        }

        return $this;
    }


    /**
     * Tests if the rows can be counted without joining the variants of the language fallback.
     *
     * Paginators can fetch one more row instead of counting all rows otherwise (see runPaginationCountQuery()).
     *
     * @return bool TRUE if counting is cheap, FALSE if it requires the joins of the language fallback
     */
    public function countable() : bool
    {
        return !$this->derived || $this->pageCountable();
    }


    /**
     * Counts the rows, counting the pages of the language fallback without joining the chain variants.
     *
     * @param \Illuminate\Contracts\Database\Query\Expression|string $columns
     * @return int<0, max> Number of rows
     * @see runPaginationCountQuery()
     */
    public function count( $columns = '*' )
    {
        if( $columns === '*' && $this->pageCountable() ) {
            return $this->pageCount()->count();
        }

        return parent::count( $columns );
    }


    /**
     * The page view is read-only, write pages using the Page and PageVariant models.
     *
     * @param mixed $id
     * @return int
     */
    public function delete( $id = null )
    {
        return $this->viewed() ? $this->readOnly() : parent::delete( $id );
    }


    /**
     * The page view is read-only, write pages using the Page and PageVariant models.
     *
     * @param array<int|string, mixed> $values
     * @return bool
     */
    public function insert( array $values )
    {
        return $this->viewed() ? $this->readOnly() : parent::insert( $values );
    }


    /**
     * The page view is read-only, write pages using the Page and PageVariant models.
     *
     * @param array<string, mixed> $values
     * @param string|null $sequence
     * @return int
     */
    public function insertGetId( array $values, $sequence = null )
    {
        return $this->viewed() ? $this->readOnly() : parent::insertGetId( $values, $sequence );
    }


    /**
     * Returns the SQL of the query including the query hints added by runSelect().
     *
     * @return string SQL statement
     */
    public function toSql()
    {
        $sql = parent::toSql();

        return match( $this->hint ) {
            'sqlsrv' => $sql . ' option (fast ' . ( (int) $this->offset + (int) $this->limit ) . ', loop join, force order)',
            'sqlsrv-order' => $sql . ' option (force order)',
            'mysql' => str_starts_with( $sql, 'select ' ) ? 'select straight_join ' . substr( $sql, strlen( 'select ' ) ) : $sql,
            default => $sql,
        };
    }


    /**
     * The page view is read-only, write pages using the Page and PageVariant models.
     *
     * @param array<string, mixed> $values
     * @return int
     */
    public function update( array $values )
    {
        return $this->viewed() ? $this->readOnly() : parent::update( $values );
    }


    /**
     * Uses the variant of the first language of the fallback chain or the source variant if there is none.
     *
     * The page view is replaced by a derived table of the same name which joins the variants of the
     * chain languages by the unique page/language index, so the columns used by the query stay
     * unambiguous and the databases merge the derived table into the query. The source variant is
     * joined by the page/language index too and the selected variant by the first ID found, because
     * PostgreSQL can't estimate a join by the coalesced language and sorts all pages instead of
     * reading them in the order of the page index until the limit is reached.
     *
     * The databases only merge the derived table as long as it contains plain joins and conditions.
     * Adding DISTINCT, GROUP BY, aggregates, LIMIT or UNION to it makes MySQL and MariaDB materialize
     * the joins for all pages before the conditions of the outer query are applied.
     *
     * @param string $lang Language code
     * @param bool $visible TRUE to use published and enabled variants of the languages only
     * @param bool $trashed TRUE to use trashed variants of the languages too
     */
    protected function fromFallback( string $lang, bool $visible, bool $trashed ) : void
    {
        $grammar = $this->getGrammar();
        $query = $this->newQuery()->select( PageViewSchema::columns() )->from( 'cms_pages as p' );
        $cols = [];

        foreach( Utils::chain( $lang ) as $idx => $code )
        {
            $alias = 'f' . $idx;
            $cols[] = $grammar->wrap( $alias . '.id' );

            $query->leftJoin( 'cms_page_variants as ' . $alias, function( $join ) use ( $alias, $code, $visible, $trashed ) {
                $join->on( $alias . '.page_id', '=', 'p.id' )->on( $alias . '.tenant_id', '=', 'p.tenant_id' );
                $join->where( $alias . '.lang', '=', $this->literal( $code ) )
                    // for "visible" only published and enabled variants
                    ->when( $visible, fn( $q ) => $q->where( $alias . '.status', '<>', new Expression( (string) PageStatus::Disabled->value ) ) )
                    ->when( !$trashed, fn( $q ) => $q->whereNull( $alias . '.deleted_at' ) );
            } );
        }

        // invalid language codes have no chain and use the source variants
        $source = $cols ? 's' : 'v';

        $query->join( 'cms_page_variants as ' . $source, fn( $join ) => $join->on( $source . '.page_id', '=', 'p.id' )
            ->on( $source . '.tenant_id', '=', 'p.tenant_id' )->on( $source . '.lang', '=', 'p.source' ) );

        if( $cols )
        {
            $id = new Literal( 'COALESCE(' . implode( ', ', $cols ) . ', ' . $grammar->wrap( 's.id' ) . ')' );
            $query->join( 'cms_page_variants as v', 'v.id', '=', $id );
        }

        // the selected variant is one of the variants of the page, so only pages with a variant of the path can match
        if( ( $path = self::wherePath( $this->wheres ) ) !== null ) {
            $query->whereIn( 'p.id', fn( $q ) => $q->select( 'page_id' )->from( 'cms_page_variants' )->where( 'path', '=', $this->literal( $path ) ) );
        }

        if( !empty( $query->getBindings() ) ) {
            throw new \LogicException( 'The page variant condition must not use bindings' );
        }

        parent::fromSub( $query, self::VIEW );
        $this->derived = true;
    }


    /**
     * Returns the quoted value as SQL expression.
     *
     * @param string|null $value Language code or variant ID
     * @return Literal Quoted value
     */
    protected function literal( ?string $value ) : Literal
    {
        $conn = $this->getConnection();

        if( !$conn instanceof Connection ) {
            throw new \LogicException( 'The page view requires a database connection' );
        }

        return new Literal( $conn->escape( (string) $value ) );
    }


    /**
     * Rejects writes to the page view.
     *
     * @throws \LogicException Always
     */
    protected function readOnly() : never
    {
        throw new \LogicException( PageView::READONLY );
    }


    /**
     * Counts the rows for the paginator, counting the pages of the language fallback without joining the chain variants.
     *
     * The source variant of a page can't be trashed (see Variants::drop() and Variants::setSource()),
     * so each page has exactly one row in the derived table of the fallback. If the query only filters
     * by page columns, the pages are counted instead of joining the variants of all chain languages.
     *
     * @param array<int, string|\Illuminate\Contracts\Database\Query\Expression> $columns Columns
     * @return array<int, mixed> Rows with the count
     */
    protected function runPaginationCountQuery( $columns = ['*'] )
    {
        if( $columns === ['*'] && $this->pageCountable() )
        {
            return $this->pageCount()->runPaginationCountQuery( $columns );
        }

        return parent::runPaginationCountQuery( $columns );
    }


    /**
     * Tests if the pages can be counted instead of the rows of the page view.
     *
     * Each page has exactly one row in the language fallback and one source variant, which can't be trashed
     * (unique page, language and tenant), so the rows are counted from the pages table if the query only
     * filters by page columns.
     *
     * @return bool TRUE if counting the pages returns the number of rows, FALSE if not
     */
    protected function pageCountable() : bool
    {
        return ( $this->derived || ( $this->variant[0] ?? null ) === 'source' )
            && !$this->groups && !$this->havings && !$this->unions && !$this->joins && !$this->distinct
            && self::pageColumns( $this->wheres );
    }


    /**
     * Returns a query counting the pages instead of the rows of the page view.
     *
     * @return static Query on the cms_pages table with the conditions of this query
     */
    protected function pageCount() : static
    {
        // the page columns of the view keep their names if the pages table is aliased by the view name
        $query = $this->cloneWithout( ['columns', 'orders', 'limit', 'offset'] )->cloneWithoutBindings( ['select', 'order'] )
            ->from( 'cms_pages', self::VIEW );

        // MySQL and MariaDB use the tree index of the tenant and read the deleted_at column from every row
        // instead of counting the entries of the index containing both columns
        if( $this->grammar instanceof MySqlGrammar && self::tenantPages( $this->wheres ) ) {
            $query->forceIndex( 'cms_pages_deleted_at_tenant_id__lft__rgt_index' );
        }

        return $query;
    }


    /**
     * Tests if the query only selects the pages of the tenant which are not trashed.
     *
     * @param array<int, array<string, mixed>> $wheres Where clauses
     * @return bool TRUE if the conditions are only for the tenant and not trashed pages
     */
    protected static function tenantPages( array $wheres ) : bool
    {
        $name = fn( mixed $col ) => is_string( $col ) && str_starts_with( $col, self::VIEW . '.' ) ? substr( $col, strlen( self::VIEW ) + 1 ) : $col;
        $found = false;

        foreach( $wheres as $where )
        {
            if( !empty( $where['variant'] ) ) {
                continue;
            }

            $ok = match( $where['type'] ?? null ) {
                'Basic' => $name( $where['column'] ) === 'tenant_id' && $where['operator'] === '=',
                'Null' => $name( $where['column'] ) === 'deleted_at',
                default => false,
            };

            if( !$ok || ( $where['boolean'] ?? 'and' ) !== 'and' ) {
                return false;
            }

            $found = $found || $where['type'] === 'Null';
        }

        return $found;
    }


    /**
     * Runs the query, reading the pages of the language fallback in the order of the list on SQL Server and MySQL.
     *
     * SQL Server joins the variants of all pages by hash and sorts them afterwards to return
     * one page of a list, which is several times slower than reading only the rows of the
     * page by nested loops. The hint is added to executed queries only because subqueries
     * can't contain query hints. Nested loops are slower for many rows and the hint applies to all
     * joins of the query, so it's only used for the first rows of queries without additional joins.
     * The tables are also joined in the order of the derived table, for counts and trees without limit
     * too, because SQL Server otherwise may join all variants before the variants of the fallback languages
     * they are selected by, e.g. if the statistics were sampled while the tree was changed, and compares
     * every page with every variant. Queries with more rows or additional joins like the versions are
     * slower in the order of the derived table, so they are left to the optimizer.
     *
     * MySQL and MariaDB start with the variants table if the estimated rows of the conditions for
     * variant columns are low, e.g. for the status, and sort the rows of all pages afterwards. Lists
     * sorted by page columns join the tables in the order of the page view instead, so the rows are
     * read in the order of the page index until the limit is reached. Queries filtering by other variant
     * columns than the status are left to the optimizer because these filters can match only a few pages,
     * which are read faster from the variants and sorted afterwards than by walking all pages in order.
     *
     * @return array<int, mixed> Rows of the result
     */
    protected function runSelect()
    {
        $paged = $this->derived && $this->limit && !$this->unions && !$this->joins;
        $sqlsrv = $this->derived && !$this->unions && $this->grammar instanceof SqlServerGrammar;

        $this->hint = match( true ) {
            $sqlsrv && $paged && (int) $this->offset + (int) $this->limit <= self::HINT_ROWS => 'sqlsrv',
            $sqlsrv && !$this->limit && !$this->joins => 'sqlsrv-order',
            $paged && $this->grammar instanceof MySqlGrammar && !$this->distinct && self::pageOrders( (array) $this->orders )
                && self::pageColumns( $this->wheres, ['status', 'latest_id'], true ) => 'mysql',
            default => null,
        };

        try {
            return parent::runSelect();
        } finally {
            $this->hint = null;
        }
    }


    /**
     * Tests if the rows are only sorted by page columns stored in the cms_pages table.
     *
     * @param array<int, array<string, mixed>> $orders Order clauses
     * @return bool TRUE if the rows are sorted and only by page columns
     */
    protected static function pageOrders( array $orders ) : bool
    {
        foreach( $orders as $order )
        {
            $col = $order['column'] ?? null;
            $col = is_string( $col ) && str_starts_with( $col, self::VIEW . '.' ) ? substr( $col, strlen( self::VIEW ) + 1 ) : $col;

            if( !in_array( $col, Page::FIELDS, true ) ) {
                return false;
            }
        }

        return !empty( $orders );
    }


    /**
     * Tests if the builder reads from the page view.
     */
    protected function viewed() : bool
    {
        return $this->derived || is_string( $this->from ) && ( $this->from === self::VIEW || str_starts_with( $this->from, self::VIEW . ' ' ) );
    }


    /**
     * Tests if the where clauses only use page columns stored in the cms_pages table.
     *
     * The variant condition is skipped, unknown clause types and expressions are treated as variant columns.
     *
     * @param array<int, array<string, mixed>> $wheres Where clauses
     * @param array<int, string> $extra Additional columns treated as page columns
     * @param bool $subqueries TRUE to accept "where not exists" clauses, e.g. from whereDoesntHave(), and "in" subqueries of the columns
     * @return bool TRUE if only page columns are used
     */
    protected static function pageColumns( array $wheres, array $extra = [], bool $subqueries = false ) : bool
    {
        $page = fn( mixed $col ) => is_string( $col ) && in_array(
            str_starts_with( $col, self::VIEW . '.' ) ? substr( $col, strlen( self::VIEW ) + 1 ) : $col, [...Page::FIELDS, ...$extra], true
        );

        foreach( $wheres as $where )
        {
            if( !empty( $where['variant'] ) ) {
                continue;
            }

            // selective conditions, e.g. for scheduled versions, must be read before the pages
            if( !empty( $where['selective'] ) ) {
                return false;
            }

            $ok = match( $where['type'] ?? null ) {
                'Basic' => $page( $where['column'] ) && !$where['value'] instanceof ExpressionContract,
                'In', 'NotIn', 'InRaw', 'NotInRaw', 'Null', 'NotNull', 'between' => $page( $where['column'] ),
                'Column' => $page( $where['first'] ) && $page( $where['second'] ),
                'InSub' => $subqueries && $page( $where['column'] ),
                'Nested' => ( $where['query'] ?? null ) instanceof Builder && self::pageColumns( $where['query']->wheres, $extra, $subqueries ),
                'NotExists' => $subqueries,
                default => false,
            };

            if( !$ok ) {
                return false;
            }
        }

        return true;
    }


    /**
     * Returns the path all rows must match because of an equality condition combined by AND.
     *
     * The databases can't use the path index of the variants for conditions on the selected variant of the
     * language fallback and join the variants of all pages before, so the path is used to restrict the pages.
     *
     * @param array<int, array<string, mixed>> $wheres Where clauses
     * @return string|null Path or NULL if the rows don't need to match a path
     */
    protected static function wherePath( array $wheres ) : ?string
    {
        foreach( $wheres as $where )
        {
            if( ( $where['boolean'] ?? 'and' ) !== 'and' ) {
                return null;
            }
        }

        foreach( $wheres as $where )
        {
            $type = $where['type'] ?? null;

            if( $type === 'Basic' && in_array( $where['column'], ['path', self::VIEW . '.path'], true )
                && $where['operator'] === '=' && is_string( $where['value'] )
            ) {
                return $where['value'];
            }

            if( $type === 'Nested' && empty( $where['variant'] ) && ( $where['query'] ?? null ) instanceof Builder
                && ( $path = self::wherePath( $where['query']->wheres ) ) !== null
            ) {
                return $path;
            }
        }

        return null;
    }


    /**
     * Removes the variant condition from the where clauses.
     *
     * Eloquent scopes may group the existing where clauses, so nested clauses are checked too.
     *
     * @param array<int, array<string, mixed>> $wheres Where clauses
     * @return array<int, array<string, mixed>> Where clauses without the variant condition
     */
    protected static function withoutVariant( array $wheres ) : array
    {
        $result = [];

        foreach( $wheres as $where )
        {
            if( !empty( $where['variant'] ) ) {
                continue;
            }

            if( ( $where['type'] ?? null ) === 'Nested' && ( $where['query'] ?? null ) instanceof Builder )
            {
                // nested queries are shared by cloned builders
                $query = clone $where['query'];
                $query->wheres = self::withoutVariant( $query->wheres );

                if( empty( $query->wheres ) ) {
                    continue;
                }

                $where['query'] = $query;
            }

            $result[] = $where;
        }

        return $result;
    }
}
