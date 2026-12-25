<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Database;

use Aimeos\Cms\DB;
use Aimeos\Cms\PageStatus;
use Aimeos\Cms\Query\Literal;
use Aimeos\Cms\Utils;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;


/**
 * Variant IDs of the pages by language, stored as JSON object in the "langs" column of the cms_pages table.
 *
 * The language fallback selects the variant of each page by this column instead of joining one variant per
 * language of the fallback chain, e.g. {"en": "<id>", "!de": "<id>", "~fr": "<id>"}. The keys of disabled
 * variants start with an exclamation mark and the ones of trashed variants with a tilde. MariaDB can't read
 * keys starting with a minus.
 *
 * The queries of the PageVariant model update the column themselves. Code writing languages, status or deletion
 * dates of variants by other queries must call sync() in the same transaction afterwards.
 */
class PageLangs
{
    /** @var string Key prefix of disabled variants */
    private const DISABLED = '!';

    /** @var string Key prefix of trashed variants */
    private const TRASHED = '~';


    /**
     * Returns the SQL expression for the ID of the variant used by the language fallback.
     *
     * Invalid languages are skipped and the source variant is used if there's no variant for one of the
     * languages, even if the source variant is disabled.
     *
     * @param string $table Name or alias of the pages table in the query
     * @param array<string> $chain Language codes, the preferred one first
     * @param bool $visible TRUE to skip disabled variants of the languages
     * @param bool $trashed TRUE to use trashed variants of the languages too
     * @return string SQL expression without bindings
     */
    public static function id( string $table, array $chain, bool $visible = false, bool $trashed = false ) : string
    {
        $db = DB::connection();
        $langs = $db->getQueryGrammar()->wrap( $table . '.langs' );
        $source = $db->getQueryGrammar()->wrap( $table . '.source' );

        // templates reading the variant ID of a fixed language and of the source language with a key prefix
        [$fixed, $dynamic] = match( $db->getDriverName() ) {
            'pgsql' => ["$langs->>'%s'", "$langs->>('%s' || $source)"],
            'sqlite' => ["json_extract($langs, '$.\"%s\"')", "json_extract($langs, '$.\"%s' || $source || '\"')"],
            'sqlsrv' => ["JSON_VALUE($langs, '$.\"%s\"')", "JSON_VALUE($langs, CONCAT('$.\"%s', $source, '\"'))"],
            default => ["JSON_UNQUOTE(JSON_EXTRACT($langs, '$.\"%s\"'))", "JSON_UNQUOTE(JSON_EXTRACT($langs, CONCAT('$.\"%s', $source, '\"')))"],
        };

        $prefixes = ['', ...( $visible ? [] : [self::DISABLED] ), ...( $trashed ? [self::TRASHED] : [] )];
        $list = [];

        foreach( array_filter( $chain, Utils::isValidLang( ... ) ) as $lang )
        {
            foreach( $prefixes as $prefix ) {
                $list[] = sprintf( $fixed, $prefix . $lang );
            }
        }

        foreach( ['', self::DISABLED, self::TRASHED] as $prefix ) {
            $list[] = sprintf( $dynamic, $prefix );
        }

        $sql = 'COALESCE(' . implode( ', ', $list ) . ')';

        // the primary key is only used if the types and collations are the same
        return match( $db->getDriverName() ) {
            'pgsql' => "CAST($sql AS uuid)",
            'sqlite' => $sql,
            'sqlsrv' => "CAST($sql AS uniqueidentifier)",
            default => "CONVERT($sql USING " . ( $db->getConfig( 'charset' ) ?: 'utf8mb4' ) . ')'
                . ' COLLATE ' . ( $db->getConfig( 'collation' ) ?: 'utf8mb4_unicode_ci' ),
        };
    }


    /**
     * Updates the variant IDs of all pages.
     *
     * @param string|null $tenant Tenant ID to update the pages of this tenant only
     */
    public static function rebuild( ?string $tenant = null ) : void
    {
        self::update( DB::connection()->table( 'cms_pages' )->when( $tenant !== null, fn( $q ) => $q->where( 'tenant_id', $tenant ) ) );
    }


    /**
     * Updates the variant IDs of the pages after their variants changed.
     *
     * Should be called in the transaction changing the variants, so both are saved or none. The pages are locked
     * first, so the variants changed by concurrent transactions are visible when the new values are read.
     *
     * @param array<string> $ids Page IDs
     */
    public static function sync( array $ids ) : void
    {
        $db = DB::connection();

        // the locks are released immediately without a transaction
        if( $ids && !$db->transactionLevel() )
        {
            $db->transaction( fn() => self::sync( $ids ) );
            return;
        }

        foreach( array_chunk( array_values( array_unique( $ids ) ), DB::IN_SIZE ) as $chunk )
        {
            $pages = $db->table( 'cms_pages' )->whereIn( 'id', $chunk );

            // SQLite has only one writer at a time
            if( $db->getDriverName() !== 'sqlite' ) {
                $pages->clone()->orderBy( 'id' )->lockForUpdate()->pluck( 'id' );
            }

            self::update( $pages );
        }
    }


    /**
     * Returns the SQL expression creating the JSON object from the variants aliased by "v".
     *
     * @param Connection $db Database connection
     * @return string SQL expression
     */
    private static function object( Connection $db ) : string
    {
        $driver = $db->getDriverName();
        [$id, $lang, $status, $deleted] = array_map( $db->getQueryGrammar()->wrap( ... ), ['v.id', 'v.lang', 'v.status', 'v.deleted_at'] );

        $prefixed = fn( string $prefix ) => $driver === 'sqlite' ? "'$prefix' || $lang" : "CONCAT('$prefix', $lang)";
        $key = "CASE WHEN $deleted IS NOT NULL THEN " . $prefixed( self::TRASHED )
            . " WHEN $status = " . PageStatus::Disabled->value . ' THEN ' . $prefixed( self::DISABLED ) . " ELSE $lang END";

        // language codes and IDs contain no characters which must be escaped
        return match( $driver ) {
            'pgsql' => "jsonb_object_agg($key, $id)",
            'sqlite' => "json_group_object($key, $id)",
            'sqlsrv' => "CONCAT('{', STRING_AGG(CONVERT(nvarchar(max), CONCAT('\"', $key, '\":\"', $id, '\"')), ','), '}')",
            default => "JSON_OBJECTAGG($key, $id)",
        };
    }


    /**
     * Updates the variant IDs of the selected pages.
     *
     * @param Builder $pages Query on the cms_pages table
     */
    private static function update( Builder $pages ) : void
    {
        $db = DB::connection();

        $pages->update( ['langs' => $db->table( 'cms_page_variants as v' )->select( new Literal( self::object( $db ) ) )
            ->whereColumn( 'v.page_id', 'cms_pages.id' )
            ->whereColumn( 'v.tenant_id', 'cms_pages.tenant_id' )] );
    }
}
