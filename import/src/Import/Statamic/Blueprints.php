<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Statamic;

use Aimeos\Cms\Import\Tables;
use Illuminate\Database\Connection;


/**
 * Reads the field settings of the blueprints and fieldsets stored in the database of the Statamic Eloquent driver.
 *
 * @phpstan-type TextField array{type: string, breaks: bool, links: bool, escape: bool, smart: bool, antlers: bool, mode?: string}
 * @phpstan-type ArrayField array{labels: array<string, string>, headers: array{0: string, 1: string}}
 * @phpstan-type BlueprintFields array{containers: array<string, string>, texts: array<string, TextField>, grids: array<string, bool>, videos: array<string, bool>, links: array<string, bool>, across: array<string, bool>, lists: array<string, bool>, arrays: array<string, ArrayField>, images: array<int, string>}
 */
class Blueprints
{
    /** Settings of the fields of an empty or unknown blueprint */
    public const BLUEPRINT = ['containers' => [], 'texts' => [], 'grids' => [], 'videos' => [], 'links' => [], 'across' => [], 'lists' => [], 'arrays' => [], 'images' => []];

    /** Maximum depth of fieldsets imported or referenced by other fieldsets which are resolved */
    protected const FIELDSET_DEPTH = 5;

    /** Field types whose text and settings are used by the content conversion */
    protected const TEXT_TYPES = ['markdown', 'textarea', 'text', 'bard', 'code'];

    /** @var array<string, array{blueprints: array<string, BlueprintFields>, default: string|null}> Settings of the fields by blueprint handle and the default blueprint by collection */
    protected array $blueprints = [];
    /** @var array<string, array<mixed>>|null Fieldset data by handle, empty if the fieldsets aren't stored in the database */
    protected ?array $fieldsets = null;


    /**
     * @param Connection $db Connection to the Statamic database
     * @param Tables $tables Tables of the Statamic database
     */
    public function __construct( protected Connection $db, protected Tables $tables )
    {
    }


    /**
     * Returns the settings of the fields in the blueprint of the entry.
     *
     * Entries without blueprint or with an unknown one use the default blueprint of their collection like
     * Statamic, which is the first blueprint not hidden in the order of the blueprints.
     *
     * The settings contain the asset containers of the asset fields ("containers"), the types and Markdown
     * settings of the text fields ("texts"), the Grid, Video, Link and List fields ("grids", "videos", "links",
     * "lists"), if Link and Bard fields select entries across sites ("across"), the labels and column headers of
     * the Array fields ("arrays") by field key like "set.field" or "field" and the handles of the asset fields
     * with a single asset at the top level of the blueprint in the order of the blueprint ("images").
     *
     * Fields in Replicator and Bard sets are available by "set.field" and by their handle, the first field of a
     * handle is used then. Markdown fields convert single line breaks to line breaks (automatic_line_breaks) and
     * don't link URLs (automatic_links), escape HTML (escape_markup) or use smart punctuation (smartypants) by
     * default, Text and Textarea fields contain plain text.
     *
     * @param object $entry Statamic entry
     * @param array<string, mixed>|null $data Decoded entry data, decoded from the entry if not passed
     * @return BlueprintFields
     */
    public function get( object $entry, ?array $data = null ): array
    {
        ['blueprints' => $blueprints, 'default' => $default] = $this->load( (string) ( $entry->collection ?? '' ) );

        // the blueprint is stored in the data of entries saved by older versions of the Eloquent driver
        $handle = $entry->blueprint ?? null;
        $handle = is_string( $handle ) && $handle !== '' ? $handle : ( ( $data ?? Reader::decode( $entry->data ?? null ) )['blueprint'] ?? null );

        return is_string( $handle ) && isset( $blueprints[$handle] ) ? $blueprints[$handle]
            : ( $default !== null ? $blueprints[$default] : static::BLUEPRINT );
    }


    /**
     * Tests if the blueprints of the collection are stored in the database.
     *
     * The Eloquent driver stores the blueprints in files by default, the field settings are unknown then.
     *
     * @param string $collection Collection handle
     */
    public function has( string $collection ): bool
    {
        return $this->load( $collection )['blueprints'] !== [];
    }


    /**
     * Returns the blueprints of the collection stored in the database and the handle of the default blueprint.
     *
     * @param string $collection Collection handle
     * @return array{blueprints: array<string, BlueprintFields>, default: string|null} Parsed blueprints by handle and handle of the default blueprint
     */
    protected function load( string $collection ): array
    {
        if( isset( $this->blueprints[$collection] ) ) {
            return $this->blueprints[$collection];
        }

        $blueprints = $order = $visible = [];

        if( $this->tables->has( 'blueprints' ) )
        {
            $rows = $this->db->table( 'blueprints' )->where( 'namespace', 'collections.' . $collection )->orderBy( 'id' )->get( ['handle', 'data'] );

            foreach( $rows as $idx => $row )
            {
                $data = Reader::decode( $row->data );
                $handle = (string) $row->handle;

                $blueprints[$handle] = $this->parse( $data );
                // blueprints without order are sorted after the ordered ones in the order they were created
                $order[$handle] = [is_numeric( $data['order'] ?? null ) ? 0 : 1, is_numeric( $data['order'] ?? null ) ? (float) $data['order'] : 0, $idx];
                $visible[$handle] = empty( $data['hide'] );
            }
        }

        uksort( $order, fn( $a, $b ) => $order[$a] <=> $order[$b] );
        $handles = array_keys( $order );
        $default = array_values( array_filter( $handles, fn( $handle ) => $visible[$handle] ) )[0] ?? $handles[0] ?? null;

        return $this->blueprints[$collection] = ['blueprints' => $blueprints, 'default' => $default];
    }


    /**
     * Returns the settings of the fields in the blueprint data, also of the fields in sets and imported fieldsets.
     *
     * Fields in sets are available by "set.field" and by their handle if no other field uses the handle, the
     * first field of a handle is used then. Fields in Grid or Group rows don't change the settings of the fields
     * outside of the rows using the same key.
     *
     * @param array<mixed> $data Blueprint data
     * @return BlueprintFields
     */
    protected function parse( array $data ): array
    {
        $result = static::BLUEPRINT;
        $fields = $this->fields( $data );

        $claimed = [];

        // the keys of the fields are used before the keys of the fields in Grid or Group rows and both before the
        // handles of the fields in sets, keys used by the fields of a previous pass aren't changed by later ones
        foreach( [[false, false], [false, true], [true, null]] as [$plain, $rows] )
        {
            $keys = [];

            foreach( $fields as ['key' => $key, 'handle' => $handle, 'set' => $set, 'row' => $row, 'field' => $field] )
            {
                if( $plain ? $set === null : $row !== $rows ) {
                    continue;
                }

                if( isset( $claimed[$key = $plain ? $handle : $key] ) ) {
                    continue;
                }

                $keys[$key] = true;
                $type = $field['type'] ?? null;

                if( $type === 'assets' && is_string( $container = $field['container'] ?? null ) && $container !== '' ) {
                    $result['containers'][$key] ??= $container;
                }

                if( in_array( $type, static::TEXT_TYPES, true ) )
                {
                    $result['texts'][$key] ??= [
                        'type' => (string) $type,
                        'breaks' => (bool) ( $field['automatic_line_breaks'] ?? true ),
                        'links' => (bool) ( $field['automatic_links'] ?? false ),
                        'escape' => (bool) ( $field['escape_markup'] ?? false ),
                        'smart' => (bool) ( $field['smartypants'] ?? false ),
                        'antlers' => (bool) ( $field['antlers'] ?? false ),
                    ] + ( $type === 'code' ? ['mode' => is_string( $field['mode'] ?? null ) ? $field['mode'] : 'htmlmixed'] : [] );
                }

                if( $type === 'grid' ) {
                    $result['grids'][$key] = true;
                }

                if( $type === 'video' ) {
                    $result['videos'][$key] = true;
                }

                if( $type === 'link' ) {
                    $result['links'][$key] = true;
                }

                // Link and Bard fields selecting entries across sites don't link to the entries of the current site,
                // all are stored so fields in sets don't use the setting of other fields with the same handle
                if( in_array( $type, ['link', 'bard'], true ) ) {
                    $result['across'][$key] ??= !empty( $field['select_across_sites'] );
                }

                if( $type === 'list' ) {
                    $result['lists'][$key] = true;
                }

                if( $type === 'array' ) {
                    $result['arrays'][$key] ??= $this->arrayField( $field );
                }

                if( !$plain && !$row && $set === null && $type === 'assets' && (int) ( $field['max_files'] ?? 0 ) === 1 ) {
                    $result['images'][] = $handle;
                }
            }

            $claimed += $keys;
        }

        return $result;
    }


    /**
     * Returns the labels of the keys and the column headers of an Array field.
     *
     * The keys are configured like {"street": "Street"} or like [{"key": "street", "value": "Street"}] and
     * the headers of the key and value columns are only shown in the dynamic mode.
     *
     * @param array<mixed> $field Array field settings
     * @return ArrayField Labels by key and headers of the key and value columns, empty if not set
     */
    protected function arrayField( array $field ): array
    {
        $labels = [];

        foreach( (array) ( $field['keys'] ?? [] ) as $key => $label )
        {
            [$key, $label] = is_array( $label ) ? [$label['key'] ?? null, $label['value'] ?? null] : [$key, $label];

            if( is_scalar( $key ) && is_scalar( $label ) && ( $label = trim( (string) $label ) ) !== '' ) {
                $labels[(string) $key] = $label;
            }
        }

        $header = fn( string $name ) => ( $field['mode'] ?? 'dynamic' ) === 'dynamic' && is_scalar( $field[$name] ?? null ) ? trim( (string) $field[$name] ) : '';

        return ['labels' => $labels, 'headers' => [$header( 'key_header' ), $header( 'value_header' )]];
    }


    /**
     * Returns the fields in the blueprint or fieldset data including the fields of their sets and imported fieldsets.
     *
     * Fieldsets are imported like {"import": "seo", "prefix": "seo_"} and fields reference the fields of fieldsets
     * like {"handle": "body", "field": "common.body", "config": {...}} with optional settings overwriting the ones
     * of the fieldset field.
     *
     * @param array<mixed> $data Blueprint or fieldset data or a part of it
     * @param string|null $set Handle of the Replicator or Bard set containing the fields
     * @param string $prefix Prefix of the handles of the fields from imported fieldsets
     * @param int $depth Number of fieldsets imported or referenced before
     * @return array<int, array{key: string, handle: string, set: string|null, row: bool, field: array<mixed>}> Fields in the order of the blueprint
     */
    protected function fields( array $data, ?string $set = null, string $prefix = '', int $depth = 0 ): array
    {
        $fields = [];

        foreach( $data as $value )
        {
            if( !is_array( $value ) ) {
                continue;
            }

            if( is_string( $handle = $value['handle'] ?? null ) && isset( $value['field'] ) )
            {
                if( ( $field = $this->fieldConfig( $value, $depth ) ) !== null ) {
                    array_push( $fields, ...$this->field( $prefix . $handle, $field, $set, $depth ) );
                }
                continue;
            }

            if( is_string( $import = $value['import'] ?? null ) )
            {
                if( $depth < static::FIELDSET_DEPTH && ( $fieldset = $this->fieldsets()[$import] ?? null ) ) {
                    array_push( $fields, ...$this->fields( $fieldset, $set, $prefix . ( is_string( $value['prefix'] ?? null ) ? $value['prefix'] : '' ), $depth + 1 ) );
                }
                continue;
            }

            array_push( $fields, ...$this->fields( $value, $set, $prefix, $depth ) );
        }

        return $fields;
    }


    /**
     * Returns the field and the fields of its Replicator or Bard sets and of its Grid or Group rows.
     *
     * @param string $handle Field handle
     * @param array<mixed> $field Field settings
     * @param string|null $set Handle of the set containing the field
     * @param int $depth Number of fieldsets imported or referenced before
     * @return array<int, array{key: string, handle: string, set: string|null, row: bool, field: array<mixed>}> Field and its nested fields
     */
    protected function field( string $handle, array $field, ?string $set, int $depth ): array
    {
        $fields = [['key' => $set !== null ? $set . '.' . $handle : $handle, 'handle' => $handle, 'set' => $set, 'row' => false, 'field' => $field]];
        $type = $field['type'] ?? null;

        if( in_array( $type, ['replicator', 'bard'], true ) && is_array( $field['sets'] ?? null ) )
        {
            foreach( $this->sets( $field['sets'] ) as $name => $setFields ) {
                array_push( $fields, ...$this->fields( $setFields, (string) $name, '', $depth ) );
            }
        }
        elseif( in_array( $type, ['grid', 'group'], true ) && is_array( $field['fields'] ?? null ) )
        {
            // fields in rows use the same keys as the fields outside, which are preferred
            foreach( $this->fields( $field['fields'], $set, '', $depth ) as $row ) {
                $fields[] = ['row' => true] + $row;
            }
        }

        return $fields;
    }


    /**
     * Returns the settings of the field, of fields referencing fieldset fields merged with their own settings.
     *
     * @param array<mixed> $value Field like {"handle": "body", "field": {...}} or {"handle": "body", "field": "common.body", "config": {...}}
     * @param int $depth Number of fieldsets imported or referenced before
     * @return array<mixed>|null Field settings or NULL if the referenced field is unknown
     */
    protected function fieldConfig( array $value, int $depth ): ?array
    {
        $field = $value['field'] ?? null;

        if( is_array( $field ) ) {
            return $field;
        }

        if( !is_string( $field ) || ( $pos = strrpos( $field, '.' ) ) === false || $depth >= static::FIELDSET_DEPTH ) {
            return null;
        }

        if( ( $config = $this->fieldsetField( substr( $field, 0, $pos ), substr( $field, $pos + 1 ), $depth + 1 ) ) === null ) {
            return null;
        }

        return array_replace( $config, is_array( $value['config'] ?? null ) ? $value['config'] : [] );
    }


    /**
     * Returns the settings of the field in the fieldset, also of fields imported from other fieldsets.
     *
     * @param string $fieldset Fieldset handle
     * @param string $handle Field handle including the prefix of an imported fieldset
     * @param int $depth Number of fieldsets imported or referenced before
     * @return array<mixed>|null Field settings or NULL if the field is unknown
     */
    protected function fieldsetField( string $fieldset, string $handle, int $depth ): ?array
    {
        foreach( (array) ( $this->fieldsets()[$fieldset]['fields'] ?? [] ) as $value )
        {
            if( !is_array( $value ) ) {
                continue;
            }

            if( ( $value['handle'] ?? null ) === $handle && isset( $value['field'] ) ) {
                return $this->fieldConfig( $value, $depth );
            }

            $prefix = is_string( $value['prefix'] ?? null ) ? $value['prefix'] : '';

            if( is_string( $import = $value['import'] ?? null ) && $depth < static::FIELDSET_DEPTH && str_starts_with( $handle, $prefix )
                && ( $field = $this->fieldsetField( $import, substr( $handle, strlen( $prefix ) ), $depth + 1 ) ) !== null )
            {
                return $field;
            }
        }

        return null;
    }


    /**
     * Returns the data of the fieldsets stored in the database.
     *
     * @return array<string, array<mixed>> Fieldset data by handle
     */
    protected function fieldsets(): array
    {
        if( $this->fieldsets === null )
        {
            $fieldsets = [];

            if( $this->tables->has( 'fieldsets' ) )
            {
                foreach( $this->db->table( 'fieldsets' )->get( ['handle', 'data'] ) as $row ) {
                    $fieldsets[(string) $row->handle] = Reader::decode( $row->data );
                }
            }

            $this->fieldsets = $fieldsets;
        }

        return $this->fieldsets;
    }


    /**
     * Returns the fields of the Replicator or Bard sets, also of the sets in set groups.
     *
     * @param array<mixed> $sets Sets by handle like {"quote": {"fields": [...]}} or set groups like {"main": {"sets": {...}}}
     * @return array<int|string, array<mixed>> Fields by set handle
     */
    protected function sets( array $sets ): array
    {
        $result = [];

        foreach( $sets as $name => $value )
        {
            if( is_array( $value['sets'] ?? null ) ) {
                $result += $this->sets( $value['sets'] );
            } elseif( is_array( $value['fields'] ?? null ) ) {
                $result[$name] ??= $value['fields'];
            }
        }

        return $result;
    }
}
