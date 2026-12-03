<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Aimeos\Cms\Import\Database;
use Illuminate\Support\Collection;


/**
 * Reads the configuration, entities, field values and files of the Drupal database and caches them.
 *
 * Field values of the nodes in import order and of the referenced media and paragraphs are fetched
 * in batches to avoid one query per entity.
 */
class Data
{
    /** Maximum number of cached records of the Drupal readers, see CACHE_SIZE */
    public const MAX_CACHED = 10000;
    /** Maximum number of cached entity and file records by table */
    protected const CACHE_SIZE = self::MAX_CACHED;
    /** Maximum number of nodes or drafts whose field values are fetched together */
    protected const BATCH_SIZE = 500;
    /** Minimum number of fetched IDs removed from the start of a batch list at once because the remaining IDs are moved */
    protected const TRIM_SIZE = 500;



    /** Configuration, field storages and tables of the Drupal database */
    protected Schema $schema;
    /** @var array<string, array<int|string, Collection<int, \stdClass>>> Field rows by table and entity or revision ID */
    protected array $fieldRows = [];
    /** @var array<int|string, \stdClass|null> file_managed records by fid */
    protected array $fileRows = [];
    /** @var array<int, string> URIs of the file_managed records fetched since fetchedUris() was called last */
    protected array $fetchedUris = [];
    /** @var array<string, array<int|string, Collection<int, \stdClass>>> Entity records of all languages by table and column and by ID or UUID */
    protected array $entities = [];
    /** @var array<string, array<int|string, bool>> IDs of the entities whose fields are fetched together by entity type */
    protected array $batch = [];
    /** @var array<string, array<int, int|string>> IDs of the entities whose fields are fetched together in the order they were added by entity type */
    protected array $batchList = [];
    /** @var array<string, int> Number of IDs in the batch list which are already fetched by field table including the removed ones */
    protected array $batchPos = [];
    /** @var array<string, int> Number of IDs removed from the start of the batch list by entity type */
    protected array $batchBase = [];
    /** @var array<string, array<string, bool>> Field tables whose values are fetched in batches by entity type */
    protected array $batchTables = [];
    /** @var array<string, array<int|string, bool>> IDs of the entities whose referenced entities and files aren't fetched yet by field table */
    protected array $pending = [];
    /** @var array<string, array{0: string, 1: string}> Field name and referenced entity type by field table */
    protected array $targets = [];
    /** @var array<string, bool> Field tables of the paragraphs, TRUE for revision tables */
    protected array $paragraphTables = [];
    /** @var array<string, bool> Node field tables, TRUE for revision tables */
    protected array $nodeTables = [];
    /** @var array<int, bool> IDs of the imported nodes whose field values aren't fetched in batches any more */
    protected array $rendered = [];
    /** @var array<int, int> Import order of the nodes as positions by node ID */
    protected array $order = [];
    /** @var array<int, int> Node IDs in import order */
    protected array $sequence = [];
    /** TRUE if the import order has been set by sequence() */
    protected bool $sequenced = false;
    /** @var array<int|string, string> Content types of the imported nodes by node ID */
    protected array $bundles = [];
    /** @var (\Closure(int): bool)|null Returns TRUE for the node IDs which aren't fetched in batches */
    protected ?\Closure $skip = null;
    /** @var array<int, int> Revision IDs of the drafts which are rendered by node ID */
    protected array $revisions = [];
    /** @var array<int, int> Revision IDs of the drafts in import order */
    protected array $draftSequence = [];
    /** @var array<int, int> Node IDs of the drafts by revision ID */
    protected array $draftNodes = [];
    /** @var array<int, int> Positions of the drafts in the import order by revision ID */
    protected array $draftOrder = [];
    /** @var array<string, array<int, array{int, int|string}>> Import positions and revision IDs of the kept drafts by revision table, last one is due first */
    protected array $keptDrafts = [];


    /**
     * Initializes the object.
     *
     * @param Reader $reader Reader for the Drupal database
     * @param string $domain Machine name of the imported Domain Access domain whose configuration overrides are used or empty string for none
     */
    public function __construct( protected Reader $reader, string $domain = '' )
    {
        $this->schema = new Schema( $reader, $domain );
    }


    /**
     * Returns the configuration, field storages and tables of the Drupal database.
     */
    public function schema(): Schema
    {
        return $this->schema;
    }


    /**
     * Executes the function while the fields of the node are read from its draft revision.
     *
     * @template T
     * @param int $nid Node ID
     * @param int|null $vid Revision ID of the draft or NULL for the current revision
     * @param \Closure(): T $fn Function to execute
     * @return T Result of the function
     */
    public function revision( int $nid, ?int $vid, \Closure $fn ): mixed
    {
        // nested calls for the same node restore the revision of the outer call afterwards
        $previous = $this->revisions[$nid] ?? null;

        if( $vid !== null ) {
            $this->revisions[$nid] = $vid;
        }

        try {
            return $fn();
        } finally {
            if( $previous !== null ) {
                $this->revisions[$nid] = $previous;
            } else {
                unset( $this->revisions[$nid] );
            }
        }
    }


    /**
     * Returns the revision ID of the draft of the node which is rendered.
     *
     * @param int $nid Node ID
     * @return int|null Revision ID or NULL if the current revision is rendered
     */
    protected function vid( int $nid ): ?int
    {
        return $this->revisions[$nid] ?? null;
    }


    /**
     * Returns the field rows of the node or of its draft revision if the draft is rendered.
     *
     * @param string $field Field name, e.g. "body"
     * @param int $nid Node ID
     * @param string $langcode Drupal language code
     * @param bool $fallback TRUE to return the rows of another language if none exist for the language
     * @return Collection<int, \stdClass>
     */
    public function nodeValues( string $field, int $nid, string $langcode, bool $fallback = false ): Collection
    {
        $vid = $this->vid( $nid );

        return $this->fieldValues( 'node', $field, $vid ?? $nid, $langcode, $fallback, revision: $vid !== null );
    }


    /**
     * Sets the import order of the nodes whose field values are fetched together.
     *
     * @param array<int, int> $sequence Node IDs in import order
     * @param (\Closure(int): bool)|null $skip Returns TRUE for the node IDs which aren't rendered
     * @param array<int|string, string> $bundles Content types of the nodes by node ID to fetch only the field values of nodes having the field
     */
    public function sequence( array $sequence, ?\Closure $skip = null, array $bundles = [] ): void
    {
        $this->sequence = array_values( $sequence );
        $this->order = array_flip( $this->sequence );
        $this->sequenced = true;
        $this->keptDrafts = [];
        $this->bundles = $bundles;
        $this->skip = $skip;
    }


    /**
     * Returns the ID of the node and the IDs of the next nodes in the import order which are still pending.
     *
     * @param int $nid Node ID
     * @param int $count Maximum number of node IDs
     * @param \Closure(int): bool $pending Returns TRUE for the node IDs which aren't imported yet
     * @return array<int, int> Node IDs, the given one first
     */
    public function next( int $nid, int $count, \Closure $pending ): array
    {
        $nids = [$nid];
        $pos = $this->order[$nid] ?? null;

        for( $idx = $pos === null ? PHP_INT_MAX : $pos + 1, $len = count( $this->sequence ); $idx < $len && count( $nids ) < $count; $idx++ )
        {
            if( $pending( $id = $this->sequence[$idx] ) ) {
                $nids[] = $id;
            }
        }

        return $nids;
    }


    /**
     * Sets the draft revisions of the nodes whose field values are fetched together.
     *
     * Must be called after sequence() because the drafts are fetched in the import order of their nodes.
     *
     * @param array<int, array<int, int>> $vids Revision IDs of the drafts by node ID
     * @throws \LogicException If sequence() hasn't been called before
     */
    public function drafts( array $vids ): void
    {
        if( !$this->sequenced ) {
            throw new \LogicException( 'The import order of the nodes must be set by sequence() before the drafts' );
        }

        $this->draftNodes = [];

        foreach( $this->sequence as $nid )
        {
            foreach( $vids[$nid] ?? [] as $vid ) {
                $this->draftNodes[$vid] = $nid;
            }
        }

        $this->draftSequence = array_keys( $this->draftNodes );
        $this->draftOrder = array_flip( $this->draftSequence );
        $this->keptDrafts = [];
    }


    /**
     * Remembers the revisions of the entities to fetch their field values together.
     *
     * @param string $entityType Entity type ID, e.g. "block_content"
     * @param array<int, int> $vids Revision IDs
     */
    public function prefetchRevisions( string $entityType, array $vids ): void
    {
        $this->addBatch( "{$entityType}:revision", array_values( array_unique( array_filter( $vids ) ) ) );
    }


    /**
     * Returns the record of an entity in the given language, its default language or any language.
     *
     * @param string $table Base or data table of the entity type
     * @param string $column ID or UUID column
     * @param int|string $value ID or UUID of the entity
     * @param string $langcode Drupal language code for data tables with translations
     */
    public function entity( string $table, string $column, int|string $value, string $langcode = '' ): ?\stdClass
    {
        $this->prefetch( $table, $column, [$value] );
        $rows = $this->entities["{$table}:{$column}"][$value] ?? Collection::make();

        return $rows->first( fn( $row ) => ( $row->langcode ?? '' ) === $langcode )
            ?? $rows->first( fn( $row ) => !empty( $row->default_langcode ) )
            ?? $rows->first();
    }


    /**
     * Fetches the records of the entities in all languages which aren't fetched yet.
     *
     * @param string $table Base or data table of the entity type
     * @param string $column ID or UUID column
     * @param array<int, int|string> $values IDs or UUIDs of the entities
     */
    public function prefetch( string $table, string $column, array $values ): void
    {
        $key = "{$table}:{$column}";
        $values = array_values( array_unique( array_filter( $values, fn( $value ) => !empty( $value ) && !isset( $this->entities[$key][$value] ) ) ) );

        if( !$values ) {
            return;
        }

        $rows = $this->schema->hasTable( $table )
            ? Database::chunked( $values, fn( $chunk ) => $this->reader->entities( $table, $column, $chunk ) )->groupBy( $column )
            : Collection::make();

        foreach( $values as $value ) {
            $this->entities[$key][$value] = Collection::make( $rows->get( $value ) ?? [] );
        }

        $this->entities[$key] = $this->limit( $this->entities[$key], count( $values ) );
    }


    /**
     * Returns the IDs or UUIDs of the entities whose records are fetched and cached.
     *
     * @param string $table Base or data table of the entity type
     * @param string $column ID or UUID column
     * @return array<int, int|string> IDs or UUIDs of the entities
     */
    public function prefetched( string $table, string $column ): array
    {
        return array_keys( $this->entities["{$table}:{$column}"] ?? [] );
    }


    /**
     * Removes the oldest records from the cache if it contains too many records.
     *
     * Removed records are fetched again if they are required later.
     *
     * @template T
     * @param array<int|string, T> $cache Cached records in the order they were added
     * @param int $added Number of records added last which are kept
     * @return array<int|string, T> Remaining records
     */
    protected function limit( array $cache, int $added ): array
    {
        return Database::limit( $cache, static::CACHE_SIZE, $added );
    }


    /**
     * Fetches the entities and files referenced by the field rows fetched since the last call for the field table.
     *
     * Media and paragraph entities are also remembered to fetch their fields together.
     *
     * @param string $table Field table, e.g. "node__field_image"
     * @param string $field Field name, e.g. "field_image"
     * @param string $target Referenced entity type, e.g. "media", or "file" for image and file fields
     * @param bool $revisions TRUE to fetch the referenced paragraph revisions too, e.g. for drafts
     */
    public function prefetchTargets( string $table, string $field, string $target, bool $revisions = false ): void
    {
        $this->targets[$table] = [$field, $target];

        if( empty( $this->pending[$table] ) ) {
            return;
        }

        // only the rows fetched since the last call, the targets of the others are already fetched
        $rows = Collection::make( $this->fetchedRows( $table ) )->collapse();
        $ids = $rows->pluck( $field . '_target_id' )->map( fn( $id ) => (int) $id )->filter()->unique()->values()->all();

        if( $revisions && $target === 'paragraph' )
        {
            $vids = $rows->pluck( $field . '_target_revision_id' )->map( fn( $id ) => (int) $id )->filter()->unique()->values()->all();
            $this->prefetch( 'paragraphs_item_revision_field_data', 'revision_id', $vids );
            $this->prefetchRevisions( 'paragraph', $vids );
        }

        // the names of the media and the status of the blocks are in the data tables
        if( $target === 'media' ) {
            $this->prefetch( 'media_field_data', 'mid', $ids );
        } elseif( $target === 'block_content' ) {
            $this->prefetch( 'block_content_field_data', 'id', $ids );
        }

        if( in_array( $target, ['media', 'paragraph'], true ) ) {
            $this->addBatch( $target, $ids );
        }

        match( $target ) {
            'file' => $this->prefetchFiles( $ids ),
            'media' => $this->prefetch( 'media', 'mid', $ids ),
            'node' => $this->prefetch( 'node_field_data', 'nid', $ids ),
            'paragraph' => $this->prefetch( 'paragraphs_item_field_data', 'id', $ids ),
            'block_content' => $this->prefetch( 'block_content', 'id', $ids ),
            'taxonomy_term' => $this->prefetch( 'taxonomy_term_field_data', 'tid', $ids ),
            default => null,
        };
    }


    /**
     * Returns the field rows fetched from the field table since the last call for the table.
     *
     * @param string $table Field table, e.g. "node__body"
     * @return array<int|string, Collection<int, \stdClass>> Field rows by entity or revision ID
     */
    public function fetchedRows( string $table ): array
    {
        $rows = array_intersect_key( $this->fieldRows[$table] ?? [], $this->pending[$table] ?? [] );
        unset( $this->pending[$table] );

        return $rows;
    }


    /**
     * Fetches the media entities embedded into texts and remembers them to fetch their fields together.
     *
     * @param array<int, string> $uuids UUIDs of the media entities
     * @param array<int, int> $mids IDs of the media entities
     */
    public function prefetchMedia( array $uuids, array $mids = [] ): void
    {
        $this->prefetch( 'media', 'uuid', $uuids );
        $this->prefetch( 'media', 'mid', $mids );

        $mids = array_values( array_unique( array_filter( array_merge( $mids, $this->idsOf( 'media:uuid', $uuids, 'mid' ) ) ) ) );
        $this->prefetch( 'media_field_data', 'mid', $mids );
        $this->addBatch( 'media', $mids );
    }


    /**
     * Fetches the reusable content blocks placed into layouts and remembers them to fetch their fields together.
     *
     * @param array<int, string> $uuids UUIDs of the content blocks
     */
    public function prefetchBlocks( array $uuids ): void
    {
        $this->prefetch( 'block_content', 'uuid', $uuids );
        $this->addBatch( 'block_content', array_values( array_unique( array_filter( $this->idsOf( 'block_content:uuid', $uuids, 'id' ) ) ) ) );
    }


    /**
     * Returns the IDs of the fetched entities with the given column values.
     *
     * @param string $key Table and column of the fetched entities, e.g. "media:uuid"
     * @param array<int, int|string> $values Values of the column, e.g. UUIDs
     * @param string $column ID column of the entities, e.g. "mid"
     * @return array<int, int> Entity IDs in the order of the values
     */
    protected function idsOf( string $key, array $values, string $column ): array
    {
        $ids = [];

        foreach( $values as $value )
        {
            foreach( $this->entities[$key][$value] ?? [] as $row ) {
                $ids[] = (int) $row->{$column};
            }
        }

        return $ids;
    }


    /**
     * Adds the entities to the ones whose field values are fetched together.
     *
     * @param string $entityType Entity type ID, e.g. "media"
     * @param array<int, int> $ids Entity IDs
     */
    protected function addBatch( string $entityType, array $ids ): void
    {
        foreach( $ids as $id )
        {
            if( !isset( $this->batch[$entityType][$id] ) ) {
                $this->batch[$entityType][$id] = true;
                $this->batchList[$entityType][] = $id;
            }
        }
    }


    /**
     * Fetches the nodes and files embedded into texts and the files linked in texts.
     *
     * @param array<int, string> $nodeUuids UUIDs of the embedded nodes
     * @param array<int, int> $nids IDs of the embedded nodes
     * @param array<int, string> $fileUuids UUIDs of the embedded files
     * @param array<int, int> $fids IDs of the embedded files
     * @param array<int, string> $uris URIs of the linked files, e.g. "public://doc.pdf"
     */
    public function prefetchEmbeds( array $nodeUuids, array $nids, array $fileUuids, array $fids, array $uris ): void
    {
        $this->prefetch( 'node', 'uuid', $nodeUuids );
        $this->prefetch( 'node', 'nid', $nids );
        $nids = array_merge( $nids, $this->idsOf( 'node:uuid', $nodeUuids, 'nid' ) );

        // the titles and status of the embedded nodes are in the data table
        $this->prefetch( 'node_field_data', 'nid', $nids );
        $this->prefetch( 'file_managed', 'uuid', $fileUuids );
        $this->prefetch( 'file_managed', 'fid', $fids );
        $this->prefetch( 'file_managed', 'uri', $uris );

        // the permanent file records are fetched together instead of one by one while importing
        $files = [];

        foreach( ['uuid' => $fileUuids, 'fid' => $fids, 'uri' => $uris] as $column => $values ) {
            array_push( $files, ...$this->idsOf( "file_managed:{$column}", $values, 'fid' ) );
        }

        $this->prefetchFiles( array_values( array_unique( $files ) ) );
    }


    /**
     * Fetches the file_managed records of the files which aren't fetched yet.
     *
     * @param array<int, int> $fids File IDs
     */
    public function prefetchFiles( array $fids ): void
    {
        $fids = array_values( array_filter( $fids, fn( $fid ) => !array_key_exists( $fid, $this->fileRows ) ) );

        if( !$fids ) {
            return;
        }

        $rows = $this->reader->files( $fids )->keyBy( 'fid' );

        foreach( $fids as $fid )
        {
            if( $row = $rows->get( $fid ) ) {
                $this->fetchedUris[] = (string) ( $row->uri ?? '' );
            }

            $this->fileRows[$fid] = $row;
        }

        $this->fileRows = $this->limit( $this->fileRows, count( $fids ) );
        // the URIs of files which are never imported aren't kept forever
        $this->fetchedUris = array_values( $this->limit( $this->fetchedUris, static::CACHE_SIZE ) );
    }


    /**
     * Returns the URIs of the file_managed records fetched since the last call, so their files can be looked up at once.
     *
     * @return array<int, string> Drupal file URIs, e.g. "public://image.png"
     */
    public function fetchedUris(): array
    {
        $uris = $this->fetchedUris;
        $this->fetchedUris = [];

        return $uris;
    }


    /**
     * Returns the field rows of the entity or revision in the given language ordered by delta.
     *
     * Rows of untranslatable fields exist for each language, "und" and "zxx" rows are used for all languages.
     *
     * @param string $entityType Entity type ID, e.g. "node"
     * @param string $field Field name, e.g. "body"
     * @param int|string $id Entity ID or revision ID if $revision is TRUE
     * @param string $langcode Drupal language code
     * @param bool $fallback TRUE to return the rows of another language if none exist for the language
     * @param bool $revision TRUE to fetch the rows of the given revision ID
     * @return Collection<int, \stdClass>
     */
    public function fieldValues( string $entityType, string $field, int|string $id, string $langcode, bool $fallback = false, bool $revision = false ): Collection
    {
        $table = $this->schema->fieldTable( $entityType, $field, $revision );
        $column = $revision ? 'revision_id' : 'entity_id';

        if( !isset( $this->fieldRows[$table][$id] ) )
        {
            if( !$this->schema->hasTable( $table ) ) {
                return Collection::make();
            }

            // fields of all nodes and of the referenced media and paragraphs are fetched at once to avoid one query per entity
            $ids = match( true ) {
                $revision && $entityType === 'node' => $this->draftBatch( $table, $field, (int) $id ),
                $revision && isset( $this->batch["{$entityType}:revision"][$id] ) => $this->batched( "{$entityType}:revision", $table, $id ),
                $revision => [$id],
                $entityType === 'node' => $this->nodeBatch( $table, $field, (int) $id ),
                isset( $this->batch[$entityType][$id] ) => $this->batched( $entityType, $table, $id ),
                default => [$id],
            };
            $ids = array_values( array_filter( $ids, fn( $key ) => $key === $id || !isset( $this->fieldRows[$table][$key] ) ) );
            $rows = Database::chunked( $ids, fn( $chunk ) => $this->reader->fieldRows( $entityType, $field, $chunk, $column ) )->groupBy( $column );

            foreach( $ids as $key ) {
                $this->fieldRows[$table][$key] = Collection::make( $rows->get( $key ) ?? [] );
                $this->pending[$table][$key] = true;
            }

            if( $entityType === 'node' ) {
                $this->nodeTables[$table] = $revision;
                unset( $this->keptDrafts[$table] );
            } elseif( $entityType === 'paragraph' ) {
                $this->paragraphTables[$table] = $revision;
            } else {
                // values of media, blocks and terms aren't removed with the node because they are shared
                $kept = $this->limit( $this->fieldRows[$table], count( $ids ) );
                // the paragraphs of removed values, e.g. of blocks, belong to them and are removed too
                $this->release( $table, array_diff_key( $this->fieldRows[$table], $kept ) );
                $this->fieldRows[$table] = $kept;
            }
        }

        $list = $this->fieldRows[$table][$id] ?? Collection::make();
        $rows = $list->where( 'langcode', $langcode );

        if( $rows->isEmpty() ) {
            $rows = $list->whereIn( 'langcode', Languages::NEUTRAL );
        }

        if( $rows->isEmpty() && $fallback && ( $first = $list->first() ) ) {
            $rows = $list->where( 'langcode', $first->langcode ?? '' );
        }

        return $rows->values();
    }


    /**
     * Returns the IDs of the entities whose field values are fetched together with the given entity.
     *
     * Only the IDs added to the batch since the last fetch from the field table are returned
     * because the field values of the others are already fetched.
     *
     * @param string $entityType Entity type ID, e.g. "paragraph"
     * @param string $table Field table, e.g. "paragraph__field_text"
     * @param int|string $id ID of the entity whose field values are required
     * @return array<int, int|string> Entity IDs
     */
    protected function batched( string $entityType, string $table, int|string $id ): array
    {
        $list = $this->batchList[$entityType] ?? [];
        $base = $this->batchBase[$entityType] ?? 0;
        $ids = array_slice( $list, max( ( $this->batchPos[$table] ?? $base ) - $base, 0 ) );
        $ids = array_values( array_unique( [$id, ...array_filter( $ids, fn( $key ) => isset( $this->batch[$entityType][$key] ) )] ) );

        $this->batchPos[$table] = $base + count( $list );
        $this->batchTables[$entityType][$table] = true;
        $this->trimBatch( $entityType );

        return $ids;
    }


    /**
     * Removes the IDs from the batch list whose values are fetched from all field tables of the entity type.
     *
     * Field tables used later fetch the values of the removed entities one by one if required.
     * Field tables which are rarely used skip the IDs more than CACHE_SIZE behind the end of the
     * list, so the list doesn't keep all IDs.
     *
     * @param string $entityType Entity type ID, e.g. "media"
     */
    protected function trimBatch( string $entityType ): void
    {
        $base = $this->batchBase[$entityType] ?? 0;
        $start = $base + count( $this->batchList[$entityType] ?? [] ) - static::CACHE_SIZE;

        foreach( array_keys( $this->batchTables[$entityType] ?? [] ) as $table ) {
            $this->batchPos[$table] = max( $this->batchPos[$table] ?? $base, $start );
        }

        $fetched = min( array_map( fn( $table ) => $this->batchPos[$table] ?? $base, array_keys( $this->batchTables[$entityType] ?? [] ) ) ?: [$base] ) - $base;

        // removed in larger blocks because the remaining IDs are moved
        if( $fetched < static::TRIM_SIZE ) {
            return;
        }

        foreach( array_splice( $this->batchList[$entityType], 0, $fetched ) as $key ) {
            unset( $this->batch[$entityType][$key] );
        }

        $this->batchBase[$entityType] = $base + $fetched;
    }


    /**
     * Returns the IDs of the nodes whose field values are fetched together with the given node.
     *
     * The next nodes in the import order are fetched which aren't rendered, fetched yet or skipped,
     * e.g. unchanged nodes with the --since option because they aren't rendered. Nodes whose content type has the field
     * are fetched together and nodes whose content type doesn't have the field according to the configuration are
     * fetched together too. Nodes which are already rendered, e.g. embedded into other nodes, are fetched alone.
     *
     * @param string $table Field table, e.g. "node__body"
     * @param string $field Field name, e.g. "body"
     * @param int $nid ID of the node whose field values are required
     * @return array<int, int> Node IDs
     */
    protected function nodeBatch( string $table, string $field, int $nid ): array
    {
        if( ( $pos = $this->order[$nid] ?? null ) === null || isset( $this->rendered[$nid] ) ) {
            return [$nid];
        }

        return $this->lookAhead( $this->sequence, $pos, $table, $field, $nid, fn( int $id ) => $id );
    }


    /**
     * Returns the revision IDs of the drafts whose field values are fetched together with the given draft.
     *
     * Like nodeBatch(), the drafts of the next nodes in the import order are fetched which aren't
     * rendered, fetched yet or skipped and whose content type has the field or not like the given one.
     *
     * @param string $table Field revision table, e.g. "node_revision__body"
     * @param string $field Field name, e.g. "body"
     * @param int $vid Revision ID of the draft whose field values are required
     * @return array<int, int> Revision IDs
     */
    protected function draftBatch( string $table, string $field, int $vid ): array
    {
        if( ( $pos = $this->draftOrder[$vid] ?? null ) === null ) {
            return [$vid];
        }

        return $this->lookAhead( $this->draftSequence, $pos, $table, $field, $vid, fn( int $id ) => $this->draftNodes[$id] );
    }


    /**
     * Returns the ID and the IDs after it in the order whose field values are fetched together.
     *
     * The IDs of nodes which are rendered, fetched yet or skipped are left out like the ones whose
     * content type has the field if the content type of the node of the given ID doesn't have it and vice versa.
     *
     * @param array<int, int> $sequence Node or revision IDs in import order
     * @param int $pos Position of the ID in the import order
     * @param string $table Field table, e.g. "node__body"
     * @param string $field Field name, e.g. "body"
     * @param int $id Node or revision ID whose field values are required
     * @param \Closure(int): int $nid Returns the node ID of a node or revision ID
     * @return array<int, int> Node or revision IDs
     */
    protected function lookAhead( array $sequence, int $pos, string $table, string $field, int $id, \Closure $nid ): array
    {
        $ids = [$id];
        $lacks = $this->lacksField( $nid( $id ), $field );

        for( $idx = $pos + 1, $len = count( $sequence ); $idx < $len && count( $ids ) < static::BATCH_SIZE; $idx++ )
        {
            $next = $sequence[$idx];
            $node = $nid( $next );

            if( !isset( $this->rendered[$node] ) && !isset( $this->fieldRows[$table][$next] ) && ( $this->skip === null || !( $this->skip )( $node ) )
                && $this->lacksField( $node, $field ) === $lacks
            ) {
                $ids[] = $next;
            }
        }

        return $ids;
    }


    /**
     * Tests if the content type of the node doesn't have the configurable field according to the configuration.
     *
     * @param int $nid Node ID
     * @param string $field Field name, e.g. "body"
     */
    protected function lacksField( int $nid, string $field ): bool
    {
        if( !isset( $this->bundles[$nid] ) || !( $fields = $this->schema->entityFields( 'node', $this->bundles[$nid] ) ) ) {
            return false;
        }

        return !in_array( $field, $fields, true ) && isset( $this->schema->configs()["field.storage.node.{$field}"] );
    }


    /**
     * Removes the field values of the imported node to limit the memory usage.
     *
     * The values are fetched again if they are required later.
     */
    public function forget( int $nid ): void
    {
        $this->rendered[$nid] = true;

        $pos = $this->order[$nid] ?? null;

        foreach( $this->nodeTables as $table => $revision )
        {
            if( $revision )
            {
                $rows = $this->dueDrafts( $table, $pos );

                $this->release( $table, $rows );
                $this->fieldRows[$table] = array_diff_key( $this->fieldRows[$table] ?? [], $rows );
                $this->pending[$table] = array_diff_key( $this->pending[$table] ?? [], $rows );

                if( $pos !== null && !isset( $this->keptDrafts[$table] ) )
                {
                    // the kept drafts are ordered once, so the next nodes don't check all of them again
                    $kept = [];

                    foreach( array_keys( $this->fieldRows[$table] ) as $vid ) {
                        $kept[] = [$this->order[$this->draftNodes[$vid] ?? 0] ?? -1, $vid];
                    }

                    rsort( $kept );
                    $this->keptDrafts[$table] = $kept;
                }
            }
            else
            {
                $this->release( $table, [$this->fieldRows[$table][$nid] ?? []] );
                unset( $this->fieldRows[$table][$nid], $this->pending[$table][$nid] );
            }
        }
    }


    /**
     * Returns the field rows of the revisions which aren't required after importing the node at the given position.
     *
     * Drafts of the next nodes fetched together with the ones of this node are kept.
     *
     * @param string $table Field revision table
     * @param int|null $pos Import position of the node or NULL if it isn't part of the import order
     * @return array<int|string, Collection<int, \stdClass>> Field rows by revision ID
     */
    protected function dueDrafts( string $table, ?int $pos ): array
    {
        if( $pos === null || !isset( $this->keptDrafts[$table] ) )
        {
            unset( $this->keptDrafts[$table] );

            return array_filter( $this->fieldRows[$table] ?? [], fn( $vid ) => $pos === null || !isset( $this->draftNodes[$vid] )
                || ( $this->order[$this->draftNodes[$vid]] ?? -1 ) <= $pos, ARRAY_FILTER_USE_KEY );
        }

        $rows = [];

        while( ( $last = end( $this->keptDrafts[$table] ) ) && $last[0] <= $pos )
        {
            array_pop( $this->keptDrafts[$table] );
            $rows[$last[1]] = $this->fieldRows[$table][$last[1]] ?? Collection::make();
        }

        return $rows;
    }


    /**
     * Removes the field values and records of the paragraphs referenced by the field rows including nested paragraphs.
     *
     * Paragraphs belong to the entity referencing them, so they aren't used by other nodes.
     *
     * @param string $table Field table of the rows
     * @param iterable<int|string, iterable<int, \stdClass>> $rows Field rows grouped by entity ID
     */
    protected function release( string $table, iterable $rows ): void
    {
        [$field, $target] = $this->targets[$table] ?? ['', ''];

        if( $target !== 'paragraph' ) {
            return;
        }

        foreach( $rows as $list )
        {
            foreach( $list as $row )
            {
                if( !( $id = (int) ( $row->{$field . '_target_id'} ?? 0 ) ) ) {
                    continue;
                }

                // the values of rendered paragraph revisions are stored by revision ID
                $vid = (int) ( $row->{$field . '_target_revision_id'} ?? 0 );

                unset( $this->batch['paragraph'][$id], $this->entities['paragraphs_item_field_data:id'][$id] );
                unset( $this->batch['paragraph:revision'][$vid], $this->entities['paragraphs_item_revision_field_data:revision_id'][$vid] );

                foreach( $this->paragraphTables as $ptable => $revision )
                {
                    $key = $revision ? $vid : $id;

                    if( isset( $this->fieldRows[$ptable][$key] ) )
                    {
                        $children = $this->fieldRows[$ptable][$key];
                        unset( $this->fieldRows[$ptable][$key], $this->pending[$ptable][$key] );
                        $this->release( $ptable, [$children] );
                    }
                }
            }
        }
    }


    /**
     * Returns the file_managed record of the file ID.
     */
    public function fileRow( int $fid ): ?\stdClass
    {
        $this->prefetchFiles( [$fid] );
        return $this->fileRows[$fid] ?? null;
    }
}
