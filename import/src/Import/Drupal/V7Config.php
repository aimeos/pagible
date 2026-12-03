<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Aimeos\Cms\Import\Database;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;


/**
 * Builds the configuration of a Drupal 7 database in the format of Drupal 8+.
 *
 * Contains the languages, site settings, fields and displays, meta tag defaults, text formats,
 * views, roles and domains. The block placements are added by the given callback.
 */
class V7Config
{
    /** Drupal 8 entity types of the Drupal 7 entity types with fields */
    public const ENTITY_TYPES = ['node' => 'node', 'paragraphs_item' => 'paragraph', 'field_collection_item' => 'paragraph', 'bean' => 'block_content'];
    /** Maximum nesting level of the groups of the Field Group module to stop circular references */
    protected const GROUP_DEPTH = 10;

    /** @var array<string, array<string, mixed>> Configuration in the format of Drupal 8 by name */
    protected array $configs = [];
    /** @var array<string, array{type: string, settings: array<int|string, mixed>}>|null Drupal 7 field types and settings by field name */
    protected ?array $fields = null;
    /** @var array<string, object{entity_type: string, bundle: string, field_name: string, data: array<int|string, mixed>}>|null Field instances by entity type, bundle and field name joined by dots */
    protected ?array $instances = null;
    /** @var array<int|string, string>|null Vocabulary machine names by vocabulary ID */
    protected ?array $vocabularies = null;
    /** @var array<string, array<string, array{parent: string, weight: int, children: array<int, string>}>>|null Groups of the Field Group module by entity type, bundle and view mode */
    protected ?array $groupData = null;


    /**
     * @param Connection $db Connection to the Drupal database
     * @param V7Db $d7 Tables, variables, locales and records of the Drupal 7 database
     * @param \Closure(string): string $path Returns the system path of a Drupal 7 path without leading slash
     */
    public function __construct( protected Connection $db, protected V7Db $d7, protected \Closure $path )
    {
    }


    /**
     * Returns the configuration used by the importer in the format of Drupal 8.
     *
     * @param \Closure(array<string, array<string, mixed>>): array<string, array<string, mixed>> $blocks Adds the panels, blocks and block placements
     * @return array<string, array<string, mixed>> Configuration by name, e.g. "system.site"
     */
    public function configs( \Closure $blocks ): array
    {
        $this->configs = [];

        $this->languages();
        $this->site();
        $this->fieldConfigs();
        $this->configs = $blocks( $this->configs );
        $this->metatagConfigs();
        $this->formats();
        $this->views();
        $this->roles();
        $this->domains();

        return $this->configs;
    }


    /**
     * Returns the grant IDs of the roles by role ID.
     *
     * The Content Access and Nodeaccess modules use the Drupal 7 role IDs as grant IDs.
     *
     * @return array<string, int> Grant IDs by role ID
     */
    public function gids(): array
    {
        if( !$this->d7->exists( 'role' ) ) {
            return [];
        }

        return $this->db->table( 'role' )->get( ['rid', 'name'] )
            ->mapWithKeys( fn( $row ) => [$this->d7->role( (int) $row->rid, (string) $row->name ) => (int) $row->rid] )->all();
    }


    /**
     * Adds the domains of the Domain Access module and their site settings of the Domain Conf module.
     *
     * The domains are available by their machine name and their ID.
     */
    protected function domains(): void
    {
        if( !$this->d7->exists( 'domain' ) ) {
            return;
        }

        $settings = $this->d7->exists( 'domain_conf' ) ? $this->db->table( 'domain_conf' )->pluck( 'settings', 'domain_id' ) : Collection::make();
        $machine = $this->d7->column( 'domain', 'machine_name' );

        foreach( $this->db->table( 'domain' )->get() as $row )
        {
            $site = Database::unserializeArray( $settings->get( $row->domain_id ) );
            $front = trim( (string) ( $site['site_frontpage'] ?? '' ), '/' );

            foreach( array_unique( array_filter( [$machine ? (string) $row->machine_name : '', (string) $row->domain_id] ) ) as $key )
            {
                $this->configs['domain.record.' . $key] = ['id' => $key, 'hostname' => (string) $row->subdomain, 'name' => (string) $row->sitename];

                if( $conf = array_filter( ['name' => $site['site_name'] ?? null, 'slogan' => $site['site_slogan'] ?? null, 'page' => $front !== '' ? ['front' => '/' . ( $this->path )( $front )] : null] ) ) {
                    $this->configs["domain.config.{$key}.system.site"] = $conf;
                }
            }
        }
    }


    /**
     * Adds the configuration of the fields of nodes, paragraphs, field collections and beans.
     */
    protected function fieldConfigs(): void
    {
        $fields = $this->fields();
        $layouts = $this->layouts();
        $displays = $all = [];

        foreach( $this->instances() as $instance )
        {
            if( !isset( self::ENTITY_TYPES[$instance->entity_type] ) || $instance->field_name === 'title_field' || !( $config = $fields[$instance->field_name] ?? null ) ) {
                continue;
            }

            $entity = self::ENTITY_TYPES[$instance->entity_type];
            $field = $instance->field_name;
            $data = $instance->data;
            $storage = $this->storage( $config['type'], $config['settings'] );
            $display = (array) ( ( (array) ( $data['display'] ?? [] ) )['default'] ?? [] );
            $settings = (array) ( $data['settings'] ?? [] );

            if( $storage['type'] === 'boolean' ) {
                $allowed = (array) ( $storage['settings']['allowed_values'] ?? [] );
                $settings += ['on_label' => (string) ( $allowed[1] ?? 'On' ), 'off_label' => (string) ( $allowed[0] ?? 'Off' )];
            }

            $this->configs["field.storage.{$entity}.{$field}"] = ['type' => $storage['type'], 'settings' => $storage['settings']];
            $this->configs["field.field.{$entity}.{$instance->bundle}.{$field}"] = ['label' => (string) ( $data['label'] ?? $field ), 'settings' => $settings];

            if( ( $display['type'] ?? '' ) !== 'hidden' ) {
                $displays[$entity][(string) $instance->bundle][$field] = ['weight' => (int) ( $display['weight'] ?? 0 ), 'label' => (string) ( $display['label'] ?? 'above' )];
            }

            if( $mode = $layouts[$entity][(string) $instance->bundle]['mode'] ?? null )
            {
                $display = (array) ( ( (array) ( $data['display'] ?? [] ) )[$mode] ?? [] ) ?: $display;
                $all[$entity][(string) $instance->bundle][$field] = ['weight' => (int) ( $display['weight'] ?? 0 ), 'label' => (string) ( $display['label'] ?? 'above' )];
            }
        }

        foreach( $displays as $entity => $bundles )
        {
            foreach( $bundles as $bundle => $content ) {
                $this->configs["core.entity_view_display.{$entity}.{$bundle}.default"] = ['content' => $this->groups( $entity, $bundle, $content )];
            }
        }

        // the Display Suite layouts replace the field order of the display
        foreach( $layouts as $entity => $bundles )
        {
            foreach( $bundles as $bundle => $layout ) {
                $this->configs["core.entity_view_display.{$entity}.{$bundle}.default"] = ['content' => $this->layout( $entity, $bundle, $layout, $all[$entity][$bundle] ?? [] )];
            }
        }
    }


    /**
     * Returns the field instances of all entity types and bundles.
     *
     * The instances are only read once.
     *
     * @return array<string, object{entity_type: string, bundle: string, field_name: string, data: array<int|string, mixed>}> Instances by entity type, bundle and field name joined by dots
     */
    public function instances(): array
    {
        if( $this->instances !== null ) {
            return $this->instances;
        }

        $this->instances = [];

        foreach( $this->db->table( 'field_config_instance' )->where( 'deleted', 0 )->get() as $row )
        {
            $this->instances[$row->entity_type . '.' . $row->bundle . '.' . $row->field_name] = (object) [
                'entity_type' => (string) $row->entity_type,
                'bundle' => (string) $row->bundle,
                'field_name' => (string) $row->field_name,
                'data' => Database::unserializeArray( $row->data ),
            ];
        }

        return $this->instances;
    }


    /**
     * Returns the types and settings of the Drupal 7 fields by field name.
     *
     * @return array<string, array{type: string, settings: array<int|string, mixed>}>
     */
    public function fields(): array
    {
        if( $this->fields !== null ) {
            return $this->fields;
        }

        $this->fields = [];

        foreach( $this->db->table( 'field_config' )->where( 'deleted', 0 )->get() as $row ) {
            $this->fields[(string) $row->field_name] = ['type' => (string) $row->type, 'settings' => (array) ( Database::unserializeArray( $row->data )['settings'] ?? [] )];
        }

        return $this->fields;
    }


    /**
     * Adds the filters of the text formats.
     */
    protected function formats(): void
    {
        if( !$this->d7->exists( 'filter' ) ) {
            return;
        }

        foreach( $this->db->table( 'filter' )->get()->groupBy( 'format' ) as $format => $rows ) {
            $this->configs['filter.format.' . $format] = ['filters' => $rows->mapWithKeys( fn( $row ) => [(string) $row->name => [
                'status' => (int) $row->status,
                'settings' => Database::unserializeArray( $row->settings ?? null ),
            ]] )->all()];
        }
    }


    /**
     * Returns the groups of the Field Group module.
     *
     * @param string $entity Drupal 8 entity type, "node" or "paragraph"
     * @param string $bundle Bundle name, e.g. "article"
     * @param string $mode View mode, e.g. "default"
     * @return array<string, array{parent: string, weight: int, children: array<int, string>}> Groups by name
     */
    protected function groupData( string $entity, string $bundle, string $mode ): array
    {
        if( $this->groupData === null )
        {
            $this->groupData = [];

            // all groups are fetched at once instead of one query per entity type, bundle and view mode
            $rows = $this->d7->exists( 'field_group' )
                ? $this->db->table( 'field_group' )->whereIn( 'entity_type', array_keys( self::ENTITY_TYPES ) )->get()
                : [];

            foreach( $rows as $row )
            {
                $data = Database::unserializeArray( $row->data );
                $key = self::ENTITY_TYPES[$row->entity_type] . "\0" . $row->bundle . "\0" . $row->mode;

                $this->groupData[$key][(string) $row->group_name] = [
                    'parent' => (string) $row->parent_name,
                    'weight' => (int) ( $data['weight'] ?? 0 ),
                    'children' => array_map( strval( ... ), array_values( (array) ( $data['children'] ?? [] ) ) ),
                ];
            }
        }

        return $this->groupData[$entity . "\0" . $bundle . "\0" . $mode] ?? [];
    }


    /**
     * Returns the displayed fields in the order of the groups of the Field Group module.
     *
     * Fields in groups are shown at the position of their group like in Drupal.
     *
     * @param string $entity Drupal 8 entity type, "node" or "paragraph"
     * @param string $bundle Bundle name, e.g. "article"
     * @param array<string, array{weight: int, label: string}> $content Displayed fields by field name
     * @return array<string, array{weight: int, label: string}> Displayed fields with weights in the order of the groups
     */
    protected function groups( string $entity, string $bundle, array $content ): array
    {
        if( !( $groups = $this->groupData( $entity, $bundle, 'default' ) ) ) {
            return $content;
        }

        $grouped = array_merge( ...array_values( array_column( $groups, 'children' ) ) );
        $top = [...array_keys( array_filter( $groups, fn( $group ) => $group['parent'] === '' ) ), ...array_diff( array_keys( $content ), $grouped )];

        foreach( $this->order( $top, $groups, $content ) as $idx => $field ) {
            $content[$field] = ['weight' => $idx, 'label' => $content[$field]['label']];
        }

        return $content;
    }


    /**
     * Adds the language prefixes and domains of the Locale module.
     */
    protected function languages(): void
    {
        if( !$this->d7->exists( 'languages' ) ) {
            return;
        }

        $rows = $this->db->table( 'languages' )->where( 'enabled', 1 )->get();
        $providers = (array) ( $this->d7->variable( 'language_negotiation_language' ) ?? [] );
        $source = isset( $providers['locale-url'] ) ? ( (int) ( $this->d7->variable( 'locale_language_negotiation_url_part' ) ?? 0 ) ? 'domain' : 'path_prefix' ) : 'none';

        $this->configs['language.negotiation'] = ['url' => [
            'source' => $source,
            'prefixes' => $rows->mapWithKeys( fn( $row ) => [(string) $row->language => (string) $row->prefix] )->all(),
            'domains' => $rows->mapWithKeys( fn( $row ) => [(string) $row->language => (string) $row->domain] )->all(),
        ]];
    }


    /**
     * Returns the fields shown by the Display Suite layout in the order of its regions.
     *
     * Fields which are not in a region are hidden, the Display Suite fields like the title or
     * the links are skipped because they are no fields.
     *
     * @param string $entity Drupal 8 entity type, "node" or "paragraph"
     * @param string $bundle Bundle name, e.g. "article"
     * @param array{mode: string, regions: array<string, array<int, string>>} $layout View mode and the field names by region
     * @param array<string, array{weight: int, label: string}> $fields Fields of the bundle with the weights and labels of the view mode
     * @return array<string, array{weight: int, label: string}> Displayed fields with weights in the order of the layout
     */
    protected function layout( string $entity, string $bundle, array $layout, array $fields ): array
    {
        $groups = $this->groupData( $entity, $bundle, $layout['mode'] );
        $list = [];

        foreach( $layout['regions'] as $names ) {
            array_push( $list, ...$this->order( $names, $groups, $fields ) );
        }

        $content = [];

        foreach( array_values( array_unique( $list ) ) as $idx => $field ) {
            $content[$field] = ['weight' => $idx, 'label' => $fields[$field]['label']];
        }

        return $content;
    }


    /**
     * Returns the Display Suite layouts of the full or default view mode.
     *
     * @return array<string, array<string, array{mode: string, regions: array<string, array<int, string>>}>> Layouts by Drupal 8 entity type and bundle
     */
    protected function layouts(): array
    {
        if( !$this->d7->exists( 'ds_layout_settings' ) ) {
            return [];
        }

        // the regions in reading order, others between the content and the footer
        $order = array_flip( ['header', 'top', 'ds_header', 'left', 'first', 'sidebar_first', 'ds_content', 'content', 'middle', 'main',
            'right', 'second', 'sidebar_second', 'third', 'fourth', 'footer', 'bottom', 'ds_footer'] );
        $rank = fn( string $region ) => $order[$region] ?? $order['fourth'] + 0.5;
        $layouts = [];

        // the full view mode is used for the pages if it has its own layout
        $modes = ['full', 'default'];
        $rows = $this->db->table( 'ds_layout_settings' )->whereIn( 'entity_type', array_keys( self::ENTITY_TYPES ) )
            ->whereIn( 'view_mode', $modes )->get()->sortBy( fn( $row ) => array_search( (string) $row->view_mode, $modes, true ) );

        foreach( $rows as $row )
        {
            if( isset( $layouts[self::ENTITY_TYPES[(string) $row->entity_type]][(string) $row->bundle] ) ) {
                continue;
            }

            $regions = array_map( fn( $names ) => array_map( strval( ... ), array_values( (array) $names ) ), (array) ( Database::unserializeArray( $row->settings )['regions'] ?? [] ) );
            uksort( $regions, fn( $a, $b ) => $rank( (string) $a ) <=> $rank( (string) $b ) );

            $layouts[self::ENTITY_TYPES[(string) $row->entity_type]][(string) $row->bundle] = ['mode' => (string) $row->view_mode, 'regions' => $regions];
        }

        return $layouts;
    }


    /**
     * Adds the defaults of the Metatag module.
     */
    protected function metatagConfigs(): void
    {
        if( !$this->d7->exists( 'metatag_config' ) ) {
            return;
        }

        foreach( $this->db->table( 'metatag_config' )->get() as $row )
        {
            if( preg_match( '/^(global|node)(?::(\w+))?$/', (string) $row->instance, $m ) && !( $m[1] === 'global' && isset( $m[2] ) ) ) {
                $this->configs['metatag.metatag_defaults.' . $m[1] . ( isset( $m[2] ) ? '__' . $m[2] : '' )] = ['tags' => $this->tags( $row->config )];
            }
        }
    }


    /**
     * Returns the field names of the groups and fields in the order of their weights.
     *
     * @param array<int, string> $names Group and field names
     * @param array<string, array{parent: string, weight: int, children: array<int, string>}> $groups Groups by name
     * @param array<string, array{weight: int, label: string}> $content Displayed fields by field name
     * @param int $depth Nesting level of the groups
     * @return array<int, string> Field names
     */
    protected function order( array $names, array $groups, array $content, int $depth = 0 ): array
    {
        $list = [];
        usort( $names, fn( $a, $b ) => ( $groups[$a]['weight'] ?? $content[$a]['weight'] ?? 0 ) <=> ( $groups[$b]['weight'] ?? $content[$b]['weight'] ?? 0 ) );

        foreach( $names as $name )
        {
            if( isset( $groups[$name] ) && $depth < self::GROUP_DEPTH ) {
                array_push( $list, ...$this->order( $groups[$name]['children'], $groups, $content, $depth + 1 ) );
            } elseif( isset( $content[$name] ) ) {
                $list[] = $name;
            }
        }

        return $list;
    }


    /**
     * Adds the roles and the grant IDs of the Nodeaccess module.
     */
    protected function roles(): void
    {
        if( !$this->d7->exists( 'role' ) ) {
            return;
        }

        $roles = array_flip( $gids = $this->gids() );

        $permissions = $this->d7->exists( 'role_permission' )
            ? $this->db->table( 'role_permission' )->get( ['rid', 'permission'] )->groupBy( 'rid' )->map( fn( $rows ) => $rows->pluck( 'permission' )->map( strval( ... ) )->all() )->all()
            : [];
        $admin = (int) ( $this->d7->variable( 'user_admin_role' ) ?? 0 );

        foreach( $roles as $rid => $role )
        {
            $this->configs['user.role.' . $role] = [
                'id' => $role,
                'is_admin' => $admin > 0 && $rid === $admin,
                'permissions' => $permissions[$rid] ?? [],
            ];
        }

        // the Content Access and Nodeaccess modules use the role IDs as grant IDs
        $this->configs['nodeaccess.settings'] = ['role_map' => $gids];
    }


    /**
     * Adds the site name, front page, theme and time zone.
     */
    protected function site(): void
    {
        $front = trim( (string) ( $this->d7->variable( 'site_frontpage' ) ?? 'node' ), '/' );

        $this->configs['system.site'] = [
            'name' => (string) ( $this->d7->variable( 'site_name' ) ?? '' ),
            'slogan' => (string) ( $this->d7->variable( 'site_slogan' ) ?? '' ),
            'page' => ['front' => '/' . ( $this->path )( $front )],
        ];
        $this->configs['system.theme'] = ['default' => (string) ( $this->d7->variable( 'theme_default' ) ?? 'bartik' )];
        $this->configs['system.date'] = ['timezone' => ['default' => (string) ( $this->d7->variable( 'date_default_timezone' ) ?? '' )]];
    }


    /**
     * Returns the field type, settings and column names of Drupal 8 for a Drupal 7 field type.
     *
     * @param string $type Drupal 7 field type, e.g. "taxonomy_term_reference"
     * @param array<int|string, mixed> $settings Drupal 7 field settings
     * @return array{type: string, settings: array<string, mixed>, columns: array<string, string>}
     */
    public function storage( string $type, array $settings ): array
    {
        $allowed = ['allowed_values' => (array) ( $settings['allowed_values'] ?? [] )];
        $text = ['value' => 'value', 'summary' => 'summary', 'format' => 'format'];
        $dates = ['value' => 'value', 'value2' => 'end_value'];
        $target = (string) ( $settings['target_type'] ?? '' );

        [$type, $settings, $columns] = match( $type ) {
            'text', 'text_long', 'text_with_summary' => [$type, [], $text],
            'number_integer' => ['integer', [], ['value' => 'value']],
            'number_decimal' => ['decimal', [], ['value' => 'value']],
            'number_float' => ['float', [], ['value' => 'value']],
            'list_text' => ['list_string', $allowed, ['value' => 'value']],
            'list_integer', 'list_float' => [$type, $allowed, ['value' => 'value']],
            'list_boolean' => ['boolean', $allowed, ['value' => 'value']],
            'email' => ['email', [], ['email' => 'value']],
            'link_field' => ['link', [], ['url' => 'uri', 'title' => 'title', 'attributes' => 'options']],
            'image' => ['image', [], ['fid' => 'target_id', 'alt' => 'alt', 'title' => 'title']],
            'file' => ['file', ['display_field' => !empty( $settings['display_field'] )], ['fid' => 'target_id', 'display' => 'display', 'description' => 'description']],
            'media' => ['media', [], ['fid' => 'target_id', 'title' => 'title']],
            'taxonomy_term_reference' => ['entity_reference', ['target_type' => 'taxonomy_term'], ['tid' => 'target_id']],
            'entityreference' => ['entity_reference', ['target_type' => $target === 'bean' ? 'block_content' : $target], ['target_id' => 'target_id']],
            'node_reference' => ['entity_reference', ['target_type' => 'node'], ['nid' => 'target_id']],
            'user_reference' => ['entity_reference', ['target_type' => 'user'], ['uid' => 'target_id']],
            'paragraphs', 'field_collection' => ['entity_reference_revisions', ['target_type' => 'paragraph'], ['value' => 'target_id', 'revision_id' => 'target_revision_id']],
            'date', 'datetime', 'datestamp' => [empty( $settings['todate'] ) ? 'datetime' : 'daterange', [], $dates],
            'addressfield' => ['address', [], [
                'country' => 'country_code', 'administrative_area' => 'administrative_area', 'locality' => 'locality', 'postal_code' => 'postal_code',
                'thoroughfare' => 'address_line1', 'premise' => 'address_line2', 'organisation_name' => 'organization',
                'first_name' => 'given_name', 'last_name' => 'family_name', 'name_line' => 'name_line',
            ]],
            'video_embed_field' => ['video_embed_field', [], ['video_url' => 'value']],
            'youtube' => ['video_embed_field', [], ['input' => 'value', 'video_id' => 'video_id']],
            'phone' => ['telephone', [], ['value' => 'value']],
            'computed' => ['string_long', [], ['value' => 'value']],
            default => [$type, $settings, []],
        };

        return ['type' => $type, 'settings' => array_filter( $settings, fn( $value, $key ) => is_string( $key ), ARRAY_FILTER_USE_BOTH ), 'columns' => $columns];
    }


    /**
     * Returns the meta tags of the Metatag module in the format of Drupal 8.
     *
     * @param mixed $data Serialized meta tags like ['og:title' => ['value' => 'Title']]
     * @return array<string, string> Meta tags like ['og_title' => 'Title']
     */
    public function tags( mixed $data ): array
    {
        $tags = [];

        foreach( Database::unserializeArray( $data ) as $name => $tag )
        {
            $value = ( (array) $tag )['value'] ?? '';
            // e.g. robots: ['noindex' => 'noindex', 'nofollow' => 0]
            $value = is_array( $value ) ? implode( ', ', array_filter( array_map( strval( ... ), array_filter( $value, 'is_scalar' ) ) ) ) : $value;
            $name = str_replace( ':', '_', (string) $name );
            $name = (string) preg_replace( ['/^canonical$/', '/^twitter_card$/', '/^twitter_(?!cards_)/'], ['canonical_url', 'twitter_cards_type', 'twitter_cards_'], $name );

            if( is_scalar( $value ) && trim( (string) $value ) !== '' ) {
                $tags[$name] = (string) $value;
            }
        }

        return $tags;
    }


    /**
     * Adds the page displays of the Views stored in the database.
     */
    protected function views(): void
    {
        if( !$this->d7->exists( 'views_view' ) || !$this->d7->exists( 'views_display' ) ) {
            return;
        }

        $displays = $this->db->table( 'views_display' )->get()->groupBy( 'vid' );

        foreach( $this->db->table( 'views_view' )->get() as $view )
        {
            $this->configs['views.view.' . $view->name] = [
                'label' => (string) ( $view->human_name ?? '' ) ?: (string) $view->name,
                'display' => Collection::make( $displays->get( $view->vid ) ?? [] )->mapWithKeys( fn( $display ) => [(string) $display->id => [
                    'display_plugin' => (string) $display->display_plugin,
                    'display_options' => Database::unserializeArray( $display->display_options ),
                ]] )->all(),
            ];
        }
    }


    /**
     * Returns the vocabulary machine names by vocabulary ID.
     *
     * @return array<int|string, string>
     */
    public function vocabularies(): array
    {
        return $this->vocabularies ??= $this->d7->exists( 'taxonomy_vocabulary' )
            ? $this->db->table( 'taxonomy_vocabulary' )->pluck( 'machine_name', 'vid' )->map( strval( ... ) )->all()
            : [];
    }
}
