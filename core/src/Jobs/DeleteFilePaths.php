<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Jobs;

use Aimeos\Cms\Events\FilesRemoved;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\FileStorage;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;


class DeleteFilePaths implements ShouldQueue
{
    use Dispatchable;
    use Queueable;
    use RoutesQueue;


    /**
     * @param string $tenant Tenant ID owning the storage namespace
     * @param array<string> $paths Local paths to delete
     */
    public function __construct( public string $tenant, public array $paths )
    {
        $this->routeQueue();
    }


    public function handle(): void
    {
        $files = FileStorage::storageLock( $this->tenant, function() {
            $owners = $this->owners();
            $files = $this->files( array_keys( $owners ) );

            if( $paths = $this->unused( $owners, $files ) ) {
                $this->delete( $paths );

                // only the files whose paths were deleted use less storage
                $ids = array_flip( array_map( fn( $path ) => strtolower( (string) FileStorage::owner( $this->tenant, $path ) ), $paths ) );
                return $files->filter( fn( $file ) => isset( $ids[strtolower( (string) $file->id )] ) );
            }
        } );

        // measured outside the lock to not block other storage changes, unchanged sizes aren't written
        $files?->each( fn( $file ) => $file->measure() );
    }


    /**
     * Returns the files owning the paths.
     *
     * @param list<string> $ids File IDs
     * @return Collection<int, File> Files of the tenant
     */
    protected function files( array $ids ): Collection
    {
        if( !$ids ) {
            return new Collection();
        }

        return File::withoutTenancy()->withTrashed()->select( 'id', 'tenant_id', 'disk', 'path', 'previews', 'kbytes' )
            ->where( 'tenant_id', $this->tenant )
            ->whereIn( 'id', $ids )
            ->get();
    }


    /**
     * Returns the valid paths which aren't referenced by their file or its versions.
     *
     * Uses one query for the versions of the files.
     *
     * @param array<string, array<string, bool>> $owners Candidate paths as keys by lower case file ID
     * @param Collection<int, File> $files Files owning the paths
     * @return list<string> Unreferenced paths
     */
    protected function unused( array $owners, Collection $files ): array
    {
        $pending = [];

        foreach( $files as $file )
        {
            // SQL Server returns upper case UUIDs
            if( $this->forget( $owners[$id = strtolower( (string) $file->id )], $file ) ) {
                unset( $owners[$id] );
            } else {
                $pending[$id] = true;
            }
        }

        // versions are purged before their file, so a missing file has no versions
        $versions = $pending ? Version::withoutTenancy()->select( 'id', 'versionable_id', 'data' )
            ->where( 'tenant_id', $this->tenant )
            ->where( 'versionable_type', File::class )
            ->whereIn( 'versionable_id', array_keys( $pending ) )
            ->lazyById() : [];

        foreach( $versions as $version )
        {
            $id = strtolower( (string) $version->versionable_id );

            if( isset( $pending[$id] ) && $this->forget( $owners[$id], $version->data ?? null ) )
            {
                unset( $owners[$id], $pending[$id] );

                if( !$pending ) {
                    break;
                }
            }
        }

        $unused = [];

        foreach( $owners as $paths ) {
            array_push( $unused, ...array_keys( $paths ) );
        }

        return $unused;
    }


    /**
     * Deletes the paths from both storage disks.
     *
     * @param non-empty-list<string> $paths Unreferenced paths
     */
    protected function delete( array $paths ): void
    {
        foreach( ['public', 'private'] as $disk ) {
            FileStorage::disk( $disk )->delete( $paths );
        }

        FilesRemoved::dispatch( $this->tenant, $paths );
    }


    /**
     * Keeps the referenced file and preview paths out of the deletion set.
     *
     * @param array<string, bool> $paths Candidate deletion paths
     * @param object|null $item File or version data referencing the paths
     * @return bool TRUE if no candidate paths are left
     */
    private function forget( array &$paths, ?object $item ): bool
    {
        foreach( [$item->path ?? null, ...array_values( (array) ( $item->previews ?? [] ) )] as $path )
        {
            if( ( $path = FileStorage::normalizePath( $path, $this->tenant ) ) !== null ) {
                unset( $paths[$path] );
            }
        }

        return !$paths;
    }


    /**
     * Returns the valid paths grouped by the ID of the file owning them.
     *
     * @return array<string, array<string, bool>> Paths as keys by lower case file ID
     */
    protected function owners(): array
    {
        $owners = [];

        foreach( $this->paths as $path )
        {
            if( ( $path = FileStorage::normalizePath( $path, $this->tenant ) ) !== null
                && ( $owner = FileStorage::owner( $this->tenant, $path ) ) !== null ) {
                $owners[strtolower( $owner )][$path] = true;
            }
        }

        return $owners;
    }
}
