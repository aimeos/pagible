<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Illuminate\Database\Connection;
use Illuminate\Support\Collection;


/**
 * Reads the custom blocks and the blocks of the Bean module of a Drupal 7 database in the format of Drupal 8+.
 */
class V7Blocks
{
    /** Prefix of the UUIDs of the custom blocks followed by the block ID */
    public const BLOCK_UUID = 'd7-block-';
    /** Prefix of the UUIDs of the blocks of the Bean module followed by the bean delta */
    public const BEAN_UUID = 'd7-bean-';

    /** @var int|null Offset added to the IDs of the blocks of the Bean module to avoid collisions with custom blocks */
    protected ?int $offset = null;


    /**
     * @param Connection $db Connection to the Drupal database
     * @param V7Db $d7 Tables, variables, locales and records of the Drupal 7 database
     * @param \Closure(array<int|string, string>, array<int|string, string|null>): array<int|string, string> $texts Converts the texts with their text formats of Drupal 7 fields to the format of Drupal 8 at once
     */
    public function __construct( protected Connection $db, protected V7Db $d7, protected \Closure $texts )
    {
    }


    /**
     * Adds the configuration of the custom block body field.
     *
     * @param array<string, array<string, mixed>> $configs Configuration in the format of Drupal 8 by name
     * @return array<string, array<string, mixed>> Configuration including the custom block body field
     */
    public function configs( array $configs ): array
    {
        $configs['field.storage.block_content.body'] = ['type' => 'text_with_summary', 'settings' => []];
        $configs['field.field.block_content.block-custom.body'] = ['label' => 'Body', 'settings' => []];
        $configs['core.entity_view_display.block_content.block-custom.default'] = ['content' => ['body' => ['weight' => 0, 'label' => 'hidden']]];

        return $configs;
    }


    /**
     * Returns the body field rows of the custom blocks.
     *
     * @param array<int, int> $ids Block IDs
     * @return Collection<int, \stdClass>
     */
    public function bodies( array $ids ): Collection
    {
        if( !$this->d7->exists( 'block_custom' ) ) {
            return Collection::make();
        }

        $rows = $this->db->table( 'block_custom' )->whereIn( 'bid', $ids )->get();
        // block bodies localized by the i18n_block module
        $locales = $this->d7->locales( 'blocks', $rows->map( fn( $row ) => 'block:' . $row->bid . ':body' )->values()->all() );
        $list = $texts = $formats = [];

        foreach( $rows as $row )
        {
            $bodies = [$this->d7->langcode() => (string) $row->body] + ( $locales['block:' . $row->bid . ':body'] ?? [] );

            foreach( $bodies as $langcode => $body )
            {
                $texts[] = $body;
                $formats[] = (string) $row->format;
                $list[] = $this->d7->record( [
                    'entity_id' => (int) $row->bid,
                    'revision_id' => (int) $row->bid,
                    'bundle' => 'block-custom',
                    'deleted' => 0,
                    'langcode' => (string) $langcode,
                    'delta' => 0,
                    'body_value' => '',
                    'body_summary' => '',
                    'body_format' => (string) $row->format,
                ] );
            }
        }

        // the files of the file tags in all texts are fetched at once
        $converted = ( $this->texts )( $texts, $formats );

        foreach( $list as $idx => $record ) {
            $record->body_value = (string) ( $converted[$idx] ?? '' );
        }

        return Collection::make( $list );
    }

    /**
     * Returns the offset added to the IDs of the blocks of the Bean module, i.e. the highest custom block ID.
     */
    public function offset(): int
    {
        return $this->offset ??= $this->d7->exists( 'block_custom' ) ? (int) $this->db->table( 'block_custom' )->max( 'bid' ) : 0;
    }

    /**
     * Returns the Drupal 8 block plugin ID of the Drupal 7 block.
     *
     * @param string $module Module providing the block, e.g. "block" for custom blocks
     * @param string $delta Block ID within the module
     */
    public static function plugin( string $module, string $delta ): string
    {
        $key = $module . ':' . $delta;

        return match( true ) {
            $module === 'block' => 'block_content:' . self::BLOCK_UUID . $delta,
            $module === 'bean' => 'block_content:' . self::BEAN_UUID . $delta,
            $key === 'system:main' => 'system_main_block',
            $key === 'system:help' => 'help_block',
            $key === 'system:powered-by' => 'system_powered_by_block',
            $key === 'locale:language' => 'language_block:language_interface',
            $module === 'menu' || in_array( $key, ['system:main-menu', 'system:user-menu', 'system:navigation', 'system:management'], true ) => 'system_menu_block:' . $delta,
            default => $key,
        };
    }

    /**
     * Returns the custom blocks and the blocks of the Bean module in the format of the block_content and block_content_field_data tables.
     *
     * The IDs of the beans are added to the highest custom block ID and their types are the block types.
     *
     * @param string $column "id" or "uuid"
     * @param array<int, int|string> $values Block IDs or UUIDs, empty for all blocks
     * @return Collection<int, \stdClass>
     */
    public function rows( string $column, array $values ): Collection
    {
        $list = Collection::make();

        if( $this->d7->exists( 'block_custom' ) )
        {
            $ids = array_map( intval( ... ), $column === 'uuid' ? $this->suffixes( $values, self::BLOCK_UUID ) : $values );

            $list = $this->db->table( 'block_custom' )->when( $values, fn( $query ) => $query->whereIn( 'bid', $ids ) )->orderBy( 'bid' )->get()
                ->map( fn( $row ) => $this->d7->record( [
                    'id' => (int) $row->bid,
                    'uuid' => self::BLOCK_UUID . $row->bid,
                    'type' => 'block-custom',
                    'langcode' => $this->d7->langcode(),
                    'info' => (string) $row->info,
                    'status' => 1,
                    'default_langcode' => 1,
                ] ) );
        }

        if( !$this->d7->exists( 'bean' ) ) {
            return $list;
        }

        $offset = $this->offset();
        $query = $this->db->table( 'bean' )->orderBy( 'bid' );

        if( $values && $column === 'uuid' ) {
            $query->whereIn( 'delta', $this->suffixes( $values, self::BEAN_UUID ) );
        } elseif( $values ) {
            $query->whereIn( 'bid', array_map( fn( $id ) => (int) $id - $offset, $values ) );
        }

        return $list->merge( $query->get()->map( fn( $row ) => $this->d7->record( [
            'id' => (int) $row->bid + $offset,
            'uuid' => self::BEAN_UUID . $row->delta,
            'type' => (string) $row->type,
            'langcode' => $this->d7->langcode(),
            'info' => (string) $row->label,
            'status' => 1,
            'default_langcode' => 1,
            'changed' => (int) ( $row->changed ?? 0 ),
        ] ) ) )->values();
    }

    /**
     * Returns the parts after the prefix of the UUIDs having the prefix.
     *
     * @param array<int, int|string> $uuids Block UUIDs
     * @param string $prefix BLOCK_UUID or BEAN_UUID
     * @return array<int, string> Block IDs or bean deltas
     */
    protected function suffixes( array $uuids, string $prefix ): array
    {
        $list = [];

        foreach( $uuids as $uuid )
        {
            if( str_starts_with( (string) $uuid, $prefix ) ) {
                $list[] = substr( (string) $uuid, strlen( $prefix ) );
            }
        }

        return $list;
    }
}
