<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Resource;

use Aimeos\Cms\Action;
use Aimeos\Cms\DB;
use Aimeos\Cms\Exception;
use Aimeos\Cms\Exceptions\ConflictException;
use Aimeos\Cms\Exceptions\InvalidInputException;
use Aimeos\Cms\Exceptions\PermissionException;
use Aimeos\Cms\FileStorage;
use Aimeos\Cms\Invalidation;
use Aimeos\Cms\Jobs\PruneVersions;
use Aimeos\Cms\Events\Purged;
use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Scout;
use Aimeos\Cms\Merge;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Resource\Support\Bulk;
use Aimeos\Cms\Uploads;
use Aimeos\Cms\Utils;
use Aimeos\Cms\Validation;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Builder;
use Aimeos\Cms\Resource\Support\Items;
use Aimeos\Cms\Resource\Support\Langs;
use Aimeos\Cms\Concerns\ChangeChunks;
use Aimeos\Cms\Publication;


/**
 * Operations on files.
 *
 * Each method checks the permission of its action for the passed user, e.g. "file:save" for
 * save(), and throws a PermissionException if it's missing. Without user (NULL), the call is
 * anonymous and throws too unless it runs inside Permission::system(), e.g. in commands or jobs.
 *
 * Use it via the Aimeos\Cms\Facades\Files facade, which resolves the instance from the container.
 * Applications can replace it by a subclass overriding the public or protected methods, e.g. with
 * `$this->app->singleton( \Aimeos\Cms\Resource\Files::class, MyFiles::class )` in their service provider.
 *
 * @phpstan-type StoredFile array{disk: string, path: string|null, mime: string|null, previews: array<int|string, mixed>|null, size: mixed, prepared: bool}
 * @phpstan-type FileInput array{name?: string|null, lang?: string|null, tag?: string|null, description?: array<string, string>|object|null, transcription?: array<string, string>|object|null, meta?: array{focus?: list<int>|null, size?: list<int>|null}|object|null, path?: string|null, previews?: array<int|string, string>|null, ...}
 */
class Files
{
    use ChangeChunks;


    public const MAX_RELOCATE = 100;


    /**
     * Ingests the source as new media item with its first version.
     *
     * @param UploadedFile|string $source Uploaded file or remote URL
     * @param FileInput $input File values like name, lang and description
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param string|null $disk Storage disk, "public" (default) or "private"
     * @param UploadedFile|null $preview Uploaded preview or null for automatic previews
     * @return File New file
     */
    public function add( UploadedFile|string $source, array $input = [], ?Authenticatable $user = null,
        ?string $disk = null, ?UploadedFile $preview = null ) : File
    {
        Permission::check( 'file:add', $user );

        // local paths are only stored by the file storage itself
        if( is_string( $source ) && !str_starts_with( $source, 'http' ) ) {
            throw new InvalidInputException( __( 'Invalid URL ":url"', ['url' => $source] ) );
        }

        $file = new File();
        $file->disk = $disk ?? 'public';
        $file->fill( $input );

        // checked before storing the file
        Permission::checkLang( $file->lang, $user );
        Validation::limits( File::class, $file->toArray() );

        // Store the file and generate previews outside the transaction to keep
        // slow network, disk and image work off the database connection.
        $file->ingest( $source, $preview );

        $editor = Utils::editor( $user );
        $file->setUniqueIds();
        $file->checkPaths( [$file->path, ...(array) $file->previews] );

        try
        {
            // the directory of the new file only contains the files stored by this request
            $file->measure();
            // the name, path and MIME type can be set by storing the file
            Validation::limits( File::class, $file->toArray() );

            $result = File::locked( function() use ( $file, $editor ) {
                $file->checkStored( [$file->path, ...(array) $file->previews] );

                return DB::transaction( fn() => $file->add( $editor ) );
            } );
        }
        catch( \Throwable $t )
        {
            $file->discard( true );
            throw $t;
        }

        $result->announce( Action::Added, $editor );
        return $result;
    }


    /**
     * Moves the managed paths of a file to another logical disk.
     *
     * @param string $id File UUID
     * @param string $disk Target logical disk, either "public" or "private"
     * @param Authenticatable|null $user Authenticated user authorizing and recording the relocation
     * @return File Relocated file
     * @throws ModelNotFoundException If the file doesn't exist
     */
    public function relocate( string $id, string $disk, ?Authenticatable $user = null ) : File
    {
        return Items::one( File::class, $this->relocateMany( [$id], $disk, $user ), $id );
    }


    /**
     * Moves the managed paths of several Files to another logical disk under tenant and File locks.
     *
     * @param array<string> $ids File UUIDs
     * @param string $disk Target logical disk, either "public" or "private"
     * @param Authenticatable|null $user Authenticated user authorizing and recording the relocation
     * @return Collection<int, File>
     * @throws Exception If permissions, path ownership, remote paths, or storage verification prevent relocation
     */
    public function relocateMany( array $ids, string $disk, ?Authenticatable $user = null ) : Collection
    {
        FileStorage::diskName( $disk );
        if( count( array_unique( $ids ) ) > self::MAX_RELOCATE ) {
            throw new InvalidInputException( __( 'No more than :max files may be relocated at once.', ['max' => self::MAX_RELOCATE] ) );
        }

        $ids = File::bulkIds( $ids );

        if( !$ids ) {
            return ( new File() )->newCollection();
        }

        Permission::check( 'file:relocate', $user );

        $editor = Utils::editor( $user );
        $changed = [];

        try
        {
            return File::locked( function() use ( &$changed, $disk, $editor, $ids, $user ) {
                // fails for missing files before anything is relocated
                $files = File::findOrFail( $ids );
                Langs::authorize( $files, $user );

                // relocate in the given order, databases like SQL Server sort UUIDs differently
                $order = array_flip( array_map( strtolower(...), $ids ) );
                $files = $files->sortBy( fn( File $file ) => $order[strtolower( (string) $file->id )] ?? PHP_INT_MAX )->values();

                foreach( $files as $file )
                {
                    if( $file->getAttribute( 'disk' ) !== $disk )
                    {
                        $file->relocate( $disk, $editor );
                        $changed[] = $file;
                    }
                }

                return $files;
            } );
        }
        finally
        {
            if( $changed )
            {
                $files = ( new File() )->newCollection( $changed );

                Invalidation::refs( [], $files->modelKeys() );
                File::announceMany( $files, Action::Saved, $editor, ['disk' => $disk], bulk: true );
            }
        }
    }


    /**
     * Ingests optional file data, updates metadata, and creates a conflict-aware version.
     *
     * Storage work completes before the transaction; the File lock then verifies the prepared paths and logical disk.
     *
     * @param string $id File UUID
     * @param FileInput $input File fields to update
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param string|null $latestId Version ID the editor was working on (for conflict detection)
     * @param UploadedFile|null $upload File upload to store
     * @param UploadedFile|false|null $preview Preview upload, false to clear, null for auto-detect
     * @return File
     */
    public function save( string $id, array $input, ?Authenticatable $user = null,
        ?string $latestId = null, ?UploadedFile $upload = null, UploadedFile|false|null $preview = null ) : File
    {
        Permission::check( 'file:save', $user );

        Validation::changes( File::class, $input, $latestId, fn() => $this->file()->findOrFail( $id ) );
        $editor = Utils::editor( $user );
        $stored = ['disk' => 'public', 'path' => null, 'mime' => null, 'previews' => null, 'size' => null, 'prepared' => false];

        // checked again while the file is locked
        if( Permission::langs( $user ) !== null ) {
            Langs::authorize( $this->file()->findOrFail( $id ), $user, $input );
        }

        try
        {
            // Prepare storage and remote image work before opening the transaction.
            $this->prepareFile( $stored, $id, $input, $upload, $preview );

            $file = File::locked( function() use ( $id, $input, $editor, $latestId, $preview, $stored, $user ) {
                $file = $this->file()->findOrFail( $id );
                Langs::authorize( $file, $user, $input );

                if( $stored['prepared'] && $file->getAttribute( 'disk' ) !== $stored['disk'] ) {
                    throw new ConflictException( __( 'File disk changed while saving; retry the request' ) );
                }

                $file->checkStored( [$stored['path'], ...( $stored['previews'] ?? [] )] );

                return DB::transaction( function() use ( $file, $input, $editor, $latestId, $preview, $stored ) {
                    $this->apply( $file, $input, $editor, $latestId, $stored, $preview === false );
                    PruneVersions::dispatchChunked( File::class, [$file->id] );

                    return $file;
                } );
            } );
        }
        catch( \Throwable $t )
        {
            ( new File() )->forceFill( [
                'id' => $id,
                'disk' => $stored['disk'],
                'path' => $stored['path'],
                'previews' => $stored['previews'] ?? [],
            ] )->discard( true );
            throw $t;
        }

        // measured after the commit so the files stored by this request are included
        if( $stored['prepared'] ) {
            $file->measure();
        }

        $file->announce( Action::Saved, $editor );
        return $file;
    }


    /**
     * Applies the same input to several files at once.
     *
     * @param array<string> $ids File IDs to update
     * @param FileInput $input Fields applied to every file (e.g. ['lang' => 'de'])
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @return BulkResult
     * @throws InvalidInputException If the input carries the file-specific "path" or "previews"
     */
    public function bulk( array $ids, array $input, ?Authenticatable $user = null ) : BulkResult
    {
        Permission::check( 'file:save', $user );

        $this->checkInput( $input, $user );

        return Bulk::save( File::class, $ids, $input, $user, function( string $id, array $refs, string $editor ) use ( $input, $user ) : ?File {

            if( !( $file = $this->file()->lockForUpdate()->find( $id ) ) ) {
                return null;
            }

            Langs::authorize( $file, $user, $input );
            return $this->apply( $file, $input, $editor );
        } );
    }


    /**
     * Saves different input to several files at once, either for all files or for none of them if saving fails.
     *
     * @param array<string, FileInput> $inputs Fields to update by file ID (e.g. ['<id>' => ['description' => ['en' => 'Beach']]])
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param array<string, string|null> $latestIds Version IDs the editor was working on by file ID (for conflict detection)
     * @return Collection<int, File> Saved files including trashed ones, IDs which don't exist are skipped
     * @throws InvalidInputException If an input is invalid or carries "path" or "previews"
     * @throws PermissionException If the language of a file isn't writable
     */
    public function saveMany( array $inputs, ?Authenticatable $user = null, array $latestIds = [] ) : Collection
    {
        Permission::check( 'file:save', $user );

        foreach( $inputs as $input ) {
            $this->checkInput( $input, $user );
        }

        // databases like SQL Server return the IDs in upper case
        $inputs = array_change_key_case( $inputs );
        $latestIds = array_change_key_case( $latestIds );
        $ids = File::bulkIds( array_keys( $inputs ) );
        $editor = Utils::editor( $user );

        $items = File::locked( fn() => Scout::mute( [File::class], fn() => $this->change( File::class, $ids, [], [], function( $items ) use ( $inputs, $latestIds, $editor ) {
            $items->load( 'latest' );

            foreach( $items as $file )
            {
                $key = strtolower( (string) $file->id );
                $this->apply( $file, $inputs[$key], $editor, $latestIds[$key] ?? null );
            }

            PruneVersions::dispatchChunked( File::class, $this->ids( $items ) );
        }, $user ) ) );

        File::announceMany( $items, Action::Saved, $editor, ['published' => false, 'updated_at' => (string) now()] );
        Scout::index( File::class, $this->ids( $items ) );

        return $items;
    }


    /**
     * Publishes or schedules the latest version of the file.
     *
     * @param string $id File ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param string|null $at Publication date or NULL to publish immediately
     * @return File Published file
     * @throws ModelNotFoundException If the file doesn't exist
     */
    public function publish( string $id, ?Authenticatable $user = null, ?string $at = null ) : File
    {
        return Items::one( File::class, $this->publishMany( [$id], $user, $at ), $id );
    }


    /**
     * Publishes or schedules the latest versions of the files.
     *
     * @param array<string> $ids File IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param string|null $at Publication date or NULL to publish immediately
     * @return Collection<int, File> Published files
     */
    public function publishMany( array $ids, ?Authenticatable $user = null, ?string $at = null ) : Collection
    {
        return Publication::publish( File::class, $ids, $user, $at );
    }


    /**
     * Moves the file to the trash.
     *
     * @param string $id File ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @return File Trashed file
     * @throws ModelNotFoundException If the file doesn't exist
     */
    public function drop( string $id, ?Authenticatable $user = null ) : File
    {
        return Items::one( File::class, $this->dropMany( [$id], $user ), $id );
    }


    /**
     * Permanently deletes the file.
     *
     * @param string $id File ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @return File Deleted file
     * @throws ModelNotFoundException If the file doesn't exist
     */
    public function purge( string $id, ?Authenticatable $user = null ) : File
    {
        return Items::one( File::class, $this->purgeMany( [$id], $user ), $id );
    }


    /**
     * Restores the trashed file.
     *
     * @param string $id File ID
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @return File Restored file
     * @throws ModelNotFoundException If the file doesn't exist
     */
    public function restore( string $id, ?Authenticatable $user = null ) : File
    {
        return Items::one( File::class, $this->restoreMany( [$id], $user ), $id );
    }


    /**
     * Moves files to the trash.
     *
     * @param array<string> $ids File IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param array<string> $fields Requested response fields
     * @return Collection<int, File> Trashed files
     */
    public function dropMany( array $ids, ?Authenticatable $user = null, array $fields = [] ) : Collection
    {
        Permission::check( 'file:drop', $user );

        $ids = File::bulkIds( $ids );
        $editor = Utils::editor( $user );

        $items = File::locked( fn() => Scout::mute( [File::class], fn() => $this->change( File::class, $ids, $fields, [], function( $items ) use ( $editor ) {
            // dispatched after commit
            Invalidation::refs( [], $this->ids( $items ) );
            File::trashMany( $items, $editor );
        }, $user ) ) );

        File::announceMany( $items, Action::Dropped, $editor, ['deleted_at' => (string) $items->first()?->deleted_at] );

        // the CMS search ignores trashed items, other search engines keep them if soft deletes are enabled
        Scout::trash( File::class, $this->ids( $items ) );

        return $items;
    }


    /**
     * Permanently deletes files.
     *
     * @param array<string> $ids File IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param array<string> $fields Requested response fields
     * @return Collection<int, File> Deleted files
     */
    public function purgeMany( array $ids, ?Authenticatable $user = null, array $fields = [] ) : Collection
    {
        Permission::check( 'file:purge', $user );

        $ids = File::bulkIds( $ids );
        $editor = Utils::editor( $user );

        // a single file is announced with its publication state, which is removed with its versions
        $states = count( $ids ) === 1 && Base::announces( Purged::class );

        $purge = fn( array $ids ) => $this->change( File::class, $ids, $fields, ['path', 'previews'], function( $items ) use ( $states ) {
            // the references are removed with the files, pages using trashed files were invalidated when they were trashed
            Invalidation::refs( [], $this->ids( $items->reject( fn( File $item ) => $item->trashed() ) ) );

            if( $states ) {
                $items->load( ['latest' => fn( $query ) => $query->select( 'id', 'published', 'publish_at', 'created_at' )] );
            }

            File::forceDeleteMany( $items );
        }, $user );

        [$items, $denied] = File::locked( fn() => Scout::mute( [File::class], function() use ( $purge, $ids ) {
            try {
                return [$purge( $ids ), null];
            } catch( PermissionException $e ) {
                throw $e;
            } catch( \Exception $e ) {
                // files whose storage can't be cleaned up must not prevent purging the others
                $items = collect();
                $denied = null;

                foreach( $ids as $id ) {
                    try {
                        $items->push( ...$purge( [$id] ) );
                    } catch( PermissionException $e ) {
                        // thrown after the purged files are announced and unindexed
                        $denied ??= $e;
                    } catch( \Exception $e ) {
                        report( $e );
                    }
                }

                return [$items, $denied];
            }
        } ) );

        // many files are announced as one bulk event because they may be purged in several transactions
        File::announceMany( $items, Action::Purged, $editor, bulk: count( $ids ) !== 1 );
        Scout::unindex( File::class, $this->ids( $items ) );

        if( $denied ) {
            throw $denied;
        }

        return $items;
    }


    /**
     * Restores trashed files.
     *
     * @param array<string> $ids File IDs
     * @param Authenticatable|null $user Authenticated user for editor tracking
     * @param array<string> $fields Requested response fields
     * @return Collection<int, File> Restored files
     */
    public function restoreMany( array $ids, ?Authenticatable $user = null, array $fields = [] ) : Collection
    {
        Permission::check( 'file:keep', $user );

        $ids = File::bulkIds( $ids );
        $editor = Utils::editor( $user );

        // all columns are required to update the search index
        $items = File::locked( fn() => Scout::mute( [File::class], fn() => $this->change( File::class, $ids, $fields, File::SELECT_COLUMNS, function( $items ) use ( $editor ) {
            // dispatched after commit
            Invalidation::refs( [], $this->ids( $items ) );
            File::restoreMany( $items, $editor );
        }, $user ) ) );

        File::announceMany( $items, Action::Restored, $editor, ['deleted_at' => null] );
        Scout::index( File::class, $this->ids( $items ) );

        return $items;
    }


    /**
     * Returns the file query with the latest version columns required for saving.
     *
     * @return Builder<File> File query including trashed files
     */
    protected function file() : Builder
    {
        return File::withTrashed()->with( ['latest' => fn( $q ) => $q->select( 'id', 'versionable_id', 'data', 'aux', 'lang', 'editor' )] );
    }


    /**
     * Checks input for saving several files at once.
     *
     * @param array<string, mixed> $input File fields to update
     * @param Authenticatable|null $user Authenticated user whose writable languages are checked
     * @throws InvalidInputException If the input is invalid or carries the file-specific "path" or "previews"
     * @throws PermissionException If the new language isn't writable
     */
    protected function checkInput( array $input, ?Authenticatable $user ) : void
    {
        if( isset( $input['path'] ) || isset( $input['previews'] ) ) {
            throw new InvalidInputException( __( 'Bulk edits cannot change the path or previews of a file' ) );
        }

        Validation::limits( File::class, $input );
        Langs::authorize( [], $user, $input );
    }


    /**
     * Three-way merges input into an already loaded File and creates its new latest version.
     *
     * Shared by save(), saveMany() and bulk(). Must run inside a transaction.
     *
     * @param File $orig File model with the "latest" relation loaded
     * @param array<string, mixed> $input File fields to update (merged with latest version)
     * @param string $editor Name of the editing user
     * @param string|null $latestId Version ID the editor was working on for conflict detection
     * @param StoredFile|null $stored Prepared storage data of an upload, if any
     * @param bool $clearPreviews TRUE to remove the previews if no new ones were stored
     * @return File Updated file with the new version as "latest"
     */
    protected function apply( File $orig, array $input, string $editor, ?string $latestId = null,
        ?array $stored = null, bool $clearPreviews = false ) : File
    {
        $storedPath = $stored['path'] ?? null;
        $storedPreviews = $stored['previews'] ?? null;
        $previews = $orig->latestValue( 'previews' );
        $path = $orig->latestValue( 'path' );

        $file = clone $orig;

        $input = File::snapshot( $input );
        [$data, $aux, $diffs] = Merge::model( $orig, $input['data'], $input['aux'], $latestId );
        $file->fill( $data + $aux );

        $paths = array_map( FileStorage::checkPath( ... ), array_values( (array) ( $input['data']['previews'] ?? [] ) ) );
        array_push( $paths, $storedPath, ...array_values( $storedPreviews ?? [] ) );

        $file->previews = $storedPreviews ?? ( $clearPreviews ? [] : ( $input['data']['previews'] ?? $previews ) );
        $file->path = $storedPath ?? FileStorage::checkPath( $input['data']['path'] ?? null ) ?? $path;

        if( isset( $input['data']['path'] ) ) {
            $paths[] = $file->path;
        }

        $orig->checkPaths( $paths );
        $file->editor = $editor;

        // the size belongs to the stored file, so it only changes together with the path
        $size = $orig->latestValue( 'meta' )->size ?? null;

        if( $file->path !== $path )
        {
            $file->mime = $stored['mime'] ?? Uploads::mimetype( $file->path, (string) $file->disk );
            $size = $stored['size'] ?? null;

            Uploads::checkMimetype( (string) $file->mime );
        }

        $file->meta = ['size' => $size] + (array) $file->meta;

        $snapshot = File::snapshot( $file->toArray() );

        $orig->draft( [
            'lang' => $file->lang,
            'editor' => $editor,
            'data' => $snapshot['data'],
            'aux' => array_replace( $snapshot['aux'], $aux ),
        ], [], $diffs );

        return $orig;
    }


    /**
     * Stores the uploaded or fetched file and its previews before the file is saved.
     *
     * @param StoredFile $stored
     *  Prepared storage data, updated while preparing so it can be removed if a later step fails
     * @param string $id File UUID
     * @param array<string, mixed> $input File fields to update
     * @param UploadedFile|null $upload File upload to store
     * @param UploadedFile|false|null $preview Preview upload, false to clear, null for auto-detect
     */
    protected function prepareFile( array &$stored, string $id, array $input, ?UploadedFile $upload,
        UploadedFile|false|null $preview ) : void
    {
        $tmp = ( new File() )->forceFill( ['id' => $id] );
        $newPath = FileStorage::checkPath( $input['path'] ?? null );
        $previewUpload = $preview instanceof UploadedFile ? $preview : null;
        $currentPath = null;

        if( $upload || $previewUpload || $newPath !== null )
        {
            $current = $this->file()->findOrFail( $id );
            $currentPath = (string) $current->latestValue( 'path' );
            $stored['disk'] = $tmp->disk = (string) $current->getAttribute( 'disk' );
            $tmp->name = (string) ( $input['name'] ?? $current->latestValue( 'name' ) );

            if( $newPath !== null && !( $stored['disk'] === 'private' && str_starts_with( $newPath, 'http' ) ) ) {
                $current->checkPaths( [$newPath] );
            }
        }

        $source = $upload ?? ( $newPath !== null && $newPath !== $currentPath ? $newPath : null );

        if( $source === null && !$previewUpload ) {
            return;
        }

        $remote = is_string( $source ) && str_starts_with( $source, 'http' );

        $stored['prepared'] = true;
        $tmp->ingest( $source, $previewUpload );
        $stored['path'] = $upload !== null || ( $stored['disk'] === 'private' && $remote ) ? $tmp->path : null;
        $stored['mime'] = $source !== null ? (string) $tmp->mime : null;

        // uploads replace the previews of the previous file, non-image uploads have none
        if( $previewUpload || $remote || $upload !== null ) {
            $stored['previews'] = (array) $tmp->previews;
        } elseif( is_string( $source ) && $preview === null && !isset( $input['previews'] ) ) {
            // previews of the previous image don't belong to the new path, they are created for supported images
            $stored['previews'] = $tmp->syncPreviews( [] ) ?? [];
        }

        $stored['size'] = $tmp->meta->size ?? null;

        if( !$stored['size'] )
        {
            $version = is_string( $source )
                ? $tmp->versions()->where( 'data->path', $source )->first( ['id', 'data'] )
                : null;

            // restored paths use the size of their latest version, the passed one can be the size of the
            // previous file and is only used for new videos
            if( $version ) {
                $stored['size'] = $version->data->meta->size ?? null;
            } elseif( str_starts_with( (string) $stored['mime'], 'video/' ) ) {
                $stored['size'] = data_get( $input, 'meta.size' );
            }
        }
    }
}
