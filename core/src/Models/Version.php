<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Models;

use Aimeos\Cms\DB;
use Aimeos\Cms\Concerns\Connection;
use Aimeos\Cms\Concerns\HasUuids;
use Aimeos\Cms\Concerns\MapsReferences;
use Aimeos\Cms\Concerns\Tenancy;
use Aimeos\Cms\Validation;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Aimeos\Cms\Translation\Texts;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;


/**
 * Version model
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $lang
 * @property \stdClass $data
 * @property \stdClass $aux
 * @property string|null $publish_at
 * @property bool $published
 * @property string $editor
 * @property string $versionable_id
 * @property string $versionable_type
 * @property \Illuminate\Support\Carbon|null $created_at
 * @method static \Illuminate\Database\Eloquent\Builder<static> due(\DateTimeInterface $at)
 * @method static \Illuminate\Database\Eloquent\Builder<static> older(Version $version)
 * @method static \Illuminate\Database\Eloquent\Builder<static> withoutTenancy()
 */
class Version extends Model
{
    use Connection;
    use HasUuids;
    use MapsReferences;
    use Tenancy;

    /** @var list<class-string<Base>> Supported versionable models */
    public const TYPES = [PageView::class, Element::class, File::class];

    /** @var array<string, class-string<Base>> Version owner types and the CMS models they belong to */
    public const OWNERS = [PageVariant::class => PageView::class, Element::class => Element::class, File::class => File::class];

    /** @var list<string> Most frequently used version projection */
    public const SELECT_COLUMNS = [
        'id', 'tenant_id', 'versionable_id', 'versionable_type', 'data', 'lang', 'editor', 'published', 'publish_at',
    ];

    /** @var list<string> Version projection for loading the draft files and elements of the latest versions */
    public const AUX_COLUMNS = ['id', 'tenant_id', 'versionable_id', 'aux'];

    /**
     * IDs of the files and shared elements attached when the version was created by Base::newDraft().
     *
     * Version references never change, so publishing uses them instead of reading them again.
     *
     * @var array<string, array<string>>|null Referenced IDs by version relation or NULL if unknown
     * @internal
     */
    public ?array $attached = null;

    /**
     * Whether the model of the version was just created and has never been published.
     *
     * Set by the code creating the model, so publishing doesn't look for the published
     * file and element references of the model, for published content using it or for
     * translations of a new page.
     *
     * @internal
     */
    public bool $unreferenced = false;

    /**
     * Whether the version was inserted as published by the code publishing it right away.
     *
     * Publishing then applies the version to its model without marking it as published again.
     * The version must be inserted within the transaction of the publication, so both are
     * rolled back together if publishing fails.
     *
     * @internal
     */
    public bool $publishing = false;

    /**
     * Boot the model.
     */
    protected static function booted() : void
    {
        static::creating( function( Version $version ) {
            if( $version->versionable_type === File::class )
            {
                $snapshot = File::snapshot( (array) $version->data );

                if( $snapshot['aux'] ) {
                    $version->data = (object) $snapshot['data'];
                    $version->aux = (object) array_replace( $snapshot['aux'], (array) $version->aux );
                }
            }
        } );

        static::saving( function( $version ) {
            $scheduled = $version->publish_at !== null ? 1 : 0;
            $data = $version->data ?? new \stdClass();

            if( ( $data->scheduled ?? null ) !== $scheduled ) {
                $data->scheduled = $scheduled;
                $version->data = $data;
            }
        } );
    }


    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tenant_id' => '',
        'lang' => null,
        'data' => '{}',
        'aux' => '{}',
        'publish_at' => null,
        'published' => false,
        'editor' => '',
    ];

    /**
     * The automatic casts for the attributes.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'data' => 'object',
        'aux' => 'object',
        'published' => 'boolean',
    ];

    /**
     * The date format with milliseconds used by created_at.
     */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'publish_at',
        'editor',
        'lang',
        'data',
        'aux',
    ];

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'cms_versions';


    /**
     * Returns the most frequently used version columns with the additional ones.
     *
     * @param string ...$extra Additional column names
     * @return list<string> Unique column names
     */
    public static function columns( string ...$extra ) : array
    {
        return array_values( array_unique( [...self::SELECT_COLUMNS, ...$extra] ) );
    }


    /**
     * Returns the text content of the version.
     *
     * @return string Text content
     */
    public function __toString() : string
    {
        $data = $this->data ?? new \stdClass();
        $aux = $this->aux ?? new \stdClass();
        $parts = [
            $data->tag ?? '',
            $data->name ?? '',
            $data->title ?? '',
            $aux->meta->{'meta-tags'}->data->description ?? '',
        ];

        foreach( [$aux->description ?? [], $aux->transcription ?? []] as $texts ) {
            foreach( (array) $texts as $lang => $value ) {
                $parts[] = $lang . ":\n" . $value;
            }
        }

        $items = (array) ( $aux->content ?? [] );

        if( !empty( $items ) && $this->relationLoaded( 'elements' ) ) {
            foreach( $this->getRelation( 'elements' ) as $el ) {
                $items[] = $el;
            }
        }

        $items[] = $data;
        array_push( $parts, ...Texts::searchable( $items ) );

        return trim( implode( "\n", $parts ) );
    }


    /**
     * Get the shared element attached to the version.
     *
     * @return BelongsToMany<Element, $this>
     */
    public function elements() : BelongsToMany
    {
        return $this->belongsToMany( Element::class, 'cms_version_element' );
    }


    /**
     * Returns the relation of the referenced elements or files.
     *
     * @param string $name Relation name, "elements" or "files"
     * @return BelongsToMany<Element, $this>|BelongsToMany<File, $this>
     * @throws \InvalidArgumentException If the name isn't a reference relation
     */
    public function reference( string $name ) : BelongsToMany
    {
        return match( $name ) {
            'elements' => $this->elements(),
            'files' => $this->files(),
            default => throw new \InvalidArgumentException( 'Invalid reference relation: ' . $name ),
        };
    }


    /**
     * Get all files referenced by the versioned data.
     *
     * @return BelongsToMany<File, $this>
     */
    public function files() : BelongsToMany
    {
        return $this->belongsToMany( File::class, 'cms_version_file' );
    }


    /**
     * Limits the query to unpublished versions whose publication time is due.
     *
     * @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeDue( Builder $query, \DateTimeInterface $at ) : Builder
    {
        return $query->where( 'publish_at', '<=', $at )->where( 'published', false );
    }


    /**
     * Limits the query to scheduled versions older than the given version.
     *
     * created_at provides portable creation order while ID breaks timestamp ties.
     *
     * @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeOlder( Builder $query, Version $version ) : Builder
    {
        return $query->where( fn( $query ) => $query
            ->where( 'publish_at', '<', $version->getRawOriginal( 'publish_at' ) )
            ->orWhere( fn( $query ) => $query->where( 'publish_at', $version->getRawOriginal( 'publish_at' ) )
                ->where( fn( $query ) => $query
                    ->where( 'created_at', '<', $version->getRawOriginal( 'created_at' ) )
                    ->orWhere( fn( $query ) => $query->where( 'created_at', $version->getRawOriginal( 'created_at' ) )
                        ->where( 'id', '<', $version->id ) ) ) ) );
    }


    /**
     * Disables using the updated_at column.
     * Versions are never updated, each one is created as a new entry.
     */
    public function getUpdatedAtColumn()
    {
        return null;
    }


    /**
     * Returns the CMS model the version belongs to.
     *
     * Page versions are owned by a page variant, so the page joined with that
     * variant is returned instead of the variant itself.
     *
     * @return Base|null Page, element or file model or NULL if not found
     */
    public function owner() : ?Base
    {
        if( !$this->relationLoaded( 'owner' ) && $this->versionable_type === PageVariant::class ) {
            return PageView::query()->variant( $this->versionable_id )->first();
        }

        $model = $this->relationLoaded( 'owner' ) ? $this->getRelation( 'owner' ) : $this->versionable;
        return $model instanceof Base ? $model : null;
    }


    /**
     * Loads the CMS models the versions belong to with one query per model type.
     *
     * @param EloquentCollection<int, Version> $versions Versions to load the owners for
     * @return EloquentCollection<int, Version> Same versions for fluent interface
     */
    public static function loadOwners( EloquentCollection $versions ) : EloquentCollection
    {
        $variants = $versions->where( 'versionable_type', PageVariant::class );
        $pages = PageView::allVariants( trashed: true )->whereIn( 'variant_id', $variants->pluck( 'versionable_id' )->unique()->all() )->get()->keyBy( 'variant_id' );

        foreach( $variants as $version ) {
            $version->setRelation( 'owner', $pages->get( $version->versionable_id ) );
        }

        $versions->where( 'versionable_type', '!=', PageVariant::class )->load( 'versionable' );
        return $versions;
    }


    /**
     * Permanently deletes all versions of the items.
     *
     * The versions are deleted without the global scopes, so the caller must pass
     * only the IDs of the items it's allowed to delete.
     *
     * @param class-string<\Illuminate\Database\Eloquent\Model> $type Model class the versions belong to
     * @param array<string> $ids IDs of the items, for pages of their variants
     */
    public static function purgeMany( string $type, array $ids ) : void
    {
        foreach( array_chunk( $ids, DB::IN_SIZE ) as $chunk ) {
            static::withoutGlobalScopes()->where( 'versionable_type', $type )->whereIn( 'versionable_id', $chunk )->toBase()->delete();
        }
    }


    /**
     * Get the parent versionable model (page variant, file or element).
     *
     * @return MorphTo<Model, $this>
     */
    public function versionable() : MorphTo
    {
        return $this->morphTo();
    }


    /**
     * Interact with the "aux" property.
     *
     * Page versions keep meta/config in aux and file versions keep description/
     * transcription there. Canonicalizing page structures here prevents direct
     * version writers, restores and publishing from reintroducing legacy shapes.
     *
     * @return Attribute<mixed, mixed> Eloquent attribute for the "aux" property
     */
    protected function aux(): Attribute
    {
        return Attribute::make(
            set: function( $value ) {
                if( is_string( $value ) ) {
                    $value = json_decode( $value, true ) ?: [];
                }

                $aux = (array) ( $value ?? [] );

                foreach( ['meta', 'config'] as $key )
                {
                    if( array_key_exists( $key, $aux ) ) {
                        $aux[$key] = Validation::structured( $aux[$key], $key );
                    }
                }

                return json_encode( $aux );
            },
        );
    }
}
