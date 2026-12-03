<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Models\Element;
use Illuminate\Support\Collection;


/**
 * Imports the custom blocks of the Drupal theme regions and the ones referenced by fields as shared elements.
 */
class Blocks
{
    /** No references to shared elements */
    protected const NO_REFS = ['elements' => [], 'elementIds' => []];

    /** @var array<int, string> IDs of the shared elements of the custom blocks referenced by the fields rendered by collect() */
    protected array $referenced = [];
    /** @var array<string, array{elements: array<int, array<string, mixed>>, elementIds: array<int, string>}> References to the shared elements by block and language */
    protected array $shared = [];
    /** @var array<int, array<string, string>>|null Lower case descriptions of all custom blocks by ID and language code, "" for the default language */
    protected ?array $blockInfos = null;
    /** @var array<string, array<string, int>> Number of custom blocks by language code and lower case description */
    protected array $blockCounts = [];
    /** @var array<string, bool> Keys and language codes of the refreshed custom blocks whose number of shared elements changed */
    protected array $resized = [];
    /** @var array<string, bool> IDs of the shared elements created or updated by this import */
    protected array $saved = [];
    /** TRUE while the content of a shared element is rendered, which can't reference other shared elements */
    protected bool $inline = false;
    /** Placements and visibility of the custom blocks in the theme regions */
    protected Placements $placements;


    /**
     * Initializes the object.
     *
     * @param Reader $reader Reader for the Drupal database
     * @param Data $data Configuration and entities of the Drupal database
     * @param Content $content Renders the fields of the custom blocks
     * @param Languages $languages Languages of the imported pages
     * @param Urls $urls URL aliases and front page of the imported nodes
     * @param string $menu Machine name of the menu imported as page hierarchy from the --menu option
     * @param string $domain Machine name of the imported Domain Access domain or empty string for all nodes
     * @param \Closure(string, string, array<string, mixed>, array<int, string>): string $save Saves the shared element by name, language, element and file IDs and returns its ID
     * @param \Closure(string): void $warn Shows a warning
     * @param \Closure(string, string): void $warnOnce Shows the warning of the key only once
     */
    public function __construct(
        protected Reader $reader,
        protected Data $data,
        protected Content $content,
        protected Languages $languages,
        Urls $urls,
        string $menu,
        string $domain,
        protected \Closure $save,
        \Closure $warn,
        protected \Closure $warnOnce
    ) {
        $this->placements = new Placements( $data, $urls, $menu, $domain, $warn, $warnOnce );
    }


    /**
     * Executes the function and returns its result with the IDs of the shared elements of the custom blocks referenced by the rendered fields.
     *
     * @template T
     * @param \Closure(): T $fn Renders the content
     * @return array{0: T, 1: array<int, string>} Result of the function and the IDs of the shared elements
     */
    public function collect( \Closure $fn ): array
    {
        $referenced = $this->referenced;
        $this->referenced = [];

        try {
            return [$fn(), $this->referenced];
        } finally {
            $this->referenced = $referenced;
        }
    }


    /**
     * Returns the references to the shared elements of the custom blocks shown on the page of the node.
     *
     * @param object{nid: int, type: string} $node
     * @param string $langcode Drupal language code of the page
     * @return array{before: array<int, array<string, mixed>>, elements: array<int, array<string, mixed>>, elementIds: array<int, string>} References shown before and after the node content and the IDs of the shared elements
     */
    public function placed( object $node, string $langcode ): array
    {
        $before = $elements = $elementIds = [];

        foreach( $this->placements->all() as $block )
        {
            if( !$this->placements->visible( $block, $node, $langcode ) ) {
                continue;
            }

            $key = $block['key'] . ':' . $langcode;
            $shared = $this->shared[$key] ??= $this->share( $block, $this->block( $block, $langcode ), $langcode );

            $block['before'] ? array_push( $before, ...$shared['elements'] ) : array_push( $elements, ...$shared['elements'] );
            array_push( $elementIds, ...$shared['elementIds'] );
        }

        return ['before' => $before, 'elements' => $elements, 'elementIds' => array_values( array_unique( $elementIds ) )];
    }


    /**
     * Updates the shared elements of the changed custom blocks which were imported before.
     *
     * Only shared elements of previous imports are updated, no new ones are created for languages
     * without pages showing the block.
     *
     * @param array<int, string> $uuids UUIDs of the changed custom blocks
     * @param array<int, string> $langcodes Drupal language codes of the imported pages
     * @param Collection<int|string, mixed> $nodes Imported nodes
     * @param \Closure(string, \Closure(): array{elements: array<int, array<string, mixed>>, elementIds: array<int, string>}): (array{elements: array<int, array<string, mixed>>, elementIds: array<int, string>}|null) $transaction Executes the function by label in a transaction
     * @return array<int, int> IDs of the nodes which must be rendered again because the number of shared elements of their blocks changed
     */
    public function refresh( array $uuids, array $langcodes, Collection $nodes, \Closure $transaction ): array
    {
        $nids = [];

        foreach( $this->placements->all() as $block )
        {
            if( !in_array( $block['uuid'], $uuids, true ) ) {
                continue;
            }

            foreach( $langcodes as $langcode )
            {
                $key = $block['key'] . ':' . $langcode;

                if( !$this->languages->language( $langcode ) || isset( $this->shared[$key] ) ) {
                    continue;
                }

                // blocks without shared elements in the language are rendered with the pages if needed
                $refs = $transaction( "custom block {$block['key']} [{$langcode}]", fn() => $this->update( $block, $langcode ) );

                if( $refs && $refs['elementIds'] ) {
                    $this->shared[$key] = $refs;
                }

                if( isset( $this->resized[$key] ) ) {
                    array_push( $nids, ...$this->showing( $block, $nodes, $langcode ) );
                }
            }
        }

        return $nids;
    }


    /**
     * Returns the IDs of the nodes whose pages show the custom block in the language.
     *
     * @param array{key: string, visibility: array<string, mixed>} $block Block placement
     * @param Collection<int|string, mixed> $nodes Imported nodes
     * @param string $langcode Drupal language code
     * @return array<int, int> Node IDs
     */
    protected function showing( array $block, Collection $nodes, string $langcode ): array
    {
        $nids = [];

        foreach( $nodes as $node )
        {
            if( $this->placements->visible( $block, $node, $langcode ) ) {
                $nids[] = (int) $node->nid;
            }
        }

        return $nids;
    }


    /**
     * Returns the content of a published custom block referenced by a field.
     *
     * The block becomes shared elements like the blocks placed in the theme regions, so all pages
     * referencing it show the same content. Blocks referenced within shared elements are added
     * to their content because shared elements can't reference other shared elements.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}|null
     */
    public function render( int $id, string $langcode, bool $fallback, int $depth ): ?array
    {
        $block = $this->data->entity( 'block_content', 'id', $id );
        $data = $this->data->entity( 'block_content_field_data', 'id', $id, $langcode );

        if( !$block || !self::published( $data ) ) {
            return null;
        }

        if( $this->inline || !( $language = $this->languages->language( $langcode ) ) ) {
            return $this->content->renderFields( 'block_content', (string) $block->type, $id, $langcode, $fallback, depth: $depth );
        }

        // the loaded block is passed on instead of fetching it again by its UUID
        $key = "block_content.{$id}";
        $refs = $this->shared["{$key}:{$langcode}"] ??= $this->share( ['key' => $key, 'uuid' => (string) $block->uuid, 'group' => 'main'],
            $this->item( $block, $data, $key, $langcode, $language['lang'] ), $langcode );
        array_push( $this->referenced, ...$refs['elementIds'] );

        return Elements::content( ...$refs['elements'] );
    }


    /**
     * Returns the IDs of the shared elements created or updated by this import.
     *
     * @return array<int, string>
     */
    public function saved(): array
    {
        return array_map( strval( ... ), array_keys( $this->saved ) );
    }


    /**
     * Creates or updates the shared elements of the custom block in the language.
     *
     * Shared elements changed in Pagible since aren't overwritten and unchanged ones don't get a new version.
     *
     * @param array{key: string, uuid: string, group: string} $block Block placement
     * @param array{entity: \stdClass, name: string, lang: string}|null $item Block entity, name and Pagible language from block() or NULL if it's not found or unpublished
     * @param string $langcode Drupal language code
     * @return array{elements: array<int, array<string, mixed>>, elementIds: array<int, string>} References to the shared elements and their IDs
     */
    protected function share( array $block, ?array $item, string $langcode ): array
    {
        if( !$item ) {
            return self::NO_REFS;
        }

        return $this->store( $block, $item['name'], $item['lang'], $this->inlined( $item['entity'], $item['name'], $langcode ) );
    }


    /**
     * Updates the shared elements of the custom block in the language which were created by previous imports.
     *
     * Blocks whose number of shared elements changed are remembered as resized because the pages
     * showing them must reference other shared elements. Unpublished blocks have no content elements,
     * so the pages showing them are rendered again without them.
     *
     * @param array{key: string, uuid: string, group: string} $block Block placement
     * @param string $langcode Drupal language code
     * @return array{elements: array<int, array<string, mixed>>, elementIds: array<int, string>} References to the shared elements and their IDs
     */
    protected function update( array $block, string $langcode ): array
    {
        if( !( $entity = $this->data->entity( 'block_content', 'uuid', $block['uuid'] ) ) || !( $language = $this->languages->language( $langcode ) ) ) {
            return self::NO_REFS;
        }

        $data = $this->data->entity( 'block_content_field_data', 'id', (int) $entity->id, $langcode );
        $name = $this->name( $entity, $data, $block['key'], $langcode );

        if( !Element::where( 'lang', $language['lang'] )->whereIn( 'name', [$name, $this->elementName( $name, 1 )] )->exists() ) {
            return self::NO_REFS;
        }

        $content = self::published( $data ) ? $this->inlined( $entity, $name, $langcode ) : ['elements' => [], 'fileIds' => []];

        if( $this->resized( $name, $language['lang'], count( $content['elements'] ) ) ) {
            $this->resized[$block['key'] . ':' . $langcode] = true;
        }

        return $this->store( $block, $name, $language['lang'], $content );
    }


    /**
     * Returns the published custom block of the placement in the language with the name of its shared elements.
     *
     * @param array{key: string, uuid: string, group: string} $block Block placement
     * @param string $langcode Drupal language code
     * @return array{entity: \stdClass, name: string, lang: string}|null Block entity, name and Pagible language or NULL if it's not found or unpublished
     */
    protected function block( array $block, string $langcode ): ?array
    {
        $entity = $this->data->entity( 'block_content', 'uuid', $block['uuid'] );
        $language = $this->languages->language( $langcode );

        if( !$entity )
        {
            ( $this->warnOnce )( "block:{$block['uuid']}", "  Skipped custom block {$block['key']} (not found)" );
            return null;
        }

        // only reached by placed() when rendering the pages, refresh() skips unknown languages before
        if( !$language )
        {
            ( $this->warnOnce )( "block:{$block['uuid']}:{$langcode}", "  Skipped custom block {$block['key']} (unknown language \"{$langcode}\")" );
            return null;
        }

        $data = $this->data->entity( 'block_content_field_data', 'id', (int) $entity->id, $langcode );

        return $this->item( $entity, $data, $block['key'], $langcode, $language['lang'] );
    }


    /**
     * Returns the custom block with the name of its shared elements if it's published.
     *
     * @param \stdClass $entity Custom block entity
     * @param \stdClass|null $data Field data of the custom block in the language
     * @param string $key Key of the block placement used if the block has no description
     * @param string $langcode Drupal language code
     * @param string $lang Pagible language of the shared elements
     * @return array{entity: \stdClass, name: string, lang: string}|null Block entity, name and Pagible language or NULL if it's unpublished
     */
    protected function item( \stdClass $entity, ?\stdClass $data, string $key, string $langcode, string $lang ): ?array
    {
        if( !self::published( $data ) ) {
            return null;
        }

        return ['entity' => $entity, 'name' => $this->name( $entity, $data, $key, $langcode ), 'lang' => $lang];
    }


    /**
     * Tests if the custom block is published in the language.
     *
     * @param \stdClass|null $data Field data of the custom block in the language, blocks without status or field data count as published
     */
    protected static function published( ?\stdClass $data ): bool
    {
        return !isset( $data->status ) || $data->status;
    }


    /**
     * Returns the name of the shared elements of the custom block.
     *
     * Each content element of the block becomes a shared element named after the block description,
     * e.g. "Contact" or "Contact 2". Blocks whose description is used by other blocks too get their
     * ID added, e.g. "Contact (5)".
     *
     * @param \stdClass $entity Custom block entity
     * @param \stdClass|null $data Field data of the custom block in the language
     * @param string $key Key of the block placement used if the block has no description
     * @param string $langcode Drupal language code
     */
    protected function name( \stdClass $entity, ?\stdClass $data, string $key, string $langcode ): string
    {
        // descriptions like "0" are names too
        if( ( $name = trim( (string) ( $data->info ?? '' ) ) ) === '' ) {
            $name = $key;
        }

        // descriptions of non-reusable blocks aren't counted, so they always get their ID added
        return $this->count( $name, $langcode ) > 1 || ( isset( $data->reusable ) && !$data->reusable ) ? "{$name} ({$entity->id})" : $name;
    }


    /**
     * Renders the fields of the custom block, which can't reference other shared elements.
     *
     * The HTML removed from the block is reported for the block, not for the node rendered at the same time.
     *
     * @param \stdClass $entity Custom block entity
     * @param string $name Name of the shared elements
     * @param string $langcode Drupal language code
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}
     */
    protected function inlined( \stdClass $entity, string $name, string $langcode ): array
    {
        $inline = $this->inline;
        $this->inline = true;

        try
        {
            return $this->content->separately( function() use ( $entity, $name, $langcode ) {
                $content = $this->content->renderFields( 'block_content', (string) $entity->type, (int) $entity->id, $langcode, fallback: true, depth: 1 );
                $this->content->removed( "custom block {$name} [{$langcode}]" );

                return $content;
            } );
        }
        finally
        {
            $this->inline = $inline;
        }
    }


    /**
     * Tests if the number of shared elements of previous imports differs from the number of content elements.
     *
     * @param string $name Name of the shared elements
     * @param string $lang Pagible language code
     * @param int $count Number of content elements of the custom block
     */
    protected function resized( string $name, string $lang, int $count ): bool
    {
        $expected = $count > 1 ? array_map( fn( $idx ) => $this->elementName( $name, $idx ), range( 1, $count ) ) : ( $count ? [$name] : [] );
        $found = Element::where( 'lang', $lang )
            ->whereIn( 'name', [$name, ...array_map( fn( $idx ) => $this->elementName( $name, $idx ), range( 1, $count + 1 ) )] )->pluck( 'name' )->all();

        return array_diff( $found, $expected ) || array_diff( $expected, $found );
    }


    /**
     * Saves each content element of the custom block as shared element and returns the references to them.
     *
     * @param array{key: string, uuid: string, group: string} $block Block placement
     * @param string $name Name of the shared elements
     * @param string $lang Pagible language code
     * @param array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>} $content Content of the custom block
     * @return array{elements: array<int, array<string, mixed>>, elementIds: array<int, string>} References to the shared elements and their IDs
     */
    protected function store( array $block, string $name, string $lang, array $content ): array
    {
        $refs = self::NO_REFS;
        $count = count( $content['elements'] );

        foreach( $content['elements'] as $idx => $element )
        {
            $id = ( $this->save )( $count > 1 ? $this->elementName( $name, $idx + 1 ) : $name, $lang, $element, $content['fileIds'] );
            $this->saved[$id] = true;

            $refs['elements'][] = ['type' => 'reference', 'refid' => $id, 'group' => $block['group']];
            $refs['elementIds'][] = $id;
        }

        return $refs;
    }


    /**
     * Returns the number of reusable custom blocks with the description in the language.
     *
     * Different blocks with the same description must not share their shared elements. All blocks
     * are counted, also the ones of other domains, so the names don't change if blocks are placed or
     * removed. Untranslated blocks use the description of their default language like in Drupal.
     *
     * @param string $name Block description
     * @param string $langcode Drupal language code
     */
    protected function count( string $name, string $langcode ): int
    {
        if( $this->blockInfos === null )
        {
            $this->blockInfos = [];

            foreach( $this->reader->blockInfos() as $row ) {
                $this->blockInfos[(int) $row->id][$row->default_langcode ? '' : (string) $row->langcode] = mb_strtolower( trim( (string) $row->info ) );
            }
        }

        if( !isset( $this->blockCounts[$langcode] ) )
        {
            $this->blockCounts[$langcode] = [];

            foreach( $this->blockInfos as $infos )
            {
                $info = $infos[$langcode] ?? $infos[''] ?? '';
                $this->blockCounts[$langcode][$info] = ( $this->blockCounts[$langcode][$info] ?? 0 ) + 1;
            }
        }

        return $this->blockCounts[$langcode][mb_strtolower( $name )] ?? 0;
    }


    /**
     * Returns the name of a shared element of a custom block with several content elements.
     *
     * @param string $name Name of the shared elements, e.g. "Contact"
     * @param int $idx Position of the content element starting at 1
     * @return string Name of the shared element, e.g. "Contact 2"
     */
    protected function elementName( string $name, int $idx ): string
    {
        return "{$name} {$idx}";
    }
}
