<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;


/**
 * Returns the configuration, the field storages and the tables of the Drupal database.
 *
 * The configuration is read once and the overrides of the translations and of the imported
 * Domain Access domain are applied when a configuration is returned.
 */
class Schema
{
    /** Types of the fields containing formatted texts */
    public const TEXT_TYPES = ['text', 'text_long', 'text_with_summary'];
    /** Maximum nesting level of paragraphs and blocks, deeper fields are skipped to stop circular references */
    public const MAX_DEPTH = 10;

    /** @var array<string, array{type: string, settings?: array<string, mixed>}> Field storages of Drupal's standard profile used without config table */
    protected array $storages = [
        'node.body' => ['type' => 'text_with_summary'],
        'node.field_image' => ['type' => 'image'],
        'node.field_tags' => ['type' => 'entity_reference', 'settings' => ['target_type' => 'taxonomy_term']],
        'block_content.body' => ['type' => 'text_with_summary'],
    ];
    /** @var array<string, array<int, string>> Field names by entity type and bundle */
    protected array $fields = [];
    /** @var array<string, array<string, array<string, mixed>|null>> Configurations with the overrides applied by language code and name */
    protected array $resolved = [];


    /**
     * Initializes the object.
     *
     * @param Reader $reader Reader for the Drupal database
     * @param string $domain Machine name of the imported Domain Access domain whose configuration overrides are used or empty string for none
     */
    public function __construct( protected Reader $reader, protected string $domain = '' )
    {
    }


    /**
     * Returns the Drupal configuration of the given name.
     *
     * The overrides of the Domain Config module for the imported Domain Access domain are applied
     * after the translations, e.g. the front page or the theme of the domain. The overrides are
     * only applied once per name and language.
     *
     * @param string $name Configuration name, e.g. "media.type.image"
     * @param string $langcode Drupal language code to use the translated configuration or empty string for none
     * @return array<string, mixed>|null Configuration or NULL if not available
     */
    public function config( string $name, string $langcode = '' ): ?array
    {
        if( isset( $this->resolved[$langcode] ) && array_key_exists( $name, $this->resolved[$langcode] ) ) {
            return $this->resolved[$langcode][$name];
        }

        if( ( $config = $this->configs()[$name] ?? null ) === null ) {
            return $this->resolved[$langcode][$name] = null;
        }

        $domain = $this->domain;
        $names = [
            $langcode !== '' ? "language.{$langcode}:{$name}" : '',
            $domain !== '' ? "domain.config.{$domain}.{$name}" : '',
            $domain !== '' && $langcode !== '' ? "domain.config.{$domain}.{$langcode}.{$name}" : '',
        ];

        foreach( array_filter( $names ) as $key )
        {
            if( ( $override = $this->configs()[$key] ?? null ) !== null ) {
                $config = array_replace_recursive( $config, $override );
            }
        }

        return $this->resolved[$langcode][$name] = $config;
    }


    /**
     * Returns the Drupal configuration from the config table keyed by name.
     *
     * Only the configuration used by the importer is loaded. Translations are keyed
     * by collection and name, e.g. "language.de:field.field.node.page.field_date".
     *
     * @return array<string, array<string, mixed>>
     */
    public function configs(): array
    {
        return $this->reader->configs();
    }


    /**
     * Returns the fields of the entity bundle in the order of the default view display.
     *
     * @param string $entityType Entity type ID, e.g. "node"
     * @param string $bundle Bundle name, e.g. "article"
     * @return array<int, string> Field names
     */
    public function displayFields( string $entityType, string $bundle ): array
    {
        if( $display = $this->config( "core.entity_view_display.{$entityType}.{$bundle}.default" ) )
        {
            $content = (array) ( $display['content'] ?? [] );
            uasort( $content, fn( $a, $b ) => ( ( (array) $a )['weight'] ?? 0 ) <=> ( ( (array) $b )['weight'] ?? 0 ) );

            return array_values( array_filter( array_map( 'strval', array_keys( $content ) ), fn( $field ) => $this->storage( $entityType, $field ) !== null ) );
        }

        if( $fields = $this->entityFields( $entityType, $bundle ) ) {
            return $fields;
        }

        return match( $entityType ) {
            'node' => ['field_image', 'body'],
            'block_content' => ['body'],
            default => [],
        };
    }


    /**
     * Returns the configurable fields of the entity bundle.
     *
     * @param string $entityType Entity type ID, e.g. "node"
     * @param string $bundle Bundle name, e.g. "article"
     * @return array<int, string> Field names
     */
    public function entityFields( string $entityType, string $bundle ): array
    {
        $prefix = "field.field.{$entityType}.{$bundle}.";

        return $this->fields[$prefix] ??= array_values( array_map(
            fn( $name ) => substr( $name, strlen( $prefix ) ),
            array_filter( array_keys( $this->configs() ), fn( $name ) => str_starts_with( $name, $prefix ) )
        ) );
    }


    /**
     * Returns the name of the dedicated table of a configurable Drupal field.
     *
     * Like DefaultTableMapping::generateFieldTableName(), names longer than 48 characters
     * use the first 10 characters of the SHA-256 hash of the field storage UUID instead.
     *
     * @param string $entityType Entity type ID, e.g. "media"
     * @param string $field Field name, e.g. "field_media_image"
     * @param bool $revision TRUE for the revision table
     */
    public function fieldTable( string $entityType, string $field, bool $revision = false ): string
    {
        return Reader::table( $entityType, $field, $revision, (string) ( $this->config( "field.storage.{$entityType}.{$field}" )['uuid'] ?? '' ) );
    }


    /**
     * Tests if the table of the Drupal database contains the column.
     */
    public function hasColumn( string $table, string $column ): bool
    {
        return $this->hasTable( $table ) && $this->reader->hasColumn( $table, $column );
    }
    /**
     * Tests if the Drupal database contains the table.
     */
    public function hasTable( string $table ): bool
    {
        return $this->reader->has( $table );
    }


    /**
     * Returns the field storages of the Drupal configuration or of Drupal's standard profile without configuration.
     *
     * @return array<string, array{type: string, settings?: array<string, mixed>}> Field storages by entity type and field name, e.g. "node.body"
     */
    public function fieldStorages(): array
    {
        $storages = $this->storages;

        foreach( $this->configs() as $name => $config )
        {
            if( preg_match( '/^field\.storage\.([^.]+\.[^.]+)$/', $name, $m ) ) {
                $storages[$m[1]] = ['type' => (string) ( $config['type'] ?? '' ), 'settings' => (array) ( $config['settings'] ?? [] )];
            }
        }

        return $storages;
    }


    /**
     * Returns the type and settings of the field storage.
     *
     * @param string $entityType Entity type ID, e.g. "node"
     * @param string $field Field name, e.g. "body"
     * Without configuration, the fields of Drupal's standard profile are used.
     *
     * @return array{type: string, settings?: array<string, mixed>}|null Field storage or NULL if not a configurable field
     */
    public function storage( string $entityType, string $field ): ?array
    {
        if( $config = $this->config( "field.storage.{$entityType}.{$field}" ) ) {
            return ['type' => (string) ( $config['type'] ?? '' ), 'settings' => (array) ( $config['settings'] ?? [] )];
        }

        return $this->storages["{$entityType}.{$field}"] ?? null;
    }
}
