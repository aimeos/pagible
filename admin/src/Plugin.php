<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;


/**
 * Registry for admin panel extensions.
 *
 * Composer packages register top-level navigation panels ("products") and editor
 * sub-panels ("page:settings") whose Vue components are loaded by the admin SPA.
 */
class Plugin
{
    /**
     * Registered translation catalogs indexed by context.
     *
     * @var array<string, string>
     */
    private static array $i18n = [];

    /**
     * Registered top-level navigation panels indexed by key.
     *
     * @var array<string, array<string, string>>
     */
    private static array $panels = [];

    /**
     * Registered editor sub-panels indexed by host and key.
     *
     * @var array<string, array<string, array<string, string>>>
     */
    private static array $subpanels = [];


    /**
     * Returns all registered panels and sub-panels in registration order.
     *
     * If versioned, the component and translation catalog URLs contain the modification time
     * of the published files so browsers load republished files again, see Utils::version().
     *
     * @param bool $versioned TRUE to add the file versions to the component and catalog URLs
     * @return array{
     *   i18n: array<string, string>,
     *   panels: array<string, array<string, string>>,
     *   subpanels: array<string, array<string, array<string, string>>>
     * }
     */
    public static function all( bool $versioned = false ) : array
    {
        if( !$versioned )
        {
            return [
                'i18n' => self::$i18n,
                'panels' => self::$panels,
                'subpanels' => self::$subpanels,
            ];
        }

        $version = fn( string $url ) => Utils::version( rawurldecode( (string) parse_url( $url, PHP_URL_PATH ) ), $url );
        $component = fn( array $panel ) => array_replace( $panel, ['component' => $version( $panel['component'] )] );

        return [
            'i18n' => array_map( $version, self::$i18n ),
            'panels' => array_map( $component, self::$panels ),
            'subpanels' => array_map( fn( $panels ) => array_map( $component, $panels ), self::$subpanels ),
        ];
    }


    /**
     * Registers a package-owned admin translation catalog.
     *
     * The URL must be a same-origin absolute path containing one "{locale}"
     * placeholder, which the admin replaces with its active language. Without URL,
     * the catalog is expected in the published "/vendor/cms/<key>/i18n/" directory.
     *
     * @param string $key Translation context matching "[a-z0-9_-]+"
     * @param string|null $url Catalog URL, e.g. "/vendor/cms/example/i18n/{locale}.json"
     * @throws \InvalidArgumentException If the key or catalog URL is invalid
     * @throws \LogicException If the key is already registered differently
     */
    public static function i18n( string $key, ?string $url = null ) : void
    {
        if( !preg_match( '/^[a-z0-9_-]+$/', $key ) ) {
            throw new \InvalidArgumentException( "Invalid translation key '$key'" );
        }

        $url ??= '/vendor/cms/' . $key . '/i18n/{locale}.json';

        self::url( $key, $url, 'translation catalog' );

        if( substr_count( $url, '{locale}' ) !== 1 ) {
            throw new \InvalidArgumentException( "Translation catalog URL '$url' for plugin '$key' requires one '{locale}' placeholder" );
        }

        self::add( self::$i18n, $key, $url, "Translation catalog '$key' is already registered" );
    }


    /**
     * Registers an admin panel extension.
     *
     * A top-level key like "products" adds a navigation panel and requires a "permission".
     * Its component renders the panel body; the admin SPA provides the app bar, navigation
     * and main content layout. A sub-panel key like "page:settings" adds a tab to the page,
     * element or file editor and inherits the host view's permission. An optional "permission"
     * additionally restricts a sub-panel to users with that permission. An "i18n" context
     * without registered catalog adds the catalog from "/vendor/cms/<i18n>/i18n/".
     *
     * @param string $key Panel key, e.g. "products" or "page:settings"
     * @param array<string, string> $definition Definition with "label", "component" and optional "icon"/"i18n"/"permission"
     * @throws \InvalidArgumentException If the key, definition or component URL is invalid
     * @throws \LogicException If the key is already registered
     */
    public static function register( string $key, array $definition ) : void
    {
        if( empty( $definition['label'] ) ) {
            throw new \InvalidArgumentException( "Plugin '$key' requires a 'label'" );
        }

        self::url( $key, $definition['component'] ?? null, 'component' );

        if( isset( $definition['i18n'] ) && !isset( self::$i18n[$definition['i18n']] ) ) {
            self::i18n( $definition['i18n'] );
        }

        if( strpos( $key, ':' ) === false ) {
            self::panel( $key, $definition );
        } else {
            self::subpanel( $key, $definition );
        }
    }


    /**
     * Adds an entry unless the same entry is already registered.
     *
     * @template T
     * @param array<string, T> $list Registry to add the entry to
     * @param string $key Registry key
     * @param T $value Entry to add
     * @param string $error Message if the key is registered with a different entry
     * @throws \LogicException If the key is already registered differently
     */
    private static function add( array &$list, string $key, mixed $value, string $error ) : void
    {
        if( isset( $list[$key] ) && $list[$key] !== $value ) {
            throw new \LogicException( $error );
        }

        $list[$key] = $value;
    }


    /**
     * Registers a top-level navigation panel.
     *
     * @param string $key Panel key matching "[a-z0-9_-]+"
     * @param array<string, string> $definition Panel definition
     * @throws \InvalidArgumentException If the key or required fields are invalid
     * @throws \LogicException If the key is already registered
     */
    private static function panel( string $key, array $definition ) : void
    {
        if( !preg_match( '/^[a-z0-9_-]+$/', $key ) ) {
            throw new \InvalidArgumentException( "Invalid plugin key '$key'" );
        }

        if( empty( $definition['permission'] ) ) {
            throw new \InvalidArgumentException( "Plugin '$key' requires a 'permission'" );
        }

        $panel = [
            'label' => $definition['label'],
            'permission' => $definition['permission'],
            'component' => $definition['component'],
        ];

        if( !empty( $definition['icon'] ) ) {
            $panel['icon'] = $definition['icon'];
        }

        if( isset( $definition['i18n'] ) ) {
            $panel['i18n'] = $definition['i18n'];
        }

        self::add( self::$panels, $key, $panel, "Plugin '$key' is already registered" );
    }


    /**
     * Registers an editor sub-panel.
     *
     * @param string $key Sub-panel key like "page:settings"
     * @param array<string, string> $definition Sub-panel definition
     * @throws \InvalidArgumentException If the host or key is invalid
     * @throws \LogicException If the key is already registered
     */
    private static function subpanel( string $key, array $definition ) : void
    {
        if( !preg_match( '/^(page|element|file):[a-z0-9_-]+$/', $key ) ) {
            throw new \InvalidArgumentException( "Invalid sub-panel key '$key'" );
        }

        [$host, $name] = explode( ':', $key, 2 );

        $panel = [
            'label' => $definition['label'],
            'component' => $definition['component'],
        ];

        if( isset( $definition['i18n'] ) ) {
            $panel['i18n'] = $definition['i18n'];
        }

        if( !empty( $definition['permission'] ) ) {
            $panel['permission'] = $definition['permission'];
        }

        self::$subpanels[$host] ??= [];
        self::add( self::$subpanels[$host], $name, $panel, "Plugin '$key' is already registered" );
    }


    /**
     * Validates a same-origin URL of a plugin resource.
     *
     * @param string $key Panel key for error messages
     * @param string|null $url Resource URL to validate
     * @param string $field Resource name for error messages
     * @throws \InvalidArgumentException If the URL is missing or unsafe
     */
    private static function url( string $key, ?string $url, string $field ) : void
    {
        if( empty( $url ) ) {
            throw new \InvalidArgumentException( "Plugin '$key' requires a '$field'" );
        }

        $decoded = rawurldecode( $url );

        if( $decoded[0] !== '/' || str_starts_with( $decoded, '//' )
            || str_contains( $decoded, '..' ) || str_contains( $decoded, '\\' )
            || preg_match( '/[\x00-\x20\x7f]/', $decoded )
        ) {
            throw new \InvalidArgumentException( "Invalid $field URL '$url' for plugin '$key'" );
        }
    }
}
