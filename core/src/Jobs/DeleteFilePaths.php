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
        FileStorage::storageLock( $this->tenant, fn() => $this->delete( $this->unused() ) );
    }


    /**
     * Returns the valid paths which aren't referenced by their file or its versions.
     *
     * Uses one query for all files and one for their versions.
     *
     * @return list<string> Unreferenced paths
     */
    protected function unused(): array
    {
        if( !( $owners = $this->owners() ) ) {
            return [];
        }

        $files = File::withoutTenancy()->withTrashed()->select( 'id', 'path', 'previews' )
            ->where( 'tenant_id', $this->tenant )
            ->whereIn( 'id', array_keys( $owners ) )
            ->get();

        $pending = [];

        foreach( $files as $file )
        {
            if( $this->forget( $owners[$id = (string) $file->id], $file ) ) {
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
            $id = (string) $version->versionable_id;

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
     * @param list<string> $paths Unreferenced paths
     */
    private function delete( array $paths ): void
    {
        if( $paths )
        {
            foreach( ['public', 'private'] as $disk ) {
                FileStorage::disk( $disk )->delete( $paths );
            }

            FilesRemoved::dispatch( $this->tenant, $paths );
        }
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
     * @return array<string, array<string, bool>> Paths as keys by file ID
     */
    private function owners(): array
    {
        $owners = [];

        foreach( $this->paths as $path )
        {
            if( ( $path = FileStorage::normalizePath( $path, $this->tenant ) ) !== null
                && ( $owner = FileStorage::owner( $this->tenant, $path ) ) !== null ) {
                $owners[$owner][$path] = true;
            }
        }

        return $owners;
    }
}
