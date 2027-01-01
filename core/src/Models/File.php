<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Models;

use Aimeos\Cms\Database\Factories\FileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Aimeos\Cms\Casts\AsString;
use Aimeos\Cms\Concerns\FilePreviews;
use Aimeos\Cms\Concerns\StoresFiles;
use Aimeos\Cms\Concerns\Referenced;
use Aimeos\Cms\Jobs\DeleteFilePaths;
use Aimeos\Cms\ContentType;
use Aimeos\Cms\FileStorage;
use Aimeos\Cms\Validation;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Aimeos\Cms\DB;
use Aimeos\Cms\Tenancy;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;


/**
 * File model
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $disk
 * @property string $mime
 * @property string|null $lang
 * @property string $name
 * @property string $tag
 * @property string|null $path
 * @property mixed $previews
 * @property int $kbytes
 * @property \stdClass $description
 * @property \stdClass $transcription
 * @property \stdClass|null $meta
 * @property string $editor
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $latest_id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PageView> $bypages
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Element> $byelements
 * @method static \Illuminate\Database\Eloquent\Builder<static> withoutTenancy()
 */
class File extends Base
{
    /** @use HasFactory<FileFactory> */
    use HasFactory;
    use FilePreviews;
    use StoresFiles;
    use Referenced;

    public const PERM = ContentType::File->value;
    protected const PRUNE_SIZE = 100;

    /** @var list<string> Columns required for removing the files from the storage */
    public const PURGE_COLUMNS = ['path', 'previews'];

    /** @var list<string> Columns for eager-loading file relations */
    public const SELECT_COLUMNS = [
        'cms_files.id', 'cms_files.tenant_id', 'cms_files.latest_id', 'disk', 'name', 'tag', 'mime', 'path',
        'previews', 'description', 'transcription', 'meta', 'created_at',
    ];


    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tenant_id' => '',
        'disk' => 'public',
        'mime' => '',
        'lang' => null,
        'name' => '',
        'tag' => '',
        'path' => '',
        'previews' => '{}',
        'kbytes' => 0,
        'description' => '{}',
        'transcription' => '{}',
        'meta' => '{}',
        'editor' => '',
    ];

    /**
     * The automatic casts for the attributes.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'disk' => 'string',
        'name' => AsString::class,
        'tag' => AsString::class,
        'previews' => 'object',
        'kbytes' => 'integer',
        'description' => 'object',
        'transcription' => 'object',
        'meta' => 'object',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'transcription',
        'description',
        'meta',
        'name',
        'lang',
        'tag',
    ];

    /**
     * The attributes that are return by toArray()
     *
     * @var list<string>
     */
    protected $visible = [
        'disk',
        'lang',
        'name',
        'mime',
        'path',
        'tag',
        'previews',
        'description',
        'transcription',
        'meta',
    ];

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'cms_files';


    /**
     * Returns the text content of the file.
     *
     * @return string Text content
     */
    public function __toString() : string
    {
        $parts = [$this->tag ?? '', $this->name ?? ''];

        foreach( [$this->description, $this->transcription] as $texts ) {
            foreach( (array) $texts as $lang => $value ) {
                $parts[] = $lang . ":\n" . $value;
            }
        }

        return trim( implode( "\n", $parts ) );
    }


    /**
     * Saves the new file with its first draft version.
     *
     * @param string $editor Name of the editor
     * @return static Saved file
     */
    public function add( string $editor ) : static
    {
        $this->editor = $editor;

        // Saves the file with its draft version so the draft (latest=true) row is indexed
        $this->draft( [
            'lang' => $this->lang,
            'editor' => $editor,
            ...self::snapshot( $this->toArray() ),
        ], [] );

        return $this;
    }


    /**
     * Get all (shared) content elements referencing the file.
     *
     * @return BelongsToMany<Element, $this> Eloquent relationship to the element referencing the file
     */
    public function byelements() : BelongsToMany
    {
        return $this->belongsToMany( Element::class, 'cms_element_file' )
            ->select('id', 'type', 'name' );
    }


    /**
     * Returns the values for public JSON output like the JSON:API and the results of its actions.
     *
     * The meta data can contain internal values of extensions, e.g. where a photo was taken, so it's only part of toArray(),
     * which the versions are created from.
     *
     * @return array<string, mixed> Visible attributes without meta data
     */
    public function jsonSerialize() : array
    {
        return array_diff_key( parent::jsonSerialize(), ['meta' => true] );
    }


    /**
     * Get the prunable model query.
     *
     * @return Builder<static> Eloquent query builder instance for pruning
     */
    public function prunable() : Builder
    {
        return static::expired()
            ->select( 'id', 'tenant_id', 'path', 'previews', 'deleted_at' )
            // model:prune runs outside the tenant of the file, references of trashed items keep the file too
            ->whereDoesntHave( 'byversions', fn( $q ) => $q->withoutGlobalScopes() )
            ->whereDoesntHave( 'bypages', fn( $q ) => $q->withoutGlobalScopes() )
            ->whereDoesntHave( 'byelements', fn( $q ) => $q->withoutGlobalScopes() );
    }


    /**
     * Removes the unused file and its stored paths while the storage of its tenant is locked.
     *
     * @return bool|null TRUE if the file has been deleted, FALSE if it's in use again
     */
    public function prune() : ?bool
    {
        return FileStorage::storageLock( (string) $this->tenant_id, function() {
            // the file may have been referenced again since it has been selected
            if( !$this->prunable()->withTrashed()->whereKey( $this->id )->exists() ) {
                return false;
            }

            // versions and stored paths of the file
            self::purgeMany( (string) $this->tenant_id, $this->newCollection( [$this] ) );
            return $this->forceDelete();
        } );
    }


    /**
     * Permanently deletes the locked files including their versions and queues the storage cleanup.
     *
     * @param EloquentCollection<int, covariant Base> $items Files
     */
    public static function forceDeleteMany( EloquentCollection $items ) : void
    {
        self::purgeMany( Tenancy::value(), $items );
        parent::forceDeleteMany( $items );
    }


    /**
     * Executes the callback while the storage of the tenant is locked.
     *
     * @template T
     * @param \Closure(): T $fcn Callback to execute
     * @return T Result of the callback
     */
    public static function locked( \Closure $fcn ) : mixed
    {
        return FileStorage::storageLock( Tenancy::value(), $fcn );
    }


    /**
     * Deletes all versions and queues storage cleanup for a locked file batch.
     *
     * @param Collection<int, covariant Base> $files
     */
    protected static function purgeMany( string $tenant, Collection $files ) : void
    {
        /** @var array<string> $ids */
        $ids = $files->pluck( 'id' )->all();
        // the versions mostly use the same paths as their files, so they are removed together
        $paths = self::paths( $files );

        do
        {
            $versions = Version::withoutTenancy()->select( 'id', 'data' )
                ->where( 'tenant_id', $tenant )
                ->whereIn( 'versionable_id', $ids )
                ->where( 'versionable_type', File::class )
                ->orderBy( 'id' )->limit( DB::IN_SIZE )->get();

            if( !$versions->isEmpty() ) {
                Version::withoutTenancy()->where( 'tenant_id', $tenant )
                    ->whereIn( 'id', $versions->modelKeys() )->delete();
                $paths = $paths->concat( self::paths( $versions->pluck( 'data' ) ) )->unique();
            }
        }
        while( $versions->count() === DB::IN_SIZE );

        self::deletePaths( $paths, $tenant );
    }


    /**
     * Splits file version fields into indexed data and auxiliary texts like descriptions and transcriptions.
     *
     * @param array<string, mixed> $data File version fields
     * @return array{data: array<string, mixed>, aux: array<string, mixed>}
     */
    public static function snapshot( array $data ) : array
    {
        $aux = array_flip( ['description', 'transcription'] );
        $skip = $aux + ['disk' => true];

        return [
            'data' => array_diff_key( $data, $skip ),
            'aux' => array_intersect_key( $data, $aux ),
        ];
    }


    /**
     * Returns the searchable data for the file.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return $this->searchableVersion( ['name', 'tag', 'mime', 'description', 'transcription', 'deleted_at', 'latest_id'], ['mime', 'tag'] );
    }


    /**
     * Returns the KiB of the stored files of the current tenant for checking the storage quota.
     *
     * Includes trashed files and the files of older versions which haven't been pruned yet.
     *
     * @return int KiB of all stored files
     */
    public static function usage() : int
    {
        return (int) static::withTrashed()->sum( 'kbytes' );
    }


    /**
     * Interact with the "description" property.
     *
     * @return Attribute<mixed, mixed> Eloquent attribute for the "description" property
     */
    protected function description(): Attribute
    {
        return Attribute::make(
            set: fn( $value ) => json_encode( $value ),
        );
    }


    /**
     * Deletes storage paths after the surrounding database transaction commits.
     *
     * @param Collection<array-key, non-empty-string> $paths Unique paths and URLs returned by paths()
     * @param string $tenant Tenant ID owning the storage namespace
     */
    protected static function deletePaths( Collection $paths, string $tenant ) : void
    {
        foreach( $paths->reject( fn( $path ) => str_starts_with( $path, 'http' ) )->chunk( 100 ) as $chunk ) {
            DB::connection()->afterCommit( fn() => FileStorage::deferStorage( $tenant,
                fn() => DeleteFilePaths::dispatch( $tenant, $chunk->all() ),
            ) );
        }
    }


    /**
     * Returns the unique storage paths and URLs of files or file version data.
     *
     * @param iterable<mixed> $items Files or file version data objects
     * @return Collection<int, non-empty-string> Paths and URLs of the files and their previews
     */
    protected static function paths( iterable $items ) : Collection
    {
        return collect( $items )
            ->flatMap( fn( $item ) => [$item->path ?? null, ...(array) ( $item->previews ?? [] )] )
            ->filter( fn( $path ) => is_string( $path ) && $path !== '' )
            ->unique()->values();
    }


    /**
     * Returns the callback removing a chunk of stale versions and their stored files no longer used.
     *
     * @param string $tenant Tenant ID
     * @param array<string> $ids File IDs
     * @param array<string> $keep IDs of the versions which are kept
     * @return \Closure(array<string>): void
     */
    protected static function pruner( string $tenant, array $ids, array $keep ) : \Closure
    {
        $paths = self::paths( Version::withoutTenancy()->where( 'tenant_id', $tenant )
            ->whereIn( 'id', $keep )->get( ['id', 'data'] )->pluck( 'data' )
            ->concat( File::withoutTenancy()->withTrashed()->where( 'tenant_id', $tenant )
                ->whereIn( 'id', $ids )->get( ['id', 'path', 'previews'] ) ) );

        return function( array $chunk ) use ( $paths, $tenant )
        {
            $drop = Version::withoutTenancy()->where( 'tenant_id', $tenant )
                ->whereIn( 'id', $chunk )->get( ['id', 'data'] );

            if( $drop->isEmpty() ) {
                return;
            }

            Version::withoutTenancy()->where( 'tenant_id', $tenant )
                ->whereIn( 'id', $drop->modelKeys() )->delete();
            self::deletePaths( self::paths( $drop->pluck( 'data' ) )->diff( $paths ), $tenant );
        };
    }


    /**
     * Interact with the "meta" property.
     *
     * Validates the built-in meta data for all writers, e.g. resources, imports and publishing versions.
     * The values of extensions are validated by the resources when they are added or changed.
     *
     * @return Attribute<mixed, mixed> Eloquent attribute for the "meta" property
     */
    protected function meta(): Attribute
    {
        return Attribute::make(
            set: fn( $value ) => json_encode( Validation::fileMeta( $value ), JSON_THROW_ON_ERROR ),
        );
    }


    /**
     * Interact with the "transcription" property.
     *
     * @return Attribute<mixed, mixed> Eloquent attribute for the "transcription" property
     */
    protected function transcription(): Attribute
    {
        return Attribute::make(
            set: fn( $value ) => json_encode( $value ),
        );
    }


    /**
     * Returns file-specific publication values.
     *
     * @return array<string, mixed>
     */
    protected function values( Version $version ) : array
    {
        return [
            ...array_intersect_key( (array) $version->aux, array_flip( $this->getFillable() ) ),
            'previews' => (array) $version->data->previews,
            'path' => $version->data->path,
            'mime' => $version->data->mime,
        ];
    }


    /**
     * Returns the factory creating the items through the facade.
     */
    protected static function newFactory() : FileFactory
    {
        return FileFactory::new();
    }
}
