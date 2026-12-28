<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

/**
 * Schema registry class.
 */
class Schema
{
    /**
     * Schema sections whose keys are element, meta and config types or file meta data
     */
    public const SECTIONS = ['content', 'meta', 'config', 'file'];

    /**
     * Built-in keys of the file meta data which can't be redefined by the "file" section
     */
    public const FILE_KEYS = ['focus', 'size'];

    /**
     * Field types supported by the "file" section
     */
    private const FILE_TYPES = [
        'color', 'date', 'markdown', 'number', 'plaintext', 'select', 'string', 'switch', 'text', 'url',
    ];


    /**
     * Returns the action handler of a content element type.
     *
     * The handler is only taken from the trusted schema and must never be read from the
     * stored element data, which a content author could set to an arbitrary callable
     * that app()->call() would invoke server-side (RCE).
     *
     * @param string $type Content element type
     * @return callable|string|null Callable or "Class@method" for app()->call(), NULL if the type has no action
     */
    public static function action( string $type ) : callable|string|null
    {
        $field = self::field( 'content', $type, 'action' ) ?? [];
        return ( $field['type'] ?? null ) === 'hidden' ? ( $field['value'] ?? null ) : null;
    }


    /**
     * Returns all registered and discovered themes merged with the core theme first.
     *
     * @return array<string, array<string, mixed>> All available themes
     */
    public static function all() : array
    {
        $all = array_merge( self::loaded(), Hooks::get()->themes );
        return array_intersect_key( $all, ['cms' => true] ) + $all;
    }


    /**
     * Returns the definition of a field of an entry type.
     *
     * @param string $section Schema section (content, meta, config)
     * @param string $type Entry type, e.g. "meta-tags"
     * @param string $name Field name, e.g. "description"
     * @return array<string, mixed>|null Field definition or NULL if the type has no such field
     */
    public static function field( string $section, string $type, string $name ) : ?array
    {
        $field = self::schemas( $section )[$type]['fields'][$name] ?? null;
        return is_array( $field ) ? $field : null;
    }


    /**
     * Returns the field definitions of the file meta data registered in the "file" sections.
     *
     * The built-in keys and definitions with unsupported types or options and invalid patterns are left out.
     *
     * @return array<string, array<string, mixed>> Field definitions by meta data key
     */
    public static function file() : array
    {
        $options = array_flip( ['allowed', 'multiple', 'off', 'on', 'rel', 'required', 'secret'] );

        $fields = array_filter( array_diff_key( self::schemas( 'file' ), array_flip( self::FILE_KEYS ) ), fn( $field ) => is_array( $field )
            && in_array( $field['type'] ?? null, self::FILE_TYPES, true )
            && !array_filter( array_intersect_key( $field, $options ) )
            // only the input field for strings checks the pattern
            && ( !isset( $field['pattern'] ) || $field['type'] === 'string' )
            && @preg_match( SettingsValidation::regex( (string) ( $field['pattern'] ?? '' ) ), '' ) !== false
            // longer URLs are always rejected
            && ( $field['type'] !== 'url' || ( $field['max'] ?? 0 ) <= SettingsValidation::MAX_URL )
        );

        // default values would be shown in the admin panel but not stored, while the
        // default limits are also used by the admin panel and MCP clients
        return array_map( fn( $field ) => array_diff_key( $field, ['default' => null] ) + match( $field['type'] ) {
            'markdown', 'plaintext', 'string', 'text' => ['max' => SettingsValidation::MAX_LENGTH],
            // input fields only show errors for values rejected by the server if they are strict
            'date', 'number' => ['strict' => true],
            // values of files are always optional
            'select' => ['clearable' => true],
            'url' => ['strict' => true, 'max' => SettingsValidation::MAX_URL],
            default => [],
        }, $fields );
    }


    /**
     * Returns a single theme by name.
     *
     * @param string $name Theme name
     * @return array<string, mixed>|null Theme data or null
     */
    public static function get( string $name ) : ?array
    {
        return Hooks::get()->themes[$name] ?? self::loaded()[$name] ?? null;
    }


    /**
     * Registers a theme from a given path.
     *
     * Without prefix, the content elements of the schema are shared by all themes like the
     * core elements and rendered by the views of the page theme or the "cms" namespace.
     *
     * @param string $path Base path of the theme
     * @param string $name Theme identifier
     * @param bool $prefix Prefix the schema keys with the theme name, e.g. "app::promo"
     */
    public static function register( string $path, string $name, bool $prefix = true ) : void
    {
        $data = self::meta( $path );
        $data['path'] = $path;

        if( $prefix ) {
            $data = self::prefix( $data, $name );
        }

        Hooks::get()->themes[$name] = $data;
    }


    /**
     * Returns the flattened schemas of one section across all themes.
     *
     * Core keys and keys of schemas registered without prefix are un-prefixed, other keys are
     * prefixed with "{name}::". The first schema of a key wins and the core schemas come first.
     *
     * @param string $section Schema section (content, meta, config, file)
     * @return array<string, mixed> Flattened schemas
     */
    public static function schemas( string $section ) : array
    {
        $result = [];

        foreach( self::all() as $theme )
        {
            foreach( $theme[$section] ?? [] as $entry => $value ) {
                $result[$entry] ??= $value;
            }
        }

        return $result;
    }


    /**
     * Returns the content section names defined for a page type in schema.json.
     *
     * Sections are the layout regions a page type exposes (e.g. "main", "footer")
     * and are used as the valid "group" values of its content elements. Results are
     * merged across all registered themes.
     *
     * @param string|null $type Page type or null for all page types
     * @return array<int, string> Section names
     */
    public static function sections( ?string $type = null ) : array
    {
        $result = [];

        foreach( self::all() as $theme )
        {
            $types = $theme['types'] ?? [];
            $defs = $type !== null ? [$types[$type] ?? []] : array_values( $types );

            foreach( $defs as $def )
            {
                foreach( (array) ( $def['sections'] ?? [] ) as $section ) {
                    $result[$section] = true;
                }
            }
        }

        return array_keys( $result );
    }


    /**
     * Sets the optional dynamic theme source.
     *
     * @param (\Closure(): array<string, array<string, mixed>>)|null $callback
     */
    public static function source( ?\Closure $callback ) : void
    {
        Hooks::get()->source = $callback;
    }


    /**
     * Returns normalized themes from the dynamic source.
     *
     * @return array<string, array<string, mixed>> Themes keyed by name
     */
    private static function loaded() : array
    {
        if( !( $source = Hooks::get()->source ) ) {
            return [];
        }

        $themes = $source();

        foreach( $themes as $name => $data ) {
            $themes[$name] = self::prefix( $data, $name );
        }

        return $themes;
    }


    /**
     * Reads and validates schema.json from the given path.
     *
     * @param string $path Base path of the theme
     * @return array<string, mixed> Parsed theme metadata
     * @throws Exception If schema.json is missing or invalid
     */
    private static function meta( string $path ) : array
    {
        $file = $path . '/schema.json';

        if( !file_exists( $file ) ) {
            throw new Exception( __( 'Missing schema.json in ":path"', ['path' => $path] ) );
        }

        $json = file_get_contents( $file );

        if( $json === false || strlen( $json ) > 1048576 ) {
            throw new Exception( __( 'Invalid schema.json in ":path"', ['path' => $path] ) );
        }

        $data = json_decode( $json, true );

        if( !is_array( $data ) ) {
            throw new Exception( __( 'Invalid JSON in schema.json at ":path"', ['path' => $path] ) );
        }

        if( isset( $data['website'] ) && !Utils::isValidUrl( $data['website'], strict: false ) ) {
            unset( $data['website'] );
        }

        $data['preview'] = file_exists( $path . '/preview.webp' ) ? $path . '/preview.webp' : null;

        return $data;
    }


    /**
     * Prefixes schema keys with the theme name.
     *
     * @param array<string, mixed> $data Theme data
     * @param string $name Theme name
     * @return array<string, mixed> Theme data with prefixed keys
     */
    private static function prefix( array $data, string $name ) : array
    {
        foreach( self::SECTIONS as $section )
        {
            if( !empty( $data[$section] ) ) {
                $data[$section] = array_combine( array_map( fn( $key ) => $name . '::' . $key, array_keys( $data[$section] ) ), $data[$section] );
            }
        }

        return $data;
    }
}
