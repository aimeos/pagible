<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

use Illuminate\Database\Connection;


/**
 * Reads the Joomla version, the options of the components and the enabled modules and site languages from the extensions table.
 *
 * The enabled plugins are read by Plugins, see rows() and columns().
 */
class Extensions
{
    use Remembers;

    /** Name of the articles component */
    public const COMPONENT_CONTENT = 'com_content';
    /** Name of the categories component */
    public const COMPONENT_CATEGORIES = 'com_categories';
    /** Name of the languages component */
    public const COMPONENT_LANGUAGES = 'com_languages';
    /** Name of the menus component */
    public const COMPONENT_MENUS = 'com_menus';
    /** Name of the redirect component */
    public const COMPONENT_REDIRECT = 'com_redirect';
    /** Name of the tags component */
    public const COMPONENT_TAGS = 'com_tags';
    /** Name of the users component */
    public const COMPONENT_USERS = 'com_users';

    /** Joomla client ID of the site, the administrator has 1 */
    public const SITE_CLIENT = 0;

    /** Option of the users component containing the user group of the guests */
    protected const GUEST_GROUP_OPTION = 'guest_usergroup';

    /** Joomla value of enabled extensions */
    public const ENABLED = 1;

    /** Name of the Joomla extensions table without prefix */
    protected const TABLE = 'extensions';
    /** Column of the extensions and the rows of the extensions containing the Joomla client ID */
    protected const CLIENT_COLUMN = 'client_id';

    /** Extension types of the components, languages, modules, plugins and the Joomla files */
    protected const TYPE_COMPONENT = 'component';
    protected const TYPE_LANGUAGE = 'language';
    protected const TYPE_MODULE = 'module';
    protected const TYPE_FILE = 'file';
    protected const TYPE_PLUGIN = 'plugin';

    /** Name of the file extension of the Joomla core files containing the Joomla version */
    protected const JOOMLA_FILES = 'joomla';

    /** @var array<string, mixed> Fetched values by cache key, NULL for the ones which don't exist */
    protected array $cache = [];
    /** @var array<string, array<string, mixed>>|null Decoded options of the components by name */
    protected ?array $params = null;
    /** @var array<string, list<\stdClass>>|null Rows of the components, languages, modules, plugins and Joomla files by extension type */
    protected ?array $rows = null;


    /**
     * @param Connection $db Connection to the Joomla database
     * @param Schema $schema Existing Joomla tables and columns
     */
    public function __construct( protected Connection $db, protected Schema $schema )
    {
    }


    /**
     * Returns the options of the component, e.g. the ones of the articles component the articles, categories and menu items can override.
     *
     * @param string $component Name of the Joomla component
     * @return array<string, mixed> Options by name
     */
    public function componentParams( string $component ): array
    {
        // the options of all components are fetched at once instead of one query per component
        if( $this->params === null )
        {
            $params = [];

            foreach( $this->rows( self::TYPE_COMPONENT ) as $row ) {
                $params[(string) $row->element] ??= $row->params;
            }

            $this->params = array_map( fn( $value ) => Value::decode( $value ), $params );
        }

        return $this->params[$component] ?? [];
    }


    /**
     * Returns the user group of the guests configured in the users component.
     *
     * @return int|null ID of the user group or NULL if it isn't configured
     */
    public function guestGroup(): ?int
    {
        $guest = $this->componentParams( self::COMPONENT_USERS )[self::GUEST_GROUP_OPTION] ?? null;
        return is_numeric( $guest ) ? (int) $guest : null;
    }


    /**
     * Returns the names of the module types enabled for the client, NULL if the installed extensions are unknown.
     *
     * Only module extensions are returned because other extension types like components or plugins can have the same name.
     * The client of the extensions is only compared if the extensions table contains it.
     *
     * @param int $client Joomla client ID, e.g. SITE_CLIENT
     * @return array<int, string>|null Module type names like "mod_custom" or NULL if all modules can be used
     *  because the extensions table or its module extensions of the client don't exist
     */
    public function enabledModules( int $client ): ?array
    {
        return $this->remember( $this->cache, 'modules:' . $client, function() use ( $client ) {
            if( !$this->known() ) {
                return null;
            }

            $clients = $this->schema->hasColumn( self::TABLE, self::CLIENT_COLUMN );
            $rows = array_filter( $this->rows( self::TYPE_MODULE ), fn( $row ) => !$clients || (int) $row->{self::CLIENT_COLUMN} === $client );

            // without module extensions, the installed modules are unknown like the site languages
            if( !$rows ) {
                return null;
            }

            return array_values( array_unique( array_map( fn( $row ) => (string) $row->element,
                array_filter( $rows, fn( $row ) => (int) $row->enabled === self::ENABLED ) ) ) );
        } );
    }


    /**
     * Tests if the extensions table exists, otherwise the installed extensions are unknown.
     */
    public function known(): bool
    {
        return $this->schema->tableIfExists( self::TABLE ) !== null;
    }


    /**
     * Returns the rows of the extensions of the type, the rows of all extension types used are fetched by one query.
     *
     * Without extensions table, the installed extensions are unknown and no rows are returned.
     *
     * Only the options of the components and plugins and the manifest of the Joomla files are fetched,
     * because the ones of the other extensions aren't used.
     *
     * @param string $type Extension type, e.g. "plugin"
     * @return list<\stdClass> Rows with "type", "element", "enabled", "folder", "params" and the existing "client_id", "access", "state" and "manifest_cache" columns
     */
    public function rows( string $type ): array
    {
        if( !$this->known() ) {
            return [];
        }

        if( $this->rows === null )
        {
            // the identifiers in the raw expressions aren't quoted because they are no reserved words in the supported databases
            $query = $this->db->table( $this->schema->table( self::TABLE ) )
                ->whereIn( 'type', [self::TYPE_COMPONENT, self::TYPE_LANGUAGE, self::TYPE_MODULE, self::TYPE_PLUGIN, self::TYPE_FILE] )
                ->select( array_merge( ['type', 'element', 'enabled', 'folder'], $this->columns( [self::CLIENT_COLUMN, 'access', 'state'] ) ) )
                ->selectRaw( 'CASE WHEN type IN (?, ?) THEN params END AS params', [self::TYPE_COMPONENT, self::TYPE_PLUGIN] );

            if( $this->schema->hasColumn( self::TABLE, 'manifest_cache' ) )
            {
                $query->selectRaw( 'CASE WHEN type = ? AND element = ? THEN manifest_cache END AS manifest_cache', [self::TYPE_FILE, self::JOOMLA_FILES] );
            }

            $this->rows = [];

            foreach( $query->get() as $row ) {
                $this->rows[(string) $row->type][] = $row;
            }
        }

        return $this->rows[$type] ?? [];
    }


    /**
     * Returns the columns of the extensions table which exist.
     *
     * @param list<string> $columns Names of the columns
     * @return list<string> Names of the existing columns
     */
    public function columns( array $columns ): array
    {
        return array_values( $this->schema->existingColumns( self::TABLE, $columns ) );
    }


    /**
     * Returns the Joomla language tags of the enabled site languages.
     *
     * Joomla doesn't show the content languages whose site language isn't installed or enabled.
     *
     * @return array<int, string>|null Language tags like "en-GB" or NULL if the installed languages are unknown
     */
    public function siteLanguages(): ?array
    {
        return $this->remember( $this->cache, 'languages', fn() => $this->fetchSiteLanguages() );
    }


    /**
     * Returns the major version of Joomla.
     *
     * @return Version Major version like 3, 4 or 5, unknown if the installed extensions are unknown
     */
    public function version(): Version
    {
        return $this->remember( $this->cache, 'version', fn() => new Version( $this->fetchVersion() ) );
    }


    /**
     * Fetches the Joomla language tags of the enabled site languages.
     *
     * @return array<int, string>|null Language tags like "en-GB" or NULL if the installed languages are unknown
     */
    protected function fetchSiteLanguages(): ?array
    {
        if( !$this->schema->hasColumn( self::TABLE, self::CLIENT_COLUMN ) ) {
            return null;
        }

        $rows = array_filter( $this->rows( self::TYPE_LANGUAGE ), fn( $row ) => (int) $row->{self::CLIENT_COLUMN} === self::SITE_CLIENT );

        // without language extensions, the installed languages are unknown
        if( !$rows ) {
            return null;
        }

        return array_values( array_map( fn( $row ) => (string) $row->element, array_filter( $rows, fn( $row ) => (int) $row->enabled === self::ENABLED ) ) );
    }


    /**
     * Reads the major version of Joomla from the manifest of the Joomla files.
     *
     * @return int|null Major version like 3, 4 or 5 or NULL if it's unknown
     */
    protected function fetchVersion(): ?int
    {
        if( !$this->schema->hasColumn( self::TABLE, 'manifest_cache' ) ) {
            return null;
        }

        $files = array_filter( $this->rows( self::TYPE_FILE ), fn( $row ) => (string) $row->element === self::JOOMLA_FILES );
        $manifest = ( $file = reset( $files ) ) !== false ? $file->manifest_cache ?? null : null;
        $version = Value::decode( $manifest )['version'] ?? null;

        if( !is_string( $version ) || !preg_match( '/^([0-9]+)\./', $version, $match ) ) {
            return null;
        }

        return (int) $match[1];
    }
}
