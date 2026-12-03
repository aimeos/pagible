<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

use Aimeos\Cms\Import\Database;
use Illuminate\Database\Connection;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\QueryException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;


/**
 * Reads the Joomla data the importer uses from a Joomla database.
 *
 * These are the articles and their texts, categories, menu items, languages, associations, custom fields
 * and their values, tags, modules, redirects, users, view levels and the extensions with their options.
 *
 * Records the callers filter or iterate, like the categories, menu items, modules or the article index, are returned as
 * (lazy) collections. Records fetched for given IDs, like the articles or texts, and values grouped or mapped by ID, like
 * the associations, field categories, module menus or user group titles, are returned as arrays.
 *
 * Only the menu items, the view levels and the associations are fetched once and kept because several callers use them,
 * the associations of the articles, categories and menu items together, see associations(). Like the other caches of the
 * Joomla import, the user groups, the user names and the options of the custom SQL fields are fetched on first use and
 * kept too, see userGroups(), userNames() and fieldOptions(). The user groups and the options of the SQL fields don't
 * grow with the imported articles, the user names do, so the oldest ones are removed if there are more than
 * USER_CACHE_SIZE. The other methods query the database on every call, their callers fetch them once and keep what
 * they need.
 */
class Reader
{
    /** Contexts of the associated articles, categories and menu items */
    public const ARTICLE_ASSOCIATIONS = Extensions::COMPONENT_CONTENT . '.item';
    public const CATEGORY_ASSOCIATIONS = Extensions::COMPONENT_CATEGORIES . '.item';
    public const MENU_ASSOCIATIONS = Extensions::COMPONENT_MENUS . '.item';

    /** Types of the tagged articles and categories, unlike the field contexts the one of the categories is singular */
    public const ARTICLE_TAGS = Extensions::COMPONENT_CONTENT . '.article';
    public const CATEGORY_TAGS = Extensions::COMPONENT_CONTENT . '.category';

    /** Columns of the publishing dates of the articles, menu items and modules */
    protected const SCHEDULE_COLUMNS = ['publish_up', 'publish_down'];

    /** Columns of the articles used by the import */
    protected const ARTICLE_COLUMNS = ['id', 'title', 'alias', 'catid', 'created', 'modified', 'featured', 'language',
        'access', ...self::SCHEDULE_COLUMNS, 'metadesc', 'metakey', 'metadata'];

    /** Columns of the articles needed for all articles to order and group them and to make their URLs unique */
    protected const INDEX_COLUMNS = ['id', 'catid', 'language', 'alias', 'title'];

    /** Columns of the articles needed for all articles to find the changed ones */
    protected const TIME_COLUMNS = ['created', 'modified'];

    /** Columns of the articles fetched by texts() when they are imported */
    protected const TEXT_COLUMNS = ['id', 'introtext', 'fulltext', 'images', 'urls', 'attribs'];

    /** Columns of the categories used by the import, Joomla updates "modified_time" whenever a category is saved */
    protected const CATEGORY_COLUMNS = ['id', 'parent_id', 'level', 'title', 'alias', 'access', 'published', 'language',
        'description', 'params', 'metadesc', 'metakey', 'metadata', 'modified_time'];

    /** Columns of the menu items used by the import */
    protected const MENU_COLUMNS = ['id', 'menutype', 'parent_id', 'title', 'alias', 'link', 'type', 'access', ...self::SCHEDULE_COLUMNS,
        'home', 'language', 'params', 'path', 'lft', 'level'];

    /** Columns of the custom fields used by the import */
    protected const FIELD_COLUMNS = [
        'id', 'title', 'label', 'type', 'params', 'fieldparams', 'default_value', 'access', 'language', 'group_id', 'only_use_in_subform'
    ];

    /** Columns of the modules used by the import */
    protected const MODULE_COLUMNS = [
        'id', 'title', 'module', 'position', 'content', 'showtitle', 'params', 'access', 'language', ...self::SCHEDULE_COLUMNS
    ];

    /** Columns of the redirects used by the import */
    protected const REDIRECT_COLUMNS = ['id', 'old_url', 'new_url', 'header'];

    /** Columns of the content languages */
    protected const LANGUAGE_COLUMNS = ['lang_id', 'lang_code', 'sef', 'metadesc', 'access', 'published', 'ordering'];

    /** Names of the Joomla tables without prefix */
    protected const TABLE_CONTENT = 'content';
    protected const TABLE_CATEGORIES = 'categories';
    protected const TABLE_MENU = 'menu';
    protected const TABLE_MENU_TYPES = 'menu_types';
    protected const TABLE_USERGROUPS = 'usergroups';
    protected const TABLE_ASSOCIATIONS = 'associations';
    protected const TABLE_CONTENTITEM_TAG_MAP = 'contentitem_tag_map';
    protected const TABLE_FIELDS = 'fields';
    protected const TABLE_FIELDS_CATEGORIES = 'fields_categories';
    protected const TABLE_FIELDS_GROUPS = 'fields_groups';
    protected const TABLE_FIELDS_VALUES = 'fields_values';
    protected const TABLE_LANGUAGES = 'languages';
    protected const TABLE_MODULES = 'modules';
    protected const TABLE_MODULES_MENU = 'modules_menu';
    protected const TABLE_REDIRECT_LINKS = 'redirect_links';
    protected const TABLE_TAGS = 'tags';
    protected const TABLE_USERS = 'users';
    protected const TABLE_VIEWLEVELS = 'viewlevels';

    /** Maximum number of cached user names */
    protected const USER_CACHE_SIZE = 1000;

    /** Maximum number of rows read from the query of a custom SQL field, e.g. if it joins tables without conditions */
    protected const SQL_ROW_LIMIT = 10000;

    /** Maximum run time of the query of a custom SQL field in seconds */
    protected const SQL_TIMEOUT = 10;

    /**
     * Statements allowed for the queries of custom SQL fields, after leading white space, parentheses and comments.
     * Block comments containing "/*" are no comments in PostgreSQL, which nests them, and executable comments like
     * "/*! ... *\/" (MySQL) and "/*M! ... *\/" (MariaDB) aren't comments at all, so they are refused, see SQL_EXECUTABLE.
     */
    protected const SQL_ALLOWED = '#^(?:\s+|\(|--[^\n]*(?:\n|$)|/\*(?!M?!)(?:(?!/\*).)*?\*/)*(?:SELECT|WITH|VALUES)\b#is';

    /** Executable comments of MySQL ("/*!") and MariaDB ("/*M!"), which are run as SQL statements anywhere in the queries */
    protected const SQL_EXECUTABLE = '#/\*M?!#i';

    /** View levels, fetched once */
    protected ?Levels $levels = null;
    /** @var Collection<int|string, \stdClass>|null Published menu items of the site by ID ordered by their position, fetched once */
    protected ?Collection $menuItems = null;
    /** Version, component options, enabled plugins and site languages of the Joomla installation */
    protected Extensions $extensions;
    /** Existing Joomla tables and columns */
    protected Schema $schema;
    /** @var array<int|string, string|null> Names of the users by user ID, NULL for unknown users */
    protected array $users = [];
    /** @var array<int|string, string>|null Titles of the user groups by user group ID, NULL until they are fetched on first use */
    protected ?array $userGroups = null;
    /** @var array<int|string, array<string, string>|null> Option texts by value of the custom SQL fields by field ID, NULL if the query isn't allowed */
    protected array $fieldOptions = [];
    /** If the warning that the queries of the custom SQL fields aren't run was shown */
    protected bool $sqlWarned = false;
    /** @var array<string, array<int|string, list<int|string>>>|null Associated IDs grouped by association key by context of the articles, categories and menu items, fetched at once */
    protected ?array $associations = null;


    /**
     * @param Connection $db Connection to the Joomla database
     * @param string $prefix Joomla database table prefix, "#__" is removed
     * @param \Closure(string): void $warn Shows a warning, e.g. if the query of a custom SQL field fails
     * @param bool $sqlFields TRUE to run the queries of the custom SQL fields to show the texts of their values, see sqlOptions()
     */
    public function __construct( protected Connection $db, string $prefix, protected \Closure $warn, protected bool $sqlFields = false )
    {
        $this->schema = new Schema( $db, $prefix );
        $this->extensions = new Extensions( $db, $this->schema );
    }


    /**
     * Returns the version, the component options, the installed plugins and the site languages of the Joomla installation.
     */
    public function extensions(): Extensions
    {
        return $this->extensions;
    }


    /**
     * Returns the options of a custom SQL field, which are fetched once per field, see sqlOptions().
     *
     * The queries are only run with the "sqlFields" constructor argument (--sql-fields option), otherwise NULL is
     * returned and a warning is shown once, so the stored values of the fields are shown instead.
     *
     * @param int|string $id ID of the SQL field
     * @param string $sql Query of the field selecting the "value" and "text" columns
     * @param string $field ID and title of the field shown in the warnings like "[3] Color", none if empty
     * @return array<string, string>|null Option texts by value or NULL if the queries of SQL fields aren't run
     */
    public function fieldOptions( int|string $id, string $sql, string $field = '' ): ?array
    {
        // the reasons apply to all queries, which are not run any more, e.g. if the import runs in a transaction of the Pagible connection
        if( $this->sqlFields && ( $reason = $this->sqlRefused() ) !== null )
        {
            ( $this->warn )( '  Showing the stored values of custom SQL fields because ' . $reason );
            $this->sqlFields = false;
            $this->sqlWarned = true;
        }

        if( !$this->sqlFields )
        {
            if( !$this->sqlWarned )
            {
                ( $this->warn )( '  Showing the stored values of custom SQL fields because their queries are only run with --sql-fields' );
                $this->sqlWarned = true;
            }

            return null;
        }

        if( array_key_exists( $id, $this->fieldOptions ) ) {
            return $this->fieldOptions[$id];
        }

        $name = $field !== '' ? 'custom SQL field ' . $field : 'a custom SQL field';

        if( trim( $sql ) === '' )
        {
            ( $this->warn )( '  Showing the stored values of ' . $name . ' because it has no query' );
            return $this->fieldOptions[$id] = null;
        }

        // other statements like "BEGIN", "SET NAMES ..." or "PRAGMA ..." could change the state of the connection
        if( !$this->sqlAllowed( $sql ) )
        {
            ( $this->warn )( '  Showing the stored values of ' . $name . ' because only SELECT, WITH and VALUES queries are run' );
            return $this->fieldOptions[$id] = null;
        }

        return $this->fieldOptions[$id] = $this->sqlOptions( $sql, $field );
    }


    /**
     * Fetches the options of a custom SQL field by running its query on the Joomla database like Joomla does.
     *
     * The query is written by the Joomla administrators and Joomla shows its results on the site, so reading any table
     * is allowed by design. Only SELECT, WITH and VALUES queries are run and the database prevents side effects: the query runs in a read-only transaction which is rolled
     * back afterwards and, on MySQL, MariaDB and PostgreSQL, with a timeout of SQL_TIMEOUT seconds. Rejected and failing
     * queries return no options and are shown as warning. Only the first SQL_ROW_LIMIT rows are used, more rows of
     * queries returning huge results like joins without conditions are ignored with a warning. The MySQL and PostgreSQL
     * drivers fetch the whole result first by default, so the limit doesn't limit the memory used there. Use a database user without write and FILE privileges for the Joomla connection, because
     * read-only transactions may not prevent everything, e.g. "SELECT ... INTO OUTFILE" on MySQL.
     *
     * @param string $sql Query of the field returning the "value" and "text" columns, "#__" is replaced by the table prefix
     * @param string $field ID and title of the field shown in the warnings like "[3] Color", none if empty
     * @return array<string, string> Option texts by value in the order returned by the query
     */
    public function sqlOptions( string $sql, string $field = '' ): array
    {
        $sql = $this->schema->sql( rtrim( trim( $sql ), "; \t\n\r" ) );
        $name = $field !== '' ? 'custom SQL field ' . $field : 'a custom SQL field';
        $options = [];
        $count = 0;

        try
        {
            // other statements could change the session, e.g. "SET NAMES ...", end the read-only transaction, e.g. "COMMIT", or
            // on SQLite create or attach database files, e.g. "VACUUM INTO ...", which the "query_only" pragma doesn't prevent
            if( !$this->sqlAllowed( $sql ) ) {
                throw new \RuntimeException( 'Only SELECT, WITH and VALUES queries are allowed' );
            }

            $this->readOnly( function() use ( $sql, $name, &$options, &$count ) {
                // the query is run when the first row is fetched, on the write connection the transaction is started on
                foreach( $this->db->cursor( $sql, [], false ) as $row )
                {
                    if( ++$count > self::SQL_ROW_LIMIT )
                    {
                        ( $this->warn )( '  Ignored the options of ' . $name . ' after the first ' . self::SQL_ROW_LIMIT . ' rows returned by its query' );
                        break;
                    }

                    if( is_object( $row ) && isset( $row->value ) ) {
                        $options[(string) $row->value] ??= (string) ( $row->text ?? $row->value );
                    }
                }
            } );
        }
        catch( QueryException|\PDOException|\RuntimeException $e )
        {
            // Joomla shows the field without options too
            ( $this->warn )( '  Ignored the options of ' . $name . ' because its query failed: ' . $e->getMessage() );
            return [];
        }

        return $options;
    }


    /**
     * Tests if the query of a custom SQL field is allowed to run, see SQL_ALLOWED and SQL_EXECUTABLE.
     *
     * @param string $sql Query of the field
     * @return bool TRUE if it's a SELECT, WITH or VALUES query without executable comments
     */
    protected function sqlAllowed( string $sql ): bool
    {
        return preg_match( self::SQL_ALLOWED, $sql ) === 1 && !preg_match( self::SQL_EXECUTABLE, $sql );
    }


    /**
     * Runs the callback in a read-only transaction which is rolled back afterwards.
     *
     * MySQL, MariaDB and PostgreSQL stop statements running longer than SQL_TIMEOUT seconds, SQLite has no timeout and is
     * made read-only by the "query_only" pragma. The session settings are restored afterwards.
     *
     * @param \Closure(): void $fn Callback running the queries
     * @throws \RuntimeException If the database isn't supported or the queries can't be made read-only, see sqlRefused()
     */
    protected function readOnly( \Closure $fn ): void
    {
        if( ( $reason = $this->sqlRefused() ) !== null ) {
            throw new \RuntimeException( ucfirst( $reason ) );
        }

        switch( $driver = $this->db->getDriverName() )
        {
            case 'mysql':
            case 'mariadb':
                // MariaDB uses seconds and MySQL milliseconds, MySQL only limits SELECT statements and before 5.7.8 not at all
                $maria = $driver === 'mariadb' || ( $this->db instanceof MySqlConnection && $this->db->isMaria() );
                $var = $maria ? 'max_statement_time' : 'max_execution_time';

                try {
                    $prev = $this->db->selectOne( 'SELECT @@SESSION.' . $var . ' AS t', [], false )->t ?? null;
                } catch( QueryException $e ) {
                    $prev = null;
                }

                // Laravel reconnects and repeats failed queries if the connection was lost, but not within its transactions
                $pdo = $this->db->getPdo();

                if( is_numeric( $prev ) ) {
                    $this->db->unprepared( 'SET SESSION ' . $var . ' = ' . ( $maria ? self::SQL_TIMEOUT : self::SQL_TIMEOUT * 1000 ) );
                }

                try
                {
                    // applies to the next transaction of the session only
                    $this->db->unprepared( 'SET TRANSACTION READ ONLY' );
                    $this->transaction( $pdo, $fn );
                }
                finally
                {
                    if( is_numeric( $prev ) ) {
                        $this->restoreTimeout( $maria, $prev );
                    }
                }
                break;

            case 'pgsql':
                // the timeout set by SET LOCAL ends with the transaction
                $this->transaction( $this->db->getPdo(), function() use ( $fn ) {
                    $this->db->unprepared( 'SET TRANSACTION READ ONLY' );
                    $this->db->unprepared( 'SET LOCAL statement_timeout = ' . self::SQL_TIMEOUT * 1000 );
                    $fn();
                } );
                break;

            case 'sqlite':
                $prev = (int) ( (array) $this->db->selectOne( 'PRAGMA query_only', [], false ) )['query_only'];
                $this->db->unprepared( 'PRAGMA query_only = 1' );
                $pdo = $this->db->getPdo();

                try
                {
                    $fn();
                }
                finally
                {
                    // a transaction started by the queries would lock the database and refuse all further queries
                    if( $pdo->inTransaction() ) {
                        $pdo->rollBack();
                    }

                    $this->db->unprepared( $prev ? 'PRAGMA query_only = 1' : 'PRAGMA query_only = 0' );
                }
                break;

            default:
                throw new \RuntimeException( sprintf( 'Read-only queries are not supported for "%s" databases', $driver ) );
        }
    }


    /**
     * Restores the previous statement timeout of the MySQL or MariaDB session.
     *
     * The value is bound as integer because MariaDB rejects strings for its DOUBLE variable and PDO binds floats as
     * strings. If restoring fails, the connection is closed so Laravel reconnects with the default timeout and the
     * failure is shown as warning, so an error of the query isn't replaced by the one of the restore.
     *
     * @param bool $maria TRUE for MariaDB whose timeout is in seconds with microseconds, FALSE for MySQL in milliseconds
     * @param int|float|string $prev Previous timeout of the session
     */
    protected function restoreTimeout( bool $maria, int|float|string $prev ): void
    {
        try
        {
            if( $maria ) {
                $this->db->statement( 'SET SESSION max_statement_time = ? * 0.000001', [(int) round( (float) $prev * 1000000 )] );
            } else {
                $this->db->statement( 'SET SESSION max_execution_time = ?', [(int) $prev] );
            }
        }
        catch( QueryException|\PDOException $e )
        {
            ( $this->warn )( '  Reconnecting to the Joomla database because restoring the statement timeout failed: ' . $e->getMessage() );
            $this->db->disconnect();
        }
    }


    /**
     * Returns why the queries of the custom SQL fields can't be run read-only on the Joomla database connection.
     *
     * Transactions of the connection can't be nested read-only transactions, e.g. if the Joomla database connection is
     * the one of Pagible whose import runs in a transaction. Emulated prepared statements would run several statements
     * of a query, e.g. a COMMIT ending the read-only transaction followed by any other statement.
     *
     * @return string|null Reason starting in lower case or NULL if the queries can be run
     */
    protected function sqlRefused(): ?string
    {
        $this->db->reconnectIfMissingConnection();
        $pdo = $this->db->getPdo();

        if( $this->db->transactionLevel() > 0 || $pdo->inTransaction() ) {
            return 'the Joomla database connection is in a transaction, use a separate connection for --sql-fields if it\'s the one of Pagible';
        }

        try {
            $emulated = (bool) $pdo->getAttribute( \PDO::ATTR_EMULATE_PREPARES );
        } catch( \PDOException $e ) {
            // drivers without emulated prepared statements, e.g. SQLite
            $emulated = false;
        }

        if( $emulated ) {
            return 'the Joomla database connection emulates prepared statements, which would run several statements of a query, disable PDO::ATTR_EMULATE_PREPARES for --sql-fields';
        }

        return null;
    }


    /**
     * Runs the callback in a transaction which is always rolled back.
     *
     * @param \PDO $pdo Connection the read-only mode and the timeout were set for
     * @param \Closure(): void $fn Callback running the queries
     * @throws \RuntimeException If the connection was lost and Laravel reconnected when the transaction was started
     */
    protected function transaction( \PDO $pdo, \Closure $fn ): void
    {
        $this->db->beginTransaction();

        try
        {
            // a new connection would neither be read-only nor have a timeout
            if( $this->db->getPdo() !== $pdo ) {
                throw new \RuntimeException( 'The connection to the Joomla database was lost' );
            }

            $fn();
        }
        finally
        {
            $this->db->rollBack();
        }
    }


    /**
     * Fetches the IDs, categories, languages, aliases and titles of the published and archived Joomla articles one by one.
     *
     * Only these columns are kept for all articles, the others are fetched by articles() and texts() when the articles are imported.
     *
     * @param bool $withTimes TRUE to fetch the creation and modification times too
     * @return LazyCollection<int, \stdClass>
     */
    public function index( bool $withTimes = false ): LazyCollection
    {
        $columns = $withTimes ? [...self::INDEX_COLUMNS, ...self::TIME_COLUMNS] : self::INDEX_COLUMNS;

        // the published and archived articles Joomla shows on the site, ordered by their position in their category
        return $this->visibleArticles()
            ->orderBy( 'ordering', 'asc' )
            ->orderBy( 'created', 'asc' )
            ->select( $this->schema->existingColumns( self::TABLE_CONTENT, $columns ) )
            ->cursor();
    }


    /**
     * Fetches the publishing dates of the published and archived Joomla articles which start or end within the time span.
     *
     * Joomla doesn't change the articles when they are published or expire at their publishing dates, so these dates
     * are changes of the articles too. Articles without publishing date columns have none.
     *
     * @param int $from Start of the time span as timestamp
     * @param int $to End of the time span as timestamp
     * @return array<int|string, int> Latest publishing date within the time span as timestamp by article ID
     */
    public function scheduled( int $from, int $to ): array
    {
        $times = [];
        $columns = $this->schema->existingColumns( self::TABLE_CONTENT, self::SCHEDULE_COLUMNS );

        if( $columns === [] || $from > $to ) {
            return $times;
        }

        // the dates are stored in UTC in the format "YYYY-MM-DD HH:MM:SS", so they are compared as strings
        $range = [gmdate( 'Y-m-d H:i:s', $from ), gmdate( 'Y-m-d H:i:s', $to )];
        $rows = $this->visibleArticles()
            ->where( function( $query ) use ( $columns, $range ) {
                foreach( $columns as $column ) {
                    $query->orWhereBetween( $column, $range );
                }
            } )
            ->select( ['id', ...$columns] )
            ->cursor();

        foreach( $rows as $row )
        {
            foreach( $columns as $column )
            {
                if( ( $time = Date::between( $row->{$column} ?? null, $from, $to ) ) !== null ) {
                    $times[$row->id] = max( $times[$row->id] ?? $time, $time );
                }
            }
        }

        return $times;
    }


    /**
     * Fetches the category IDs of the published and archived Joomla articles in the categories.
     *
     * @param array<int|string> $catIds IDs of the categories
     * @return array<int|string, int> Category IDs by article ID
     */
    public function categoryArticles( array $catIds ): array
    {
        $fetch = fn( $chunk ) => $this->visibleArticles()->whereIn( 'catid', $chunk )->get( ['id', 'catid'] );

        return Database::chunked( $catIds, $fetch )->mapWithKeys( fn( $row ) => [$row->id => Row::catId( $row )] )->all();
    }


    /**
     * Fetches the Joomla articles imported next without their texts.
     *
     * @param array<int|string> $ids IDs of the articles
     * @return array<int|string, \stdClass> Articles by ID
     */
    public function articles( array $ids ): array
    {
        return $this->fetchArticles( $ids, self::ARTICLE_COLUMNS );
    }


    /**
     * Fetches the texts of the Joomla articles.
     *
     * @param array<int|string> $ids IDs of the articles
     * @return array<int|string, \stdClass> Texts, images, links and options by article ID
     */
    public function texts( array $ids ): array
    {
        return $this->fetchArticles( $ids, self::TEXT_COLUMNS );
    }


    /**
     * Fetches the IDs of the associated articles, categories or menu items grouped by association key.
     *
     * @param string $context Joomla association context, one of ARTICLE_ASSOCIATIONS, CATEGORY_ASSOCIATIONS or MENU_ASSOCIATIONS
     * @return array<int|string, list<int|string>>
     */
    public function associations( string $context ): array
    {
        if( !( $table = $this->schema->tableIfExists( self::TABLE_ASSOCIATIONS ) ) ) {
            return [];
        }

        // the associations of the articles, categories and menu items are fetched at once
        if( $this->associations === null )
        {
            $contexts = [self::ARTICLE_ASSOCIATIONS, self::CATEGORY_ASSOCIATIONS, self::MENU_ASSOCIATIONS];
            $this->associations = array_fill_keys( $contexts, [] );
            $rows = $this->db->table( $table )->whereIn( 'context', $contexts )->select( ['context', 'id', 'key'] )->cursor();

            foreach( $rows as $row ) {
                $this->associations[(string) $row->context][$row->key][] = $row->id;
            }
        }

        return $this->associations[$context] ?? [];
    }


    /**
     * Fetches the categories of all states keyed by id.
     *
     * The unpublished and trashed categories are needed to hide the articles and subcategories below them.
     *
     * @return Collection<array-key, \stdClass>
     */
    public function categories(): Collection
    {
        return $this->db
            ->table( $this->schema->table( self::TABLE_CATEGORIES ) )
            ->where( 'extension', Extensions::COMPONENT_CONTENT )
            ->orderBy( 'lft', 'asc' )
            ->get( $this->schema->existingColumns( self::TABLE_CATEGORIES, self::CATEGORY_COLUMNS ) )
            ->keyBy( 'id' );
    }


    /**
     * Fetches the content languages of all states in the order Joomla uses them.
     *
     * @return Collection<int, \stdClass>
     */
    public function languages(): Collection
    {
        if( !( $table = $this->schema->tableIfExists( self::TABLE_LANGUAGES ) ) ) {
            return Collection::make();
        }

        $columns = $this->schema->existingColumns( self::TABLE_LANGUAGES, self::LANGUAGE_COLUMNS );
        $query = $this->db->table( $table )->select( $columns );

        // like Joomla, the content languages are ordered by their position, the ones at the same position in the order they were added
        if( in_array( 'ordering', $columns, true ) ) {
            $query->orderBy( 'ordering' );
        }

        return $query->orderBy( 'lang_id' )->get();
    }


    /**
     * Fetches the published custom fields of the articles or categories ordered by their position.
     *
     * Fields of unpublished field groups aren't shown by Joomla and therefore skipped.
     * The access level of the field group is returned as "group_access", NULL for fields without group.
     *
     * @param string $context Context of the fields, Fields::ARTICLE_CONTEXT or Fields::CATEGORY_CONTEXT
     * @return Collection<int, \stdClass>
     */
    public function fields( string $context ): Collection
    {
        if( !( $table = $this->schema->tableIfExists( self::TABLE_FIELDS ) ) ) {
            return Collection::make();
        }

        $columns = self::qualified( $table, $this->schema->existingColumns( self::TABLE_FIELDS, self::FIELD_COLUMNS ) );
        $query = $this->db->table( $table )->where( $table . '.context', $context )->where( $table . '.state', Row::PUBLISHED )
            ->orderBy( $table . '.ordering' );

        if( $groups = $this->schema->tableIfExists( self::TABLE_FIELDS_GROUPS ) )
        {
            $query->leftJoin( $groups, $groups . '.id', '=', $table . '.group_id' )
                ->where( fn( $query ) => $query->where( $table . '.group_id', 0 )->orWhere( $groups . '.state', Row::PUBLISHED ) );
            $columns[] = $groups . '.access as group_access';
        }

        return $query->get( $columns );
    }


    /**
     * Fetches the categories the custom fields are assigned to.
     *
     * Joomla shows fields without assigned categories for all articles.
     *
     * @return array<int|string, list<int>> Category IDs by field ID
     */
    public function fieldCategories(): array
    {
        $map = [];

        if( !( $table = $this->schema->tableIfExists( self::TABLE_FIELDS_CATEGORIES ) ) ) {
            return $map;
        }

        foreach( $this->db->table( $table )->get( ['field_id', 'category_id'] ) as $row ) {
            $map[$row->field_id][] = (int) $row->category_id;
        }

        return $map;
    }


    /**
     * Fetches the values of the custom fields of the articles or categories.
     *
     * The values of all contexts share the item IDs, so only the ones of the fields of the context are fetched.
     *
     * @param array<int|string> $ids IDs of the articles or categories
     * @param string $context Context of the custom fields, Fields::ARTICLE_CONTEXT or Fields::CATEGORY_CONTEXT
     * @return array<int|string, array<int|string, list<string>>> Values by article or category ID and field ID
     */
    public function fieldValues( array $ids, string $context ): array
    {
        $values = [];

        if( !( $table = $this->schema->tableIfExists( self::TABLE_FIELDS_VALUES ) ) || !( $fields = $this->schema->tableIfExists( self::TABLE_FIELDS ) ) ) {
            return $values;
        }

        $fieldIds = fn( $query ) => $query->select( 'id' )->from( $fields )->where( 'context', $context );
        $fetch = fn( $chunk ) => $this->db->table( $table )->whereIn( 'item_id', $chunk )->whereIn( 'field_id', $fieldIds )
            ->get( ['field_id', 'item_id', 'value'] );
        // the item IDs of the field values are strings because the column is a varchar, so integers wouldn't use its index
        $rows = Database::chunked( array_map( 'strval', $ids ), $fetch );

        foreach( $rows as $row ) {
            $values[$row->item_id][$row->field_id][] = (string) $row->value;
        }

        return $values;
    }


    /**
     * Fetches the published tags of the articles or categories in the order Joomla shows them.
     *
     * Joomla doesn't sort the tags and MySQL returns them in the order of the tag IDs.
     *
     * @param array<int|string> $ids IDs of the articles or categories
     * @param string $type Type of the tagged items, "com_content.article" or "com_content.category"
     * @return array<int|string, list<\stdClass>> Tags with title, access level and language by article or category ID
     */
    public function tags( array $ids, string $type ): array
    {
        $tags = [];

        // the tags table isn't checked if the map table doesn't exist
        if( !( $map = $this->schema->tableIfExists( self::TABLE_CONTENTITEM_TAG_MAP ) ) || !( $table = $this->schema->tableIfExists( self::TABLE_TAGS ) ) ) {
            return $tags;
        }

        $columns = [$map . '.content_item_id', ...self::qualified( $table, $this->schema->existingColumns( self::TABLE_TAGS, ['title', 'access', 'language'] ) )];
        $fetch = fn( $chunk ) => $this->db->table( $map )
            ->join( $table, $table . '.id', '=', $map . '.tag_id' )
            ->where( $map . '.type_alias', $type )
            ->whereIn( $map . '.content_item_id', $chunk )
            ->where( $table . '.published', Row::PUBLISHED )
            ->orderBy( $map . '.tag_id' )
            ->get( $columns );

        $rows = Database::chunked( $ids, $fetch );

        foreach( $rows as $row ) {
            $tags[$row->content_item_id][] = $row;
        }

        return $tags;
    }


    /**
     * Fetches the published modules of the site whose module type is enabled ordered by their position.
     *
     * The content of custom modules is inserted for the shortcodes of the "Content - Load Modules" plugin.
     *
     * @return Collection<int, \stdClass>
     */
    public function modules(): Collection
    {
        if( !( $table = $this->schema->tableIfExists( self::TABLE_MODULES ) ) ) {
            return Collection::make();
        }

        $query = $this->db->table( $table )
            ->where( $table . '.client_id', Extensions::SITE_CLIENT )
            ->where( $table . '.published', Row::PUBLISHED )
            ->orderBy( $table . '.position' )
            ->orderBy( $table . '.ordering' );
        // the module types are extensions too, only the enabled ones are shown
        if( ( $types = $this->extensions->enabledModules( Extensions::SITE_CLIENT ) ) !== null ) {
            $query->whereIn( $table . '.module', $types );
        }

        $columns = $this->schema->existingColumns( self::TABLE_MODULES, self::MODULE_COLUMNS );
        return $query->get( self::qualified( $table, $columns ) );
    }


    /**
     * Fetches the IDs of the menu items the modules are assigned to.
     *
     * @return array<int|string, list<int>>|null Menu item IDs by module ID, 0 for all and negative IDs for the excluded menu items,
     *  or NULL if the assignments are unknown
     */
    public function moduleMenus(): ?array
    {
        if( !( $map = $this->schema->tableIfExists( self::TABLE_MODULES_MENU ) ) ) {
            return null;
        }

        $menus = [];

        foreach( $this->db->table( $map )->get( ['moduleid', 'menuid'] ) as $row ) {
            $menus[$row->moduleid][] = (int) $row->menuid;
        }

        return $menus;
    }


    /**
     * Fetches the published redirects of the "Redirect" component.
     *
     * @return Collection<int, \stdClass>
     */
    public function redirects(): Collection
    {
        if( !( $table = $this->schema->tableIfExists( self::TABLE_REDIRECT_LINKS ) ) ) {
            return Collection::make();
        }

        $columns = $this->schema->existingColumns( self::TABLE_REDIRECT_LINKS, self::REDIRECT_COLUMNS );
        return $this->db->table( $table )->where( 'published', Row::PUBLISHED )->orderBy( 'id' )->get( $columns );
    }


    /**
     * Returns the published menu items of all menus of the site ordered by their position.
     *
     * All menu items are fetched at once because the menus of a site are small and used several times.
     *
     * @return Collection<int|string, \stdClass> Menu items by ID
     */
    public function menuItems(): Collection
    {
        return $this->menuItems ??= $this->db->table( $this->schema->table( self::TABLE_MENU ) )
            ->where( 'published', Row::PUBLISHED )->where( 'client_id', Extensions::SITE_CLIENT )
            ->orderBy( 'lft', 'asc' )->get( $this->menuColumns() )->reject( Row::isRootRow( ... ) )->keyBy( 'id' );
    }


    /**
     * Fetches the menu types of the published and unpublished menu items of the site, used without the table of the menus.
     *
     * Trashed menu items are skipped like deleted menus, whose menu items Joomla trashes.
     *
     * @return list<string> Sorted unique menu types like "mainmenu"
     */
    public function itemMenuTypes(): array
    {
        return array_values( $this->db->table( $this->schema->table( self::TABLE_MENU ) )->where( 'published', '>=', 0 )
            ->where( 'client_id', Extensions::SITE_CLIENT )->where( 'menutype', '!=', '' )->distinct()->orderBy( 'menutype' )
            ->pluck( 'menutype' )->map( fn( $type ) => (string) $type )->all() );
    }


    /**
     * Fetches the menu types of all site menus, also the ones without published menu items.
     *
     * The menus of the administrator (Joomla 3.7+) are skipped like in menuItems(), which only reads the site menus.
     *
     * @return list<string>|null Menu types like "mainmenu" or NULL if the table of the menus doesn't exist
     */
    public function menuTypes(): ?array
    {
        if( !( $table = $this->schema->tableIfExists( self::TABLE_MENU_TYPES ) ) ) {
            return null;
        }

        $query = $this->db->table( $table )->orderBy( 'menutype' );

        if( $this->schema->hasColumn( self::TABLE_MENU_TYPES, 'client_id' ) ) {
            $query->where( 'client_id', Extensions::SITE_CLIENT );
        }

        return array_values( $query->pluck( 'menutype' )->map( fn( $type ) => (string) $type )->all() );
    }


    /**
     * Fetches the names of the users.
     *
     * @param array<int|string> $ids User IDs
     * @return array<int|string, string> Names by user ID
     */
    public function users( array $ids ): array
    {
        if( !( $table = $this->schema->tableIfExists( self::TABLE_USERS ) ) ) {
            return [];
        }

        // the user IDs are field values stored as strings but the ID column is an integer, so they are compared as integers
        $fetch = fn( $chunk ) => $this->db->table( $table )->whereIn( 'id', array_map( 'intval', $chunk ) )->get( ['id', 'name'] );
        return Database::chunked( $ids, $fetch )->mapWithKeys( fn( $row ) => [$row->id => (string) $row->name] )->all();
    }


    /**
     * Returns the names of the users, empty strings for the ones which don't exist like Joomla.
     *
     * @param list<string> $ids User IDs
     * @return list<string> User names
     */
    public function userNames( array $ids ): array
    {
        $ids = array_values( array_filter( $ids, fn( $id ) => (int) $id !== 0 ) );
        // users listed several times in the field value are fetched and counted as added to the cache once
        $missing = array_values( array_unique( array_filter( $ids, fn( $id ) => !array_key_exists( $id, $this->users ) ) ) );

        if( $missing )
        {
            $names = $this->users( $missing );

            // unknown users are remembered too, so they aren't fetched again, IDs like "05" are compared as integers like users()
            foreach( $missing as $id ) {
                $this->users[$id] = $names[(int) $id] ?? null;
            }
        }

        // the names are returned before the limit may drop cached names of these users
        $result = array_map( fn( $id ) => $this->users[$id] ?? '', $ids );
        $this->users = Database::limit( $this->users, static::USER_CACHE_SIZE, count( $missing ) );

        return $result;
    }


    /**
     * Returns the titles of the user groups ordered by their position in the tree like Joomla lists them, fetched once.
     *
     * @return array<int|string, string> Titles by user group ID
     */
    public function userGroups(): array
    {
        if( $this->userGroups !== null ) {
            return $this->userGroups;
        }

        if( !( $table = $this->schema->tableIfExists( self::TABLE_USERGROUPS ) ) ) {
            return $this->userGroups = [];
        }

        return $this->userGroups = $this->db->table( $table )->orderBy( 'lft' )->pluck( 'title', 'id' )->map( fn( $title ) => (string) $title )->all();
    }


    /**
     * Returns the Joomla view levels and if guests can see their articles, categories and menu items.
     *
     * Without view levels in the database, only level 1 is public. The view levels are read together with
     * the user groups and the guest group of the users component.
     */
    public function levels(): Levels
    {
        if( $this->levels !== null ) {
            return $this->levels;
        }

        if( !( $table = $this->schema->tableIfExists( self::TABLE_VIEWLEVELS ) ) ) {
            return $this->levels = new Levels();
        }

        $groups = $this->schema->tableIfExists( self::TABLE_USERGROUPS );
        $parents = $groups ? $this->db->table( $groups )->pluck( 'parent_id', 'id' )->map( fn( $id ) => (int) $id )->all() : null;

        return $this->levels = Levels::read( $this->db->table( $table )->get( ['id', 'title', 'rules'] ), $parents, $this->extensions->guestGroup() );
    }


    /**
     * Returns a new query of the published and archived Joomla articles shown on the site.
     */
    protected function visibleArticles(): Builder
    {
        return $this->db->table( $this->schema->table( self::TABLE_CONTENT ) )->whereIn( 'state', Row::VISIBLE_STATES );
    }


    /**
     * Returns the existing columns of the menu items used by Joomla.
     *
     * Joomla 3 doesn't use the publishing dates of the menu items, so they aren't fetched.
     *
     * @return array<int, string> Existing column names
     */
    protected function menuColumns(): array
    {
        $columns = $this->schema->existingColumns( self::TABLE_MENU, self::MENU_COLUMNS );

        if( !$this->extensions->version()->upTo( Version::JOOMLA_3 ) ) {
            return $columns;
        }

        return array_values( array_diff( $columns, self::SCHEDULE_COLUMNS ) );
    }


    /**
     * Fetches the existing columns of the Joomla articles in chunks.
     *
     * @param array<int|string> $ids IDs of the articles
     * @param array<int, string> $columns Column names, missing ones are skipped
     * @return array<int|string, \stdClass> Articles by ID
     */
    protected function fetchArticles( array $ids, array $columns ): array
    {
        $table = $this->schema->table( self::TABLE_CONTENT );
        $columns = $this->schema->existingColumns( self::TABLE_CONTENT, $columns );
        $fetch = fn( $chunk ) => $this->db->table( $table )->whereIn( 'id', $chunk )->get( $columns );

        return Database::chunked( $ids, $fetch )->keyBy( 'id' )->all();
    }


    /**
     * Returns the column names qualified by the table name.
     *
     * @param string $table Prefixed table name
     * @param array<int, string> $columns Column names
     * @return array<int, string> Column names like "table.column"
     */
    protected static function qualified( string $table, array $columns ): array
    {
        return array_map( fn( $column ) => $table . '.' . $column, $columns );
    }
}
