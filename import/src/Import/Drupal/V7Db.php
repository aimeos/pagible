<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Tables;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;


/**
 * Accesses the tables, variables, locales and records of a Drupal 7 database.
 */
class V7Db
{
    /** Drupal language code of the default language */
    protected ?string $langcode = null;
    /** Names of the Drupal 7 variables used by the import, which are fetched by one query */
    protected const VARIABLES = ['context_status', 'date_default_timezone', 'file_public_path', 'language_default', 'language_negotiation_language',
        'locale_language_negotiation_url_part', 'site_frontpage', 'site_name', 'site_slogan', 'theme_default', 'user_admin_role'];

    /** @var array<string, mixed>|null Drupal 7 variables by name */
    protected ?array $variables = null;
    /** Tables and columns of the Drupal 7 database */
    protected Tables $tables;
    /** @var array<int, string>|null Unique Drupal 8 role IDs by Drupal 7 role ID */
    protected ?array $roles = null;
    /** @var array<int|string, string> Unique Drupal 8 role IDs of the roles missing in the role table by role ID or name */
    protected array $missing = [];
    /** @var array<string, bool> Text groups which have strings in the locales_source table */
    protected array $groups = [];


    /**
     * @param Connection $db Drupal 7 database connection
     * @param Tables|null $tables Tables of the Drupal 7 database if they are already listed
     */
    public function __construct( protected Connection $db, ?Tables $tables = null )
    {
        $this->tables = $tables ?? new Tables( $db );
    }


    /**
     * Tests if the table of the Drupal 7 database exists and contains the column.
     */
    public function column( string $table, string $column ): bool
    {
        return $this->tables->hasColumn( $table, $column );
    }


    /**
     * Tests if the Drupal 7 database contains the table.
     */
    public function exists( string $table ): bool
    {
        return $this->tables->has( $table );
    }


    /**
     * Returns the language code of the default language.
     */
    public function langcode(): string
    {
        if( $this->langcode === null )
        {
            $default = $this->variable( 'language_default' );
            $this->langcode = is_object( $default ) ? (string) ( ( (array) $default )['language'] ?? 'en' ) : 'en';
        }

        return $this->langcode;
    }


    /**
     * Returns the translations of the strings of the i18n_string module by context and language.
     *
     * @param string $group Text group, e.g. "menu"
     * @param array<int, string> $contexts Contexts of the strings, e.g. "item:5:title"
     * @return array<string, array<string, string>> Translations by context and language code
     */
    public function locales( string $group, array $contexts ): array
    {
        if( !$contexts || !$this->exists( 'locales_source' ) || !$this->exists( 'locales_target' ) ) {
            return [];
        }

        // the contexts are only indexed in the table of the i18n_string module
        $i18n = $this->exists( 'i18n_string' );

        // without i18n_string, the unindexed locales_source table is only searched if it contains strings of the text group (checked once)
        if( !$i18n && !( $this->groups[$group] ??= $this->db->table( 'locales_source' )->where( 'textgroup', $group )->exists() ) ) {
            return [];
        }

        $table = $i18n ? 'i18n_string as s' : 'locales_source as s';
        $rows = Database::chunked( $contexts, fn( $chunk ) => $this->db->table( $table )->join( 'locales_target as t', 't.lid', '=', 's.lid' )
            ->where( 's.textgroup', $group )->whereIn( 's.context', $chunk )->orderBy( 't.language' )->get( ['s.context', 't.language', 't.translation'] ) );
        $list = [];

        foreach( $rows as $row )
        {
            if( trim( (string) $row->translation ) !== '' ) {
                $list[(string) $row->context][(string) $row->language] = (string) $row->translation;
            }
        }

        return $list;
    }


    /**
     * Returns the values as record like the ones of the database.
     *
     * @param array<string, mixed> $data Values by column name
     */
    public function record( array $data ): \stdClass
    {
        return (object) $data;
    }


    /**
     * Returns the Drupal 8 role ID of a Drupal 7 role.
     *
     * Roles whose names result in the same ID, e.g. "Editor" and "editor", get their role ID appended
     * to all but the first one, so they don't overwrite each other. If the suffixed ID is taken too,
     * e.g. by a role named "editor 5", a counter is appended until the ID is unique. Roles missing in
     * the role table get unique IDs too.
     */
    public function role( int $rid, string $name ): string
    {
        if( $this->roles === null )
        {
            $this->roles = [];
            $names = $this->exists( 'role' ) ? $this->db->table( 'role' )->orderBy( 'rid' )->pluck( 'name', 'rid' )->all() : [];

            foreach( $names as $id => $label ) {
                $this->roles[(int) $id] = $this->uniqueRole( (int) $id, (string) $label );
            }
        }

        // roles referenced by name only have no role ID
        return $this->roles[$rid] ?? ( $this->missing[$rid ?: ':' . $name] ??= $this->uniqueRole( $rid, $name ) );
    }


    /**
     * Returns the Drupal 8 role ID of a Drupal 7 role which isn't used by another role yet.
     */
    protected function uniqueRole( int $rid, string $name ): string
    {
        $used = array_flip( [...array_values( $this->roles ?? [] ), ...array_values( $this->missing )] );
        $role = $base = $this->roleId( $rid, $name );

        for( $i = 0; isset( $used[$role] ); $i++ ) {
            $role = $base . '_' . $rid . ( $i ? '_' . $i : '' );
        }

        return $role;
    }


    /**
     * Returns the Drupal 8 role ID of a Drupal 7 role created from its name.
     */
    protected function roleId( int $rid, string $name ): string
    {
        return match( $rid ) {
            1 => 'anonymous',
            2 => 'authenticated',
            default => Str::slug( $name, '_' ) ?: 'role_' . $rid,
        };
    }


    /**
     * Returns the value of a Drupal 7 variable.
     */
    public function variable( string $name ): mixed
    {
        // the variables used by the import are fetched at once
        if( $this->variables === null )
        {
            $this->variables = $this->exists( 'variable' )
                ? $this->db->table( 'variable' )->whereIn( 'name', self::VARIABLES )->pluck( 'value', 'name' )->map( fn( $value ) => Database::unserialize( $value ) )->all()
                : [];
            $this->variables += array_fill_keys( self::VARIABLES, null );
        }

        if( !array_key_exists( $name, $this->variables ) )
        {
            $value = $this->exists( 'variable' ) ? $this->db->table( 'variable' )->where( 'name', $name )->value( 'value' ) : null;
            $this->variables[$name] = Database::unserialize( $value );
        }

        return $this->variables[$name];
    }
}
