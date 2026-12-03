<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\DB;
use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Files;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Tenancy;
use Illuminate\Support\Collection;
use Ramsey\Uuid\Uuid;


/**
 * Creates, reuses and downloads the files of the imported records.
 *
 * Referenced files of previous imports are found by their source path and reused, downloaded files by their ID
 * derived from the source URL and the content, files used several times are only created or downloaded once per
 * import. Used by Commands, the lists are kept small after each committed batch.
 */
trait ImportsFiles
{
    /** Namespace of the name-based UUIDs of the downloaded files */
    protected const FILE_NAMESPACE = '6f1d8a52-3c47-4b9e-a0d5-8e2f7b14c963';

    /** @var Collection<string, string> File IDs by source path */
    protected Collection $createdFiles;
    /** @var array<string, string> Error messages of the files which couldn't be downloaded by URL */
    protected array $failedFiles = [];
    /** @var array<string, bool> IDs of the files created or named by this import, kept for the whole import because files used again are only renamed once */
    protected array $namedFiles = [];
    /** @var array<string, File|null> Files of previous imports fetched at once by source path, NULL if there's none, each one is used once */
    protected array $prefetchedFiles = [];
    /** @var array<string, array{resource: resource, mime: string}> Files downloaded before the records using them are imported */
    protected array $downloads = [];


    /**
     * Tests if all files created or used by this import must be kept until the end, e.g. to prune the unused ones.
     */
    protected function keepsFiles(): bool
    {
        return false;
    }


    /**
     * Tests if the file of the source path is downloaded by importFile(), so it's found by its ID instead of its path.
     *
     * @param string $path Source URL or path of the file
     */
    protected function downloadsFile( string $path ): bool
    {
        return false;
    }


    /**
     * Returns the values which identify the content of the downloaded file besides its URL, e.g. its checksum or modification date.
     *
     * Files whose content changes in the source get a new ID, so they are downloaded again.
     *
     * @param string $path Source URL of the file
     * @return array<int, mixed> Values identifying the content, empty if only the URL is known
     */
    protected function fileVersion( string $path ): array
    {
        return [];
    }


    /**
     * Returns the ID of the downloaded file derived from the tenant, its URL and its content, so imports find the files downloaded before.
     *
     * @param string $path Source URL of the file
     * @return string Name-based UUID (version 5)
     */
    protected function fileId( string $path ): string
    {
        $name = json_encode( [Tenancy::value(), Files::unfragment( $path ), ...$this->fileVersion( $path )], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR );
        return Uuid::uuid5( static::FILE_NAMESPACE, (string) $name )->toString();
    }


    /**
     * Resets the files of a previous run of the command.
     */
    protected function resetFiles(): void
    {
        $this->createdFiles = Collection::make();
        $this->failedFiles = $this->prefetchedFiles = $this->namedFiles = [];
        $this->forgetDownloads();
    }


    /**
     * Keeps only the last created files before the batch is committed.
     *
     * The other files are found by their path again, so the lists don't grow during large imports.
     * All created files are kept if keepsFiles() is TRUE because they are needed for pruning.
     * Must only be called outside the transactions of the records.
     */
    protected function forgetFiles(): void
    {
        if( !$this->keepsFiles() && $this->createdFiles->count() > static::PREFETCH_SIZE ) {
            $this->createdFiles = $this->createdFiles->slice( $this->createdFiles->count() - static::PREFETCH_SIZE );
        }
    }


    /**
     * Returns the ID of the file created for the path by this import.
     *
     * @param string $path Source URL or path of the file
     * @return string|null File ID or NULL if no file was created for the path
     */
    protected function knownFile( string $path ): ?string
    {
        return $this->createdFiles->get( $path );
    }


    /**
     * Fetches the files of previous imports for the source paths at once, so they aren't looked up one by one.
     *
     * Referenced files are looked up by their path like in createFile(), downloaded files by their ID like in importFile().
     *
     * Files prefetched before for the paths are kept as the newest ones, so they are discarded last.
     *
     * @param iterable<string> $paths Source URLs or paths of the files
     * @param bool $limit TRUE discards the oldest prefetched files if there are too many, FALSE only if there are far too many,
     *  e.g. while the files prefetched for the upcoming records are still used
     */
    protected function prefetchFiles( iterable $paths, bool $limit = true ): void
    {
        $missing = $kept = [];

        foreach( $paths as $path )
        {
            if( $path === '' || $this->createdFiles->has( $path ) ) {
                continue;
            }

            if( array_key_exists( $path, $this->prefetchedFiles ) )
            {
                $kept[$path] = $this->prefetchedFiles[$path];
                unset( $this->prefetchedFiles[$path] );
            }
            elseif( !array_key_exists( $path, $kept ) )
            {
                $missing[$path] = null;
            }
        }

        $this->prefetchedFiles += $kept;

        if( $missing === [] ) {
            return;
        }

        $found = $missing;
        $paths = $ids = [];

        foreach( array_keys( $missing ) as $path )
        {
            // URLs which only differ by their fragment are the same file
            if( $this->downloadsFile( $path ) ) {
                $ids[$this->fileId( $path )][] = $path;
            } else {
                $paths[] = $path;
            }
        }

        $exact = array_flip( $paths );

        // the first file with the path is used like by createFile(), case or accent insensitive collations also return
        // files with other paths like "A.jpg" for "a.jpg" which are different files in the source and not reused
        foreach( Database::chunked( $paths, fn( $chunk ) => File::whereIn( 'path', $chunk )->orderBy( 'id' )->get() ) as $file )
        {
            if( isset( $exact[$path = (string) $file->path] ) ) {
                $found[$path] ??= $file;
            }
        }

        // trashed files are kept because their ID can't be used for a new file, see importFile()
        foreach( Database::chunked( array_keys( $ids ), fn( $chunk ) => File::withTrashed()->whereIn( 'id', $chunk )->get() ) as $file )
        {
            foreach( $ids[strtolower( (string) $file->id )] ?? [] as $path ) {
                $found[$path] = $file;
            }
        }

        // files prefetched for upcoming records are only discarded if there are far too many
        $size = $limit ? static::PREFETCH_SIZE : static::PREFETCH_SIZE * 4;
        $this->prefetchedFiles = Database::limit( array_replace( $this->prefetchedFiles, $found ), $size, count( $found ) + count( $kept ) );
    }


    /**
     * Returns the prefetched file of the path once or looks it up if it wasn't prefetched.
     *
     * Prefetched files are used once because a rolled back batch can undo the changes of the file.
     *
     * @param string $path Source URL or path of the file
     * @param \Closure(): ?File $fn Looks up the file if it wasn't prefetched
     */
    protected function prefetchedFile( string $path, \Closure $fn ): ?File
    {
        if( !array_key_exists( $path, $this->prefetchedFiles ) ) {
            return $fn();
        }

        $file = $this->prefetchedFiles[$path];
        unset( $this->prefetchedFiles[$path] );

        return $file;
    }


    /**
     * Downloads the files before the records using them are imported, so the batch transaction isn't kept open during the downloads.
     *
     * All needed files and the first DOWNLOAD_SIZE files of the others which aren't downloaded yet
     * are fetched. The batch is committed before because the database locks of the imported records
     * would be kept during the downloads otherwise. Files downloaded before which aren't in the lists
     * are removed.
     *
     * @param iterable<string> $urls URLs of the files which are downloaded when they are created in the order of their use
     * @param iterable<string> $needed URLs of the files used by the next record which are all downloaded
     */
    protected function download( iterable $urls, iterable $needed = [] ): void
    {
        $missing = $requested = [];

        foreach( $needed as $url )
        {
            $requested[$url] = true;

            if( $this->downloadable( $url ) ) {
                $missing[$url] = true;
            }
        }

        // the files of the next records are only downloaded ahead up to the limit
        $limit = count( $missing ) + static::DOWNLOAD_SIZE;

        foreach( $urls as $url )
        {
            $requested[$url] = true;

            if( count( $missing ) < $limit && !isset( $missing[$url] ) && $this->downloadable( $url ) ) {
                $missing[$url] = true;
            }
        }

        foreach( array_diff_key( $this->downloads, $requested ) as $url => $fetched )
        {
            fclose( $fetched['resource'] );
            unset( $this->downloads[$url] );
        }

        if( $missing === [] ) {
            return;
        }

        $this->commitNow();

        foreach( array_keys( $missing ) as $url )
        {
            try {
                $this->downloads[$url] = Files::fetch( $url );
            } catch( \Exception $e ) {
                // the error is reported by downloadOnce() for each record using the file
                $this->failedFiles[$url] = $e->getMessage();
            }
        }

        $this->failedFiles = Database::limit( $this->failedFiles, static::PREFETCH_SIZE );
    }


    /**
     * Tests if the file must be downloaded because it's not downloaded yet, known, failed before or found by its ID like by prefetchFiles().
     *
     * Trashed files found by their ID are downloaded again because importFile() creates a new file instead.
     *
     * @param string $url URL of the file
     */
    protected function downloadable( string $url ): bool
    {
        if( isset( $this->downloads[$url] ) || isset( $this->failedFiles[$url] ) || $this->createdFiles->has( $url ) ) {
            return false;
        }

        // files which weren't prefetched are looked up by their ID once, importFile() uses the result like a prefetched file
        // like by prefetchFiles(), the files of upcoming records are only discarded if there are far too many
        if( !array_key_exists( $url, $this->prefetchedFiles ) )
        {
            $this->prefetchedFiles[$url] = $file = File::withTrashed()->find( $this->fileId( $url ) );
            $this->prefetchedFiles = Database::limit( $this->prefetchedFiles, static::PREFETCH_SIZE * 4 );

            return $file?->trashed() !== false;
        }

        return $this->prefetchedFiles[$url]?->trashed() !== false;
    }


    /**
     * Returns the file prefetched by download() and forgets it, so each prefetched file is used only once.
     *
     * @param string $url URL of the file
     * @return array{resource: resource, mime: string}|null Temporary file and its MIME type or NULL if it wasn't downloaded before
     */
    protected function downloaded( string $url ): ?array
    {
        $fetched = $this->downloads[$url] ?? null;
        unset( $this->downloads[$url] );

        return $fetched;
    }


    /**
     * Commits the batched records before the batch is complete, implemented by CommitsInBatches.
     */
    abstract protected function commitNow(): void;


    /**
     * Removes the files downloaded before which weren't used.
     */
    protected function forgetDownloads(): void
    {
        foreach( $this->downloads as $fetched ) {
            fclose( $fetched['resource'] );
        }

        $this->downloads = [];
    }


    /**
     * Creates the file and remembers a failed download, so files used several times are only downloaded once.
     *
     * @template T
     * @param string $path Source URL or path of the file
     * @param bool $download TRUE if the file is downloaded
     * @param \Closure(): T $fn Creates the file
     * @return T Result of the callback
     * @throws \RuntimeException If the download of the file failed before
     */
    protected function downloadOnce( string $path, bool $download, \Closure $fn ): mixed
    {
        if( isset( $this->failedFiles[$path] ) ) {
            throw new \RuntimeException( $this->failedFiles[$path] );
        }

        try {
            return $fn();
        } catch( \Exception $e ) {
            if( $download ) {
                $this->failedFiles[$path] = $e->getMessage();
                // files whose failure was forgotten are downloaded again when they are used
                $this->failedFiles = Database::limit( $this->failedFiles, static::PREFETCH_SIZE );
            }

            throw $e;
        }
    }


    /**
     * Creates a File record with a published version or returns the existing one with the same path.
     *
     * Files of previous imports are reused so repeated imports don't create duplicates. Their name
     * is updated if it changed in the source and the file wasn't changed in Pagible since. Only the
     * first use of a file per import updates the name, so files used with different names don't
     * get a new version on every import.
     *
     * @param bool $rename FALSE to use the name only for new files
     * @param array{description?: array<string, string>} $options Descriptions of new files by language code
     */
    protected function createFile( string $mime, string $name, string $path, bool $rename = true, array $options = [] ): string
    {
        return $this->importFile( $mime, $name, $path, false, $options, $rename );
    }


    /**
     * Returns the file of a previous import with the same path and updates its name if it changed in the source.
     *
     * @param string $path Source URL or path of the file
     * @param string $name Name of the file in the source
     * @param bool $rename FALSE to keep the name of the existing file
     * @return File|null Existing file or NULL if there's none
     */
    protected function existingFile( string $path, string $name, bool $rename = true ): ?File
    {
        // only files with exactly the same path, case or accent insensitive collations also return other paths
        $fn = fn() => File::where( 'path', $path )->orderBy( 'id' )->get()->first( fn( $file ) => (string) $file->path === $path );

        if( !( $file = $this->prefetchedFile( $path, $fn ) ) ) {
            return null;
        }

        return $this->renameFile( $file, $name, $rename );
    }


    /**
     * Returns the file downloaded by a previous import with the same ID and updates its name if it changed in the source.
     *
     * Trashed files aren't restored, the file is downloaded again with a random ID instead.
     *
     * @param string $id ID of the file derived from its URL and content by fileId()
     * @param string $path Source URL of the file
     * @param string $name Name of the file in the source
     * @param bool $rename FALSE to keep the name of the existing file
     * @return File|false|null Existing file, FALSE if the file with the ID is trashed or NULL if there's none
     */
    protected function downloadedFile( string $id, string $path, string $name, bool $rename = true ): File|false|null
    {
        if( !( $file = $this->prefetchedFile( $path, fn() => File::withTrashed()->find( $id ) ) ) ) {
            return null;
        }

        return $file->trashed() ? false : $this->renameFile( $file, $name, $rename );
    }


    /**
     * Updates the name of the file of a previous import if it changed in the source and the file wasn't changed in Pagible since.
     *
     * @param File $file File of a previous import
     * @param string $name Name of the file in the source
     * @param bool $rename FALSE to keep the name of the existing file
     */
    protected function renameFile( File $file, string $name, bool $rename = true ): File
    {
        // the file may be used again after it's not in the list of created files any more
        if( $rename && $name !== '' && !isset( $this->namedFiles[(string) $file->id] ) && $file->name !== $name && $file->editor === $this->editor ) {
            Files::rename( $file, $name, $this->editor );
        }

        return $file;
    }


    /**
     * Creates a File record with a published version or returns the one created before by this import.
     *
     * Referenced files of previous imports are reused like by createFile(), downloaded files are found by the ID
     * derived from their URL and content, so unchanged files aren't downloaded again and changed ones get a new file.
     *
     * @param string $mime MIME type of the file, the one of downloaded files is detected from their content
     * @param string $name Name of the file
     * @param string $path Source URL or path of the file
     * @param bool $download TRUE to download the file and store it locally, FALSE to reference the path
     * @param array{description?: array<string, string>, crop?: array{x: float, y: float, width: float, height: float}} $options
     *  Descriptions by language code and the area of downloaded raster images which is stored relative to the image size
     * @param bool $rename FALSE to use the name only for new files
     * @return string File ID
     */
    protected function importFile( string $mime, string $name, string $path, bool $download, array $options = [], bool $rename = true ): string
    {
        if( $existing = $this->knownFile( $path ) ) {
            return $existing;
        }

        // the ID of a trashed file can't be used again, so the file is downloaded with a random ID instead of restoring it
        $fileId = $download ? $this->fileId( $path ) : null;
        $file = $download ? $this->downloadedFile( (string) $fileId, $path, $name, $rename ) : $this->existingFile( $path, $name, $rename );
        $fileId = $file === false ? null : $fileId;

        // files used several times are only downloaded once if the download fails
        $file = $file ?: $this->downloadOnce( $path, $download, fn() => DB::connection()->transaction(
            fn() => $download
                ? Files::download( $mime, $name, $path, $this->editor, $this->downloaded( $path ), $options, $fileId )
                : Files::reference( $mime, $name, $path, $this->editor, isset( $options['description'] ) ? ['description' => $options['description']] : [] )
        ) );

        $id = (string) $file->id;
        $this->namedFiles[$id] = true;

        // the IDs of rolled back files are overwritten when the file is created again
        $this->createdFiles->put( $path, $id );
        $this->importedFile( $path, $file );

        return $id;
    }


    /**
     * Called after importFile() has created the file, e.g. to remember its URL or MIME type.
     *
     * @param string $path Source URL or path of the file
     * @param File $file Created file
     */
    protected function importedFile( string $path, File $file ): void
    {
    }
}
