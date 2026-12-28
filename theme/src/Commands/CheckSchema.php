<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Schema;
use Aimeos\Cms\Theme;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\View;


class CheckSchema extends Command
{
    /**
     * Field types available in the admin panel (admin/js/fields/*.vue)
     */
    public const TYPES = [
        'audio', 'autocomplete', 'checkbox', 'color', 'combobox', 'date', 'file', 'hidden', 'html',
        'image', 'images', 'items', 'map', 'markdown', 'media', 'number', 'plaintext', 'radio',
        'range', 'select', 'slider', 'string', 'switch', 'table', 'text', 'url', 'video',
    ];

    /**
     * Command name
     */
    protected $signature = 'cms:schema:check
        {theme?* : Names of the themes to check (all registered if empty)}';

    /**
     * Command description
     */
    protected $description = 'Check the schema.json files of the registered themes for errors';


    /**
     * Execute command
     */
    public function handle() : int
    {
        $names = (array) $this->argument( 'theme' );
        $count = 0;

        foreach( Schema::all() as $theme => $data )
        {
            if( !empty( $names ) && !in_array( $theme, $names, true ) ) {
                continue;
            }

            $errors = $this->errors( $theme, $data );
            $count += count( $errors );

            foreach( $errors as $error ) {
                $this->error( $theme . ': ' . $error );
            }

            foreach( [...$this->clashes( $data ), ...$this->warnings( $data )] as $warning ) {
                $this->warn( $theme . ': ' . $warning );
            }
        }

        if( $count ) {
            return 1;
        }

        $this->info( 'No errors found' );
        return 0;
    }


    /**
     * Returns the errors of the action field of a content element.
     *
     * @param array<string, mixed> $field Action field definition
     * @return array<int, string> Error messages
     */
    protected function action( string $key, array $field ) : array
    {
        $value = $field['value'] ?? null;

        if( !is_string( $value ) || $value === '' ) {
            return [sprintf( '"%s" has an action field without value', $key )];
        }

        [$class, $method] = array_pad( explode( '@', $value, 2 ), 2, '__invoke' );

        if( !class_exists( $class ) || !method_exists( $class, $method ) ) {
            return [sprintf( '"%s" uses the action "%s" which doesn\'t exist', $key, $value )];
        }

        return [];
    }


    /**
     * Returns warnings for the keys of a theme which another schema defines before.
     *
     * Only the first registered schema of a key is used, e.g. if a schema registered without
     * prefix uses the name of a bundled element.
     *
     * @param array<string, mixed> $data Theme data
     * @return array<int, string> Warning messages
     */
    protected function clashes( array $data ) : array
    {
        $warnings = [];

        foreach( Schema::SECTIONS as $section )
        {
            $schemas = Schema::schemas( $section );

            // built-in meta data of files
            if( $section === 'file' ) {
                $schemas = array_fill_keys( Schema::FILE_KEYS, null ) + $schemas;
            }

            foreach( (array) ( $data[$section] ?? [] ) as $key => $schema )
            {
                if( $schemas[$key] !== $schema ) {
                    $warnings[] = sprintf( '"%s" is already defined by another schema and ignored', $key );
                }
            }
        }

        return $warnings;
    }


    /**
     * Returns the errors of all schemas of a theme.
     *
     * @param array<string, mixed> $data Theme data
     * @return array<int, string> Error messages
     */
    protected function errors( string $theme, array $data ) : array
    {
        $errors = [];
        $keys = array_merge( ...array_map( fn( $section ) => array_keys( (array) ( $data[$section] ?? [] ) ), Schema::SECTIONS ) );

        // layouts and theme config of page types need the theme name as prefix
        if( $theme !== 'cms' && !empty( $data['types'] ) && array_filter( $keys, fn( $key ) => !str_contains( (string) $key, '::' ) ) ) {
            $errors[] = 'Page types require a schema registered with prefix';
        }

        foreach( Schema::SECTIONS as $section )
        {
            foreach( (array) ( $data[$section] ?? [] ) as $key => $schema )
            {
                $fields = (array) ( $schema['fields'] ?? [] );
                $errors = array_merge( $errors, $this->fields( $key, $fields ) );

                if( $section === 'content' && isset( $fields['action'] ) ) {
                    $errors = array_merge( $errors, $this->action( $key, (array) $fields['action'] ) );
                }

                // themes from the storage disk resolve their views at runtime
                if( !in_array( $section, ['config', 'file'], true ) && isset( $data['path'] ) && !$this->view( $key ) ) {
                    $errors[] = sprintf( '"%s" has no view', $key );
                }
            }
        }

        $meta = (array) ( $data['file'] ?? [] );
        $errors = array_merge( $errors, $this->fields( 'file', $meta ) );

        foreach( array_keys( array_diff_key( $meta, Schema::file(), array_flip( Schema::FILE_KEYS ) ) ) as $name ) {
            $errors[] = sprintf( '"file.%s" has a type, option or pattern which isn\'t supported for files', $name );
        }

        return $errors;
    }


    /**
     * Returns the errors of the fields of a schema including nested items.
     *
     * @param array<mixed> $fields Field definitions
     * @return array<int, string> Error messages
     */
    protected function fields( string $path, array $fields ) : array
    {
        $errors = [];

        foreach( $fields as $name => $field )
        {
            $code = $path . '.' . $name;
            $type = is_array( $field ) ? ( $field['type'] ?? null ) : null;

            if( !is_string( $type ) || !in_array( $type, self::TYPES, true ) )
            {
                $errors[] = sprintf( '"%s" has the unknown type "%s"', $code, is_string( $type ) ? $type : '' );
                continue;
            }

            if( in_array( $type, ['radio', 'select'] ) && empty( $field['options'] ) ) {
                $errors[] = sprintf( '"%s" has no options', $code );
            }

            if( $type === 'autocomplete' && empty( $field['options'] ) && empty( $field['query'] ) && empty( $field['url'] ) ) {
                $errors[] = sprintf( '"%s" needs options, a query or an URL', $code );
            }

            if( $type === 'items' ) {
                $errors = array_merge( $errors, $this->fields( $code, (array) ( $field['item'] ?? [] ) ) );
            }
        }

        return $errors;
    }


    /**
     * Returns the literal color values of the custom properties in the :root rules of the CSS file.
     *
     * @return array<string, array<string, string>> Color values by mode ("light", "dark") and property name
     */
    protected function colors( string $file ) : array
    {
        $result = ['light' => [], 'dark' => []];
        $css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) @file_get_contents( $file ) );

        preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER );

        foreach( $rules as [, $selectors, $body] )
        {
            foreach( array_map( fn( $sel ) => (string) preg_replace( '/[\s"\']+/', '', $sel ), explode( ',', $selectors ) ) as $selector )
            {
                $mode = match( $selector ) {
                    ':root', ':root[data-theme=light]', ':root:not([data-theme=dark])' => 'light',
                    ':root[data-theme=dark]', ':root:not([data-theme=light])' => 'dark',
                    default => null,
                };

                if( $mode )
                {
                    preg_match_all( '/(--[a-z0-9-]+)\s*:\s*(#[0-9a-f]{3,8})\s*(?:;|$)/i', $body, $decls, PREG_SET_ORDER );

                    foreach( $decls as [, $name, $value] ) {
                        $result[$mode][$name] = $this->hex( $value );
                    }
                    break;
                }
            }
        }

        return $result;
    }


    /**
     * Returns the color in the long, upper case hex notation for comparison.
     */
    protected function hex( string $color ) : string
    {
        $color = strtoupper( trim( $color ) );

        if( preg_match( '/^#([0-9A-F]{3,4})$/', $color, $match ) ) {
            $color = '#' . implode( '', array_map( fn( $c ) => $c . $c, str_split( $match[1] ) ) );
        }

        return strlen( $color ) === 9 && str_ends_with( $color, 'FF' ) ? substr( $color, 0, 7 ) : $color;
    }


    /**
     * Tests if one of the views Theme::names() resolves for the schema exists.
     */
    protected function view( string $key ) : bool
    {
        $names = Theme::names( new PageView( ['theme' => 'cms'] ), (object) ['type' => $key] );

        return collect( $names )->contains( fn( $name ) => View::exists( $name ) );
    }


    /**
     * Returns warnings for theme color defaults that differ from the colors in the theme's cms.css file.
     *
     * The defaults are shown in the admin panel and used for the browser theme color
     * while the page is styled by the cms.css file until an editor changes the colors.
     *
     * @param array<string, mixed> $data Theme data
     * @return array<int, string> Warning messages
     */
    protected function warnings( array $data ) : array
    {
        $file = ( $data['path'] ?? '' ) . '/public/cms.css';

        if( !isset( $data['path'] ) || !is_file( $file ) ) {
            return [];
        }

        $colors = $this->colors( $file );
        $warnings = [];

        foreach( (array) ( $data['config'] ?? [] ) as $key => $schema )
        {
            $mode = match( preg_replace( '/^.*::/', '', (string) $key ) ) {
                'theme' => 'light',
                'theme-dark' => 'dark',
                default => null,
            };

            if( !$mode ) {
                continue;
            }

            foreach( (array) ( $schema['fields'] ?? [] ) as $name => $field )
            {
                $default = is_array( $field ) && ( $field['type'] ?? null ) === 'color' ? $this->hex( (string) ( $field['default'] ?? '' ) ) : '';
                $css = $colors[$mode][$name] ?? null;

                if( $default !== '' && $css !== null && $css !== $default ) {
                    $warnings[] = sprintf( '"%s.%s" has the default "%s" but cms.css uses "%s"', $key, $name, $default, $css );
                }
            }
        }

        return $warnings;
    }
}
