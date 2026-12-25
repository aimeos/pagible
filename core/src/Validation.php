<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Exceptions\InvalidInputException;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Authenticatable;


class Validation
{
    /** @var array<class-string, array<string, int>> Maximum string lengths or integer values of the fields */
    private const LIMITS = [
        Element::class => ['lang' => 10, 'name' => 255, 'type' => 50],
        File::class => [
            'description' => 10000, 'lang' => 10, 'mime' => 100, 'name' => 255, 'path' => 255,
            'tag' => 40, 'transcription' => 1000000,
        ],
        PageView::class => [
            'cache' => 32767, 'domain' => 255, 'lang' => 10, 'name' => 255, 'path' => 255,
            'status' => 32767, 'tag' => 40, 'theme' => 30, 'title' => 255, 'to' => 255, 'type' => 30,
        ],
    ];

    /** @var array<string, bool> Scalar fields containing non-negative integers */
    private const NUMBERS = ['cache' => true, 'status' => true];

    /** Maximum number of entries in lists of settings if the field doesn't define less */
    private const SETTING_ENTRIES = 100;

    /** Maximum number of characters of setting strings if the field doesn't define a maximum */
    private const SETTING_LENGTH = 255;

    /** @var array<string, bool> Fields containing one text per language code */
    private const TEXTS = ['description' => true, 'transcription' => true];


    /**
     * Returns the trimmed, deduplicated and sorted list of non-empty strings.
     *
     * @param iterable<mixed> $values Values to normalize
     * @param string $label Name of the values used in error messages, e.g. "Access values"
     * @param int $length Maximum number of characters of each value
     * @param int|null $max Maximum number of unique values or NULL for no limit
     * @return list<string> Normalized values
     * @throws InvalidInputException If a value is invalid or the values exceed the limits
     */
    public static function stringList( iterable $values, string $label, int $length, ?int $max = null ) : array
    {
        $result = [];

        foreach( $values as $value )
        {
            if( !is_string( $value ) || ( $value = trim( $value ) ) === '' ) {
                throw new InvalidInputException( __( ':label must be non-empty strings.', ['label' => $label] ) );
            }

            if( mb_strlen( $value ) > $length ) {
                throw new InvalidInputException( __( ':label may not be longer than :length characters.', ['label' => $label, 'length' => $length] ) );
            }

            $result[$value] = true;

            if( $max !== null && count( $result ) > $max ) {
                throw new InvalidInputException( __( ':label may not exceed :max entries.', ['label' => $label, 'max' => $max] ) );
            }
        }

        $result = array_map( 'strval', array_keys( $result ) );
        sort( $result, SORT_STRING );

        return $result;
    }


    /**
     * Validates the scalar fields and the texts by language code of the input against the limits of the model.
     *
     * @param class-string<Element|File|PageView> $model Model class the input is stored in
     * @param array<string, mixed> $input Input data
     * @throws InvalidInputException If a value has the wrong type, exceeds its limit or a language code is invalid
     */
    public static function limits( string $model, array $input ) : void
    {
        foreach( self::LIMITS[$model] as $key => $max )
        {
            if( ( $value = $input[$key] ?? null ) === null ) {
                continue;
            }

            if( isset( self::NUMBERS[$key] ) )
            {
                if( filter_var( $value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $max]] ) === false ) {
                    throw new InvalidInputException( __( 'Invalid value for ":key", expected an integer between 0 and :max', ['key' => $key, 'max' => $max] ) );
                }
            }
            elseif( isset( self::TEXTS[$key] ) )
            {
                self::texts( $key, $value, $max );
            }
            elseif( !is_scalar( $value ) || mb_strlen( (string) $value ) > $max ) {
                throw new InvalidInputException( __( 'Invalid value for ":key", expected up to :max characters', ['key' => $key, 'max' => $max] ) );
            }
            // elements and files can use an empty language for the default one
            elseif( $key === 'lang' && ( $value !== '' || $model === PageView::class ) )
            {
                self::lang( (string) $value );
            }
        }
    }


    /**
     * Validates the meta data of a file, e.g. the focal point and the size of an image.
     *
     * Only known keys are accepted and keys with NULL values are removed.
     *
     * @param mixed $meta Meta data of the file
     * @return \stdClass Validated meta data
     * @throws InvalidInputException If the meta data contains unknown keys or invalid values
     */
    public static function fileMeta( mixed $meta ) : \stdClass
    {
        if( $meta !== null && !is_array( $meta ) && !is_object( $meta ) ) {
            throw new InvalidInputException( __( 'Invalid file meta data, expected an object' ) );
        }

        $result = new \stdClass();

        foreach( (array) $meta as $key => $value )
        {
            if( $value === null ) {
                continue;
            }

            $result->{$key} = match( $key ) {
                'focus' => self::pair( $value, 0, 100 )
                    ?? throw new InvalidInputException( __( 'Invalid focal point, expected two integers between 0 and 100' ) ),
                // width and height in pixels, limited like in the PNG format
                'size' => self::pair( $value, 1, 2147483647 )
                    ?? throw new InvalidInputException( __( 'Invalid value of setting ":name"', ['name' => $key] ) ),
                default => throw new InvalidInputException( __( 'Unknown file meta data ":key"', ['key' => $key] ) ),
            };
        }

        return $result;
    }


    /**
     * Shortens the strings of the scalar fields to the storage limits of the model.
     *
     * Used for generated values like translations which shouldn't fail because of their length.
     *
     * @param class-string<Element|File|PageView> $model Model class the input is stored in
     * @param array<string, mixed> $input Input data
     * @return array<string, mixed> Input data with shortened strings
     */
    public static function truncate( string $model, array $input ) : array
    {
        foreach( self::LIMITS[$model] as $key => $max )
        {
            if( !isset( self::NUMBERS[$key] ) && is_string( $input[$key] ?? null ) ) {
                $input[$key] = mb_substr( $input[$key], 0, $max );
            }
        }

        return $input;
    }


    /**
     * Sanitizes page input: validates URL, strips config without permission,
     * sanitizes HTML content, populates per-element file lists, validates
     * content/meta/config schemas.
     *
     * @param array<string, mixed> $input Page input data
     * @param Authenticatable|null $user Authenticated user
     * @return array<string, mixed> Sanitized input
     * @throws Exception On validation failure
     */
    public static function page( array $input, ?Authenticatable $user = null ) : array
    {
        self::limits( PageView::class, $input );

        if( !Utils::isValidUrl( $input['to'] ?? null, strict: false ) ) {
            throw new InvalidInputException( __( 'Invalid URL ":url" in "to" field', ['url' => $input['to'] ?? ''] ) );
        }

        if( !Permission::allowed( 'page:config', $user ) ) {
            unset( $input['config'] );
        }

        // the source language is changed by Variants::setSource() only
        unset( $input['source'] );

        // host names are case insensitive and requests use lower case hosts
        if( is_string( $input['domain'] ?? null ) ) {
            $input['domain'] = mb_strtolower( $input['domain'] );
        }

        if( isset( $input['content'] ) ) {
            $input['content'] = self::content( $input['content'], $input['type'] ?? null );
        }

        if( array_key_exists( 'meta', $input ) ) {
            $input['meta'] = self::structured( $input['meta'], 'meta', true );
        }

        if( array_key_exists( 'config', $input ) ) {
            $input['config'] = self::structured( $input['config'], 'config', true );
        }

        return $input;
    }


    /**
     * Validates and builds content elements with auto IDs and group defaults.
     *
     * Elements without an explicit group, or with a group that is not a section of
     * the given page type, default to the first section defined for the page type in
     * schema.json (falling back to "main").
     *
     * @param array<int, array<string, mixed>|object> $items Content element items
     * @param string|null $type Page type whose sections provide the valid groups
     * @return array<int, object> Structured content elements
     * @throws Exception If content type is unknown
     */
    public static function content( array $items, ?string $type = null ) : array
    {
        $schemas = Schema::schemas( section: 'content' );
        $sections = Schema::sections( $type );
        $default = $sections[0] ?? 'main';

        return array_values( array_map( function( array|object $item ) use ( $schemas, $sections, $default ) {
            $item = (array) $item;
            $type = $item['type'] ?? null;

            if( $type === 'reference' ) {
                if( !is_string( $item['refid'] ?? null ) || $item['refid'] === '' ) {
                    throw new InvalidInputException( __( 'Invalid content reference ID' ) );
                }
            } elseif( !$type || !isset( $schemas[$type] ) ) {
                throw new InvalidInputException( __( 'Unknown content type ":type"', ['type' => $type ?? ''] ) );
            }

            $group = $item['group'] ?? $default;

            if( $sections && !in_array( $group, $sections, true ) ) {
                $group = $default;
            }

            $entry = [
                'id' => $item['id'] ?? Utils::uid(),
                'type' => $type,
                'group' => $group,
            ];

            if( !empty( $item['refid'] ) ) {
                $entry['refid'] = $item['refid'];
            }

            // the per-element "files" list is kept in sync with the file references in the
            // element data, so readers resolving files from it (JSON:API, blog list) work
            if( $type === 'reference' ) {
                if( !empty( $item['files'] ) ) {
                    $entry['files'] = array_values( (array) $item['files'] );
                }
            } else {
                $entry['data'] = self::defaults( $type, $item['data'] ?? [], 'content', $schemas );

                if( $files = self::files( $entry['data'] ) ) {
                    $entry['files'] = $files;
                }
            }

            return (object) $entry;
        }, $items ) );
    }


    /**
     * Applies schema defaults and generated collection identities to element data.
     *
     * Hidden fields carry a fixed "value" in the schema (e.g. the action handler
     * class for "toc" and "blog" elements). The admin editor injects these values
     * client-side, so this ensures non-browser writers (MCP/LLM, GraphQL, importers)
     * produce the same data and the action gets wired up on render.
     *
     * @param string $type Element/section type name
     * @param object|array<string, mixed> $data Element data fields
     * @param string $section Schema section ('content', 'meta', 'config')
     * @param array<string, mixed>|null $schemas Pre-loaded schemas or null to load
     * @return object Data with schema defaults applied
     */
    public static function defaults( string $type, object|array $data, string $section = 'content',
        ?array $schemas = null
    ) : object {
        $data = (object) $data;
        $schemas ??= Schema::schemas( section: $section );

        return self::fields( $data, $schemas[$type]['fields'] ?? [] );
    }


    /**
     * Builds one canonical meta/config entry.
     *
     * @param string $type Entry type
     * @param object|array<string, mixed> $data Entry field data
     * @param string $section Schema section ('meta' or 'config')
     * @param array<string, mixed>|null $schemas Pre-loaded schemas or null to load
     * @return object{type: string, data: object, files: array<int, string>} Canonical meta/config entry
     */
    public static function entry( string $type, object|array $data, string $section, ?array $schemas = null ) : object
    {
        $data = self::defaults( $type, $data, $section, $schemas );

        return (object) [
            'type' => $type,
            'data' => $data,
            'files' => self::files( $data ),
        ];
    }


    /**
     * Validates canonical structured meta/config objects.
     *
     * Only accepts entries keyed by type in the canonical shape
     * {type, data, files}. The type key is the stable identity; structured
     * meta/config entries deliberately don't carry a separate ID. Legacy shapes
     * are handled exclusively by the data migration and are rejected at runtime.
     * Entries of types missing in the schema section are never rendered unsanitized:
     * new input is rejected while stored data drops them so publishing old versions works.
     *
     * @param array<mixed>|object|null $items Canonical meta/config entries
     * @param string $section Schema section ('meta' or 'config')
     * @param bool $strict TRUE to reject unknown entry types, FALSE to drop them
     * @return object Structured meta/config object
     */
    public static function structured( array|object|null $items, string $section, bool $strict = false ) : object
    {
        if( is_null( $items ) ) {
            throw new InvalidInputException( __( 'Invalid :section structure: expected an object keyed by type', ['section' => $section] ) );
        }

        $schemas = Schema::schemas( section: $section );

        $result = new \stdClass();
        $items = (array) $items;

        if( $items && array_is_list( $items ) ) {
            throw new InvalidInputException( __( 'Invalid :section structure: entries must be keyed by type', ['section' => $section] ) );
        }

        foreach( $items as $key => $value )
        {
            if( !is_array( $value ) && !is_object( $value ) ) {
                throw new InvalidInputException( __( 'Invalid :section entry ":key": entry must be an object', ['section' => $section, 'key' => $key] ) );
            }

            $value = (array) $value;
            $keys = array_keys( $value );
            sort( $keys );

            if( $keys !== ['data', 'files', 'type'] ) {
                throw new InvalidInputException( __( 'Invalid :section entry ":key": expected type, data and files', ['section' => $section, 'key' => $key] ) );
            }

            $entryType = $value['type'];

            if( !is_string( $key ) || $key === '' || $entryType !== $key ) {
                throw new InvalidInputException( __( 'Invalid :section entry ":key": key and type must match', ['section' => $section, 'key' => $key] ) );
            }

            if( !isset( $schemas[$entryType] ) )
            {
                if( $strict ) {
                    throw new InvalidInputException( __( 'Unknown :section type ":type"', ['section' => $section, 'type' => $entryType] ) );
                }

                continue;
            }

            if( !is_array( $value['data'] ) && !is_object( $value['data'] ) ) {
                throw new InvalidInputException( __( 'Invalid :section entry ":key": data must be an object', ['section' => $section, 'key' => $key] ) );
            }

            if( !is_array( $value['files'] ) || !array_is_list( $value['files'] )
                || array_filter( $value['files'], fn( $id ) => !is_string( $id ) )
            ) {
                throw new InvalidInputException( __( 'Invalid :section entry ":key": files must be a list of strings', ['section' => $section, 'key' => $key] ) );
            }

            $entry = self::entry( $entryType, $value['data'], $section, $schemas );

            if( $entry->files !== $value['files'] ) {
                throw new InvalidInputException( __( 'Invalid :section entry ":key": files must match data references', ['section' => $section, 'key' => $key] ) );
            }

            $result->{$entryType} = $entry;
        }

        return $result;
    }


    /**
     * Validates tenant settings and casts the values to the types of their fields.
     *
     * Unknown keys and invalid values are rejected, error messages never contain the values
     * because they can be secrets. NULL resets a setting, TRUE keeps the stored secret and
     * FALSE removes it.
     *
     * @param array<mixed> $values Values by configuration key
     * @return array<string, mixed> Validated values by configuration key
     * @throws InvalidInputException If a key or a value is invalid
     */
    public static function settings( array $values ) : array
    {
        $result = [];

        foreach( $values as $key => $value )
        {
            if( !is_string( $key ) || ( $field = Settings::field( $key ) ) === null ) {
                throw new InvalidInputException( __( 'Unknown setting ":key"', ['key' => mb_substr( (string) $key, 0, 100 )] ) );
            }

            $result[$key] = $value === null ? null : self::setting( $field, $value, $key );
        }

        return $result;
    }


    /**
     * Recursively collects the IDs of {id, type: "file"} references in a data tree.
     *
     * Lets non-browser writers (MCP/LLM, GraphQL) persist the same per-element "files"
     * list the admin editor stores, so readers resolving files from it (JSON:API, blog
     * list) work regardless of how the content was created.
     *
     * @param mixed $data Element data or a nested value
     * @return array<int, string> Deduped file IDs referenced in the data
     */
    public static function files( mixed $data ) : array
    {
        if( !is_array( $data ) && !is_object( $data ) ) {
            return [];
        }

        $data = (array) $data;

        if( ( $data['type'] ?? null ) === 'file' && is_string( $data['id'] ?? null ) && $data['id'] !== '' ) {
            return [$data['id']];
        }

        $ids = [];

        foreach( $data as $value ) {
            $ids = array_merge( $ids, self::files( $value ) );
        }

        return array_values( array_unique( $ids ) );
    }


    /**
     * Applies field defaults and generated collection identities and sanitizes HTML fields recursively.
     *
     * @param object $data Field data
     * @param array<string, mixed> $fields Field schemas
     * @return object Normalized field data
     */
    private static function fields( object $data, array $fields ) : object
    {
        foreach( $fields as $name => $field )
        {
            if( !is_array( $field ) ) {
                continue;
            }

            $type = $field['type'] ?? null;

            if( $type === 'hidden' && isset( $field['value'] ) && !isset( $data->{$name} ) ) {
                $data->{$name} = $field['value'];
            }

            // Views output HTML fields unescaped, so they are purified for all elements, not only "html"
            if( $type === 'html' && is_string( $data->{$name} ?? null ) ) {
                $data->{$name} = Utils::html( $data->{$name} );
            }

            if( $type !== 'items' || !is_array( $data->{$name} ?? null ) ) {
                continue;
            }

            $identity = $field['identity'] ?? null;
            $data->{$name} = array_values( array_map( function( mixed $item ) use ( $field, $identity ) {
                if( !is_array( $item ) && !is_object( $item ) ) {
                    return $item;
                }

                $item = (object) $item;

                if( is_string( $identity ) && $identity !== ''
                    && ( !is_string( $item->{$identity} ?? null ) || $item->{$identity} === '' )
                ) {
                    $item->{$identity} = Utils::uid();
                }

                return self::fields( $item, (array) ( $field['item'] ?? [] ) );
            }, $data->{$name} ) );
        }

        return $data;
    }


    /**
     * Validates the language code.
     *
     * @param string $code Language code like "de" or "zh-Hant"
     * @throws InvalidInputException If the language code is invalid
     */
    private static function lang( string $code ) : void
    {
        if( !Utils::isValidLang( $code ) ) {
            throw new InvalidInputException( __( 'Invalid language code ":lang"', ['lang' => mb_substr( $code, 0, 100 )] ) );
        }
    }


    /**
     * Returns the list if it contains two integers within the limits.
     *
     * @param mixed $value Value to validate, e.g. [30, 60]
     * @param int $min Minimum value of both integers
     * @param int $max Maximum value of both integers
     * @return array{int, int}|null List of two integers or NULL if invalid
     */
    private static function pair( mixed $value, int $min, int $max ) : ?array
    {
        [$a, $b] = is_array( $value ) && array_is_list( $value ) && count( $value ) === 2 ? $value : [null, null];

        return is_int( $a ) && is_int( $b ) && min( $a, $b ) >= $min && max( $a, $b ) <= $max ? [$a, $b] : null;
    }


    /**
     * Validates a setting value and casts it to the type of the field.
     *
     * @param array<string, mixed> $field Field definition with resolved options
     * @param mixed $value Value which isn't NULL
     * @param string $name Configuration key or path of the sub-field used in error messages
     * @return mixed Validated value
     * @throws InvalidInputException If the value is invalid
     */
    private static function setting( array $field, mixed $value, string $name ) : mixed
    {
        $invalid = fn( ?string $msg = null ) => new InvalidInputException( $msg ?? __( 'Invalid value of setting ":name"', ['name' => $name] ) );

        if( !empty( $field['required'] ) && ( $value === '' || $value === [] || ( $value === false && !empty( $field['secret'] ) ) ) ) {
            throw $invalid( __( 'Setting ":name" requires a value', ['name' => $name] ) );
        }

        if( !empty( $field['secret'] ) ) {
            return self::settingSecret( $field, $value ) ?? throw $invalid();
        }

        switch( $field['type'] ?? null )
        {
            case 'switch':
                return is_bool( $value ) ? $value : throw $invalid();

            case 'number':
            case 'slider':
                return self::settingNumber( $field, $value ) ?? throw $invalid();

            case 'select':
                return self::settingChoice( $field, $value ) ?? throw $invalid();

            case 'composite':
                return self::settingFields( (array) $field['fields'], $value, $name ) ?? throw $invalid();
        }

        return self::settingString( $field, $value ) ?? throw $invalid();
    }


    /**
     * Validates the value of a select setting against the options of the field.
     *
     * @param array<string, mixed> $field Field definition with resolved options
     * @param mixed $value Value to validate
     * @return string|int|float|bool|array<int, string|int|float|bool>|null Validated value or NULL if invalid
     */
    private static function settingChoice( array $field, mixed $value ) : string|int|float|bool|array|null
    {
        $options = array_map( fn( $option ) => is_array( $option ) ? $option['value'] ?? null : $option, (array) ( $field['options'] ?? [] ) );
        $valid = fn( $entry ) => is_scalar( $entry ) && in_array( $entry, $options, true );

        if( empty( $field['multiple'] ) ) {
            return $valid( $value ) ? $value : null;
        }

        $max = min( (int) ( $field['max'] ?? self::SETTING_ENTRIES ), self::SETTING_ENTRIES );

        if( !is_array( $value ) || !array_is_list( $value ) ) {
            return null;
        }

        $count = count( $value );

        if( $count > $max || $count < (int) ( $field['min'] ?? 0 ) || $count !== count( array_unique( $value, SORT_REGULAR ) )
            || array_filter( $value, fn( $entry ) => !$valid( $entry ) )
        ) {
            return null;
        }

        return $value;
    }


    /**
     * Validates the sub-fields of a composite setting.
     *
     * @param array<string, array<string, mixed>> $fields Sub-field definitions
     * @param mixed $value Object or associative array
     * @param string $name Configuration key used in error messages
     * @return array<string, mixed>|null Validated values without NULL values or NULL if the structure is invalid
     */
    private static function settingFields( array $fields, mixed $value, string $name ) : ?array
    {
        if( is_object( $value ) ) {
            $value = (array) $value;
        }

        if( !is_array( $value ) || $value && array_is_list( $value ) ) {
            return null;
        }

        if( array_diff_key( $value, $fields ) ) {
            throw new InvalidInputException( __( 'Unknown entries in setting ":name"', ['name' => $name] ) );
        }

        $result = [];

        foreach( $fields as $code => $field )
        {
            if( ( $value[$code] ?? null ) === null )
            {
                if( !empty( $field['required'] ) ) {
                    throw new InvalidInputException( __( 'Setting ":name" requires a value', ['name' => $name . '.' . $code] ) );
                }

                continue;
            }

            $result[$code] = self::setting( $field, $value[$code], $name . '.' . $code );
        }

        return $result;
    }


    /**
     * Returns the number if it's within the limits of the field and a multiple of its step.
     *
     * Like the number and slider fields of the admin panel, the step is 1 if none is defined,
     * so only whole numbers are valid by default.
     *
     * @param array<string, mixed> $field Field definition with "min", "max" and optional "step"
     * @param mixed $value Value to validate
     * @return int|float|null Number or NULL if invalid
     */
    private static function settingNumber( array $field, mixed $value ) : int|float|null
    {
        if( !is_int( $value ) && !is_float( $value ) && !( is_string( $value ) && is_numeric( $value ) ) ) {
            return null;
        }

        $value = +$value;

        if( !is_finite( $value ) || $value < $field['min'] || $value > $field['max'] ) {
            return null;
        }

        // tolerance for binary rounding errors of fractional steps like 0.1
        $steps = ( $value - $field['min'] ) / ( $field['step'] ?? 1 );

        return abs( $steps - round( $steps ) ) < 1e-9 ? $value : null;
    }


    /**
     * Returns the secret if it's a boolean or a string within the maximum length.
     *
     * Booleans and empty strings are handled when the secrets are stored.
     *
     * @param array<string, mixed> $field Field definition
     * @param mixed $value Value to validate
     * @return string|bool|null Secret or NULL if invalid
     */
    private static function settingSecret( array $field, mixed $value ) : string|bool|null
    {
        return is_bool( $value ) || is_string( $value ) && mb_strlen( $value ) <= (int) ( $field['max'] ?? Settings::MAX_SECRET ) ? $value : null;
    }


    /**
     * Returns the string if it's within the length limits and matches the pattern of the field.
     *
     * @param array<string, mixed> $field Field definition with optional "min", "max" and "pattern"
     * @param mixed $value Value to validate
     * @return string|null String or NULL if invalid
     */
    private static function settingString( array $field, mixed $value ) : ?string
    {
        if( !is_string( $value ) || mb_strlen( $value ) > (int) ( $field['max'] ?? self::SETTING_LENGTH ) ) {
            return null;
        }

        if( $value !== '' && ( mb_strlen( $value ) < (int) ( $field['min'] ?? 0 )
            || isset( $field['pattern'] ) && preg_match( '#' . str_replace( '#', '\#', $field['pattern'] ) . '#u', $value ) !== 1 )
        ) {
            return null;
        }

        return $value;
    }


    /**
     * Validates an element type and sanitizes the element data if passed
     *
     * @param string $type Element type to validate
     * @param object|array<string, mixed>|null $data Element data to sanitize
     * @param bool $strict TRUE to reject element types missing in the schemas
     * @return array<string, mixed>|null Sanitized data with defaults or NULL if no data was passed
     * @throws Exception If element type is unknown
     */
    public static function element( string $type, object|array|null $data = null, bool $strict = true ) : ?array
    {
        $schemas = Schema::schemas( section: 'content' );

        if( $strict && !isset( $schemas[$type] ) ) {
            throw new InvalidInputException( __( 'Unknown element type ":type"', ['type' => $type] ) );
        }

        if( $data === null ) {
            return null;
        }

        return (array) self::defaults( $type, $data, 'content', $schemas );
    }


    /**
     * Validates that publish_at is a valid future datetime
     *
     * @param string|null $at Datetime string
     * @throws Exception If datetime is invalid or in the past
     */
    public static function publishAt( ?string $at ): void
    {
        if( !$at ) {
            return;
        }

        try {
            $date = Carbon::parse( $at );
        } catch( \Exception $e ) {
            throw new InvalidInputException( __( 'Invalid publish date ":date"', ['date' => $at] ), 0, $e );
        }

        if( $date->isPast() ) {
            throw new InvalidInputException( __( 'Publish date must be in the future' ) );
        }
    }


    /**
     * Validates the texts of a field by language code.
     *
     * @param string $key Field name used in error messages
     * @param mixed $texts Texts by language code, NULL for languages using their fallback languages
     * @param int $max Maximum number of characters of each text
     * @throws InvalidInputException If a language code is invalid or a text isn't a string or too long
     */
    private static function texts( string $key, mixed $texts, int $max ) : void
    {
        // the numeric keys of lists and scalar values are no valid language codes
        foreach( (array) $texts as $lang => $text )
        {
            self::lang( (string) $lang );

            if( $text !== null && ( !is_string( $text ) || mb_strlen( $text ) > $max ) ) {
                throw new InvalidInputException( __( 'Invalid value for ":key", expected up to :max characters', ['key' => $key . '.' . $lang, 'max' => $max] ) );
            }
        }
    }
}
