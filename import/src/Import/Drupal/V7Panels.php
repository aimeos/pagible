<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Aimeos\Cms\Import\Database;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;


/**
 * Reads the Panelizer displays and the custom content panes of the Panels module of a Drupal 7 database in the format of Drupal 8+.
 */
class V7Panels
{
    /** @var array<string, array<string, mixed>> Configuration in the format of Drupal 8 by name */
    protected array $configs = [];
    /** @var array<int, array<string, mixed>> Layout Builder sections of the default Panels displays by display ID and bundle */
    protected array $sections = [];
    /** @var array<int, bool> IDs of the default Panels displays shared by the nodes */
    protected array $defaults = [];
    /** @var array<int, Collection<int, \stdClass>> Shown panes of the Panels displays of the current nodes by display ID */
    protected array $panes = [];
    /** @var array<string, array<int|string, mixed>|null> Settings of the reusable custom content panes by name, NULL if they aren't stored in the database */
    protected array $customs = [];
    /** @var array<int, string> Panelizer view modes used for the node pages in the order of preference */
    protected array $viewModes = ['page_manager', 'full', 'default'];


    /**
     * @param Connection $db Connection to the Drupal database
     * @param V7Db $d7 Tables, variables, locales and records of the Drupal 7 database
     * @param \Closure(array<int|string, string>, array<int|string, string|null>): array<int|string, string> $texts Converts the texts with their text formats of Drupal 7 fields to the format of Drupal 8 at once
     * @param \Closure(string, string): void $warnOnce Shows the warning of the key only once
     */
    public function __construct( protected Connection $db, protected V7Db $d7, protected \Closure $texts, protected \Closure $warnOnce )
    {
    }


    /**
     * Adds the Panelizer displays to the configuration.
     *
     * @param array<string, array<string, mixed>> $configs Configuration in the format of Drupal 8 by name
     * @return array<string, array<string, mixed>> Configuration including the displays
     */
    public function configs( array $configs ): array
    {
        $this->configs = $configs;
        $this->displays();

        return $this->configs;
    }


    /**
     * Returns the Panelizer view modes used for the node pages in the order of preference.
     *
     * @return array<int, string>
     */
    public function modes(): array
    {
        return $this->viewModes;
    }

    /**
     * Returns the custom content panes of the Panels module as body field rows of custom block revisions.
     *
     * The content of reusable custom content panes is stored by the CTools module, those defined
     * in code only are skipped with a warning.
     *
     * @param array<int, int> $pids Pane IDs
     * @return Collection<int, \stdClass>
     */
    public function panes( array $pids ): Collection
    {
        if( !$this->d7->exists( 'panels_pane' ) ) {
            return Collection::make();
        }

        $rows = Database::chunked( $pids, fn( $chunk ) => $this->db->table( 'panels_pane' )->whereIn( 'pid', $chunk )->where( 'type', 'custom' )->get() );
        $this->reusable( $rows );

        $list = $rows->map( function( $row ) {
            $name = (string) $row->subtype;

            if( !$this->stored( $name ) ) {
                return null;
            }

            $config = $name !== 'custom' ? ( $this->customs[$name] ?? [] ) : Database::unserializeArray( $row->configuration );
            $title = trim( (string) ( $config['title'] ?? '' ) );

            return $this->d7->record( [
                'entity_id' => (int) $row->pid,
                'revision_id' => (int) $row->pid,
                'bundle' => 'block-custom',
                'deleted' => 0,
                'langcode' => Languages::UNDEFINED,
                'delta' => 0,
                'body_value' => ( $title !== '' ? '<h2>' . e( $title ) . '</h2>' : '' ) . (string) ( $config['body'] ?? '' ),
                'body_summary' => '',
                'body_format' => (string) ( $config['format'] ?? '' ),
            ] );
        } )->filter()->values();

        // the files of the file tags in all texts are fetched at once
        $converted = ( $this->texts )( $list->pluck( 'body_value' )->all(), $list->pluck( 'body_format' )->all() );

        foreach( $list as $idx => $record ) {
            $record->body_value = (string) ( $converted[$idx] ?? '' );
        }

        return $list;
    }

    /**
     * Fetches the settings of the reusable custom content panes of the CTools module not fetched yet.
     *
     * @param Collection<int, \stdClass> $panes Panes of the Panels module, only the reusable custom content panes are used
     */
    protected function reusable( Collection $panes ): void
    {
        $this->fetchCustoms( $panes->where( 'type', 'custom' )->pluck( 'subtype' )->map( strval( ... ) )->unique()->diff( ['custom'] )->all() );
    }


    /**
     * Fetches the settings of the reusable custom contents of the CTools module by name if they aren't fetched yet.
     *
     * @param array<int|string, string> $names Names of the reusable custom contents
     */
    protected function fetchCustoms( array $names ): void
    {
        $names = array_values( array_filter( $names, fn( $name ) => !array_key_exists( $name, $this->customs ) ) );

        if( !$names ) {
            return;
        }

        $settings = $this->d7->exists( 'ctools_custom_content' )
            ? Database::chunked( $names, fn( $chunk ) => $this->db->table( 'ctools_custom_content' )->whereIn( 'name', $chunk )->get( ['name', 'settings'] ) )->pluck( 'settings', 'name' )
            : Collection::make();

        foreach( $names as $name ) {
            $this->customs[$name] = $settings->has( $name ) ? Database::unserializeArray( $settings->get( $name ) ) : null;
        }
    }


    /**
     * Tests if the content of the custom content pane is stored in the database and warns once if not.
     *
     * The content of own custom content panes is stored in the pane, the one of reusable custom content panes
     * by the CTools module, those defined in code only are skipped. The settings of reusable custom content panes
     * not fetched by reusable() before are fetched now.
     *
     * @param string $name Subtype of the custom content pane, "custom" or the name of the reusable custom content
     */
    protected function stored( string $name ): bool
    {
        if( $name === 'custom' ) {
            return true;
        }

        $this->fetchCustoms( [$name] );

        if( isset( $this->customs[$name] ) ) {
            return true;
        }

        ( $this->warnOnce )( 'pane:custom:' . $name, "  Skipped reusable custom content pane \"{$name}\", its content isn't stored in the database" );
        return false;
    }

    /**
     * Fetches the shown panes of the Panels displays at once and replaces the previously fetched ones.
     *
     * @param array<int, int> $dids Panels display IDs
     */
    public function prefetch( array $dids ): void
    {
        $dids = array_values( array_unique( $dids ) );
        $panes = Database::chunked( $dids, fn( $chunk ) => $this->shownPanes( $chunk ) );
        // the settings of the reusable custom content panes of all displays are fetched at once
        $this->reusable( $panes );
        $panes = $panes->groupBy( fn( $pane ) => (int) $pane->did );

        $this->panes = [];

        foreach( $dids as $did ) {
            $this->panes[$did] = $panes->get( $did ) ?? Collection::make();
        }
    }


    /**
     * Returns the Layout Builder section of the panes of the Panels display.
     *
     * Custom content panes become inline blocks, panes of custom blocks block references and
     * panes of the node fields and content field blocks. Other panes are skipped.
     *
     * @param int $did Panels display ID
     * @param string $bundle Content type of the node
     * @return array<string, mixed> Layout Builder section
     */
    public function section( int $did, string $bundle ): array
    {
        if( isset( $this->sections[$did][$bundle] ) ) {
            return $this->sections[$did][$bundle];
        }

        $panes = $this->panes[$did] ?? $this->shownPanes( $did );
        $content = $this->displayed( $bundle );
        $components = [];

        $this->reusable( $panes );

        foreach( $panes as $pane )
        {
            $subtype = (string) $pane->subtype;
            $plugins = match( (string) $pane->type ) {
                // reusable custom content panes without stored content would be empty blocks
                'custom' => $this->stored( $subtype ) ? ['inline_block:block-custom'] : [],
                'block' => $this->blockPlugin( $subtype ),
                'entity_field' => preg_match( '/^node:(\w+)$/', $subtype, $m ) ? ["field_block:node:{$bundle}:{$m[1]}"] : null,
                'node_body' => ["field_block:node:{$bundle}:body"],
                'node_content', 'entity_view' => array_map( fn( $field ) => "field_block:node:{$bundle}:{$field}", array_keys( $content ) ),
                default => null,
            };

            if( $plugins === null )
            {
                $type = $pane->type . ':' . $subtype;
                ( $this->warnOnce )( 'pane:' . $type, "  Skipped panel panes of type \"{$type}\", not supported" );
                continue;
            }

            foreach( $plugins as $idx => $plugin )
            {
                $components[] = [
                    'region' => $this->region( (string) $pane->panel ),
                    'weight' => (int) $pane->position * 1000 + $idx,
                    'configuration' => ['id' => $plugin] + ( $pane->type === 'custom' ? ['block_revision_id' => (int) $pane->pid] : [] ),
                ];
            }
        }

        $section = ['components' => $components];

        // only the sections of the default displays are used by several nodes
        if( isset( $this->defaults[$did] ) ) {
            $this->sections[$did][$bundle] = $section;
        }

        return $section;
    }

    /**
     * Returns the displayed fields of the content type ordered by their weights.
     *
     * @param string $bundle Content type, e.g. "article"
     * @return array<int|string, mixed> Display settings by field name
     */
    protected function displayed( string $bundle ): array
    {
        $content = (array) ( $this->configs["core.entity_view_display.node.{$bundle}.default"]['content'] ?? [] );
        uasort( $content, fn( $a, $b ) => ( ( (array) $a )['weight'] ?? 0 ) <=> ( ( (array) $b )['weight'] ?? 0 ) );

        return $content;
    }

    /**
     * Fetches the shown panes of the Panels displays ordered by their positions.
     *
     * @param int|array<int, int|string> $dids Panels display ID or IDs
     * @return Collection<int, \stdClass> Pane records
     */
    protected function shownPanes( int|array $dids ): Collection
    {
        $query = $this->db->table( 'panels_pane' );
        $query = is_array( $dids ) ? $query->whereIn( 'did', $dids ) : $query->where( 'did', $dids );

        return $query->where( 'shown', 1 )->orderBy( 'position' )->orderBy( 'pid' )->get();
    }

    /**
     * Returns the block plugin of a block pane of a custom block or a block of the Bean module.
     *
     * @param string $subtype Pane subtype of the module and the block delta, e.g. "block-1" or "bean-intro"
     * @return array<int, string>|null Block plugin IDs or NULL if the block is not supported
     */
    protected function blockPlugin( string $subtype ): ?array
    {
        [$module, $delta] = explode( '-', $subtype, 2 ) + ['', ''];
        $plugin = V7Blocks::plugin( $module, $delta );

        return str_starts_with( $plugin, 'block_content:' ) && $delta !== '' ? [$plugin] : null;
    }

    /**
     * Adds the default Panelizer displays of the content types as Layout Builder sections.
     *
     * Content types without default display show their fields like without Panelizer.
     */
    protected function displays(): void
    {
        if( !$this->d7->exists( 'panelizer_entity' ) || !$this->d7->exists( 'panels_pane' ) ) {
            return;
        }

        // the default displays store the entity type in "panelizer_type" and the bundle in "panelizer_key",
        // Panelizer 7.x-2.x has no view modes and the defaults of bundles and view modes with disabled Panelizer aren't used
        $modes = $this->d7->column( 'panelizer_defaults', 'view_mode' );
        $defaults = $this->d7->exists( 'panelizer_defaults' )
            ? $this->db->table( 'panelizer_defaults' )->where( 'panelizer_type', 'node' )->where( 'did', '>', 0 )
                ->when( $modes, fn( $query ) => $query->whereIn( 'view_mode', $this->viewModes ) )
                ->where( 'name', 'like', '%:default%' )->get()
                ->filter( fn( $row ) => $this->enabled( (string) $row->panelizer_key, $modes ? (string) $row->view_mode : '' ) )
                ->sortBy( fn( $row ) => $modes ? array_search( $row->view_mode, $this->viewModes, true ) : 0 )->unique( 'panelizer_key' )
                ->pluck( 'did', 'panelizer_key' )
            : Collection::make();
        $this->defaults = array_fill_keys( $defaults->map( fn( $did ) => (int) $did )->values()->all(), true );
        $types = $this->db->table( 'panelizer_entity as p' )->join( 'node as n', 'n.nid', '=', 'p.entity_id' )
            ->where( 'p.entity_type', 'node' )->where( 'p.did', '>', 0 )->distinct()->pluck( 'n.type' );

        foreach( $types->merge( $defaults->keys() )->map( strval( ... ) )->unique() as $type )
        {
            $key = "core.entity_view_display.node.{$type}.default";
            $content = $this->displayed( $type );

            $section = ( $did = (int) $defaults->get( $type ) )
                ? $this->section( $did, $type )
                : ['components' => array_map( fn( $field ) => ['region' => 'content', 'configuration' => ['id' => "field_block:node:{$type}:{$field}"]], array_keys( $content ) )];

            $this->configs[$key] = ['content' => $content, 'third_party_settings' => ['layout_builder' => ['enabled' => true, 'allow_custom' => true, 'sections' => [$section]]]];
        }
    }

    /**
     * Tests if Panelizer is enabled for the content type and the view mode, also if their settings are unknown.
     *
     * @param string $bundle Content type, e.g. "page"
     * @param string $mode View mode like "page_manager" or empty for Panelizer 7.x-2.x without view modes
     */
    public function enabled( string $bundle, string $mode = '' ): bool
    {
        $settings = $this->d7->variable( 'panelizer_defaults_node_' . $bundle );

        if( !is_array( $settings ) ) {
            return true;
        }

        $view = $mode !== '' ? $settings['view modes'][$mode] ?? null : null;

        return ( !array_key_exists( 'status', $settings ) || !empty( $settings['status'] ) )
            && ( !is_array( $view ) || !array_key_exists( 'status', $view ) || !empty( $view['status'] ) );
    }

    /**
     * Returns the Layout Builder region of a Panels region.
     *
     * The columns and the sidebar of the Panopoly and Radix layouts become the numbered regions after the content,
     * their header and footer regions the top and bottom regions.
     *
     * @param string $panel Name of the Panels region, e.g. "left" or "middle"
     */
    protected function region( string $panel ): string
    {
        return match( true ) {
            (bool) preg_match( '/^(top|header|contentheader)/', $panel ) => 'top',
            (bool) preg_match( '/^(bottom|footer|contentfooter)/', $panel ) => 'bottom',
            (bool) preg_match( '/^(left|first|sidebar_first|sidebar$|(content)?column1)/', $panel ) => 'first',
            (bool) preg_match( '/^(right|second|sidebar_second|(content)?column2)/', $panel ) => 'second',
            (bool) preg_match( '/^(third|(content)?column3)/', $panel ) => 'third',
            (bool) preg_match( '/^(fourth|(content)?column4)/', $panel ) => 'fourth',
            default => 'content',
        };
    }
}
