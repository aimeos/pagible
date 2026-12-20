<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Concerns\ForTenants;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\Tenancy;
use Illuminate\Console\Command;


/**
 * Updates the KiB of the stored files and their previews of the files and their versions.
 *
 * Required once after upgrading because the sizes of existing files are unknown. It can be run again
 * any time, e.g. after the stored files have been changed directly in the storage.
 */
class Sizes extends Command
{
    use ForTenants;


    /**
     * Command name
     */
    protected $signature = 'cms:sizes
        {--tenant= : Only update the files of this tenant, use --tenant= for the default (empty) tenant}
        {--id=* : Only update the files with these IDs (can be used multiple times)}';

    /**
     * Command description
     */
    protected $description = 'Updates the sizes of the stored files';


    /**
     * Execute command
     */
    public function handle(): int
    {
        if( ( $tenants = $this->tenants( ['cms_files'] ) ) === null ) {
            return self::FAILURE;
        }

        $failed = false;

        foreach( $tenants as $tenant ) {
            $failed = !Tenancy::run( $tenant, fn() => $this->tenant( $tenant ) ) || $failed;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }


    /**
     * Updates the sizes of the file and its versions.
     *
     * The live file isn't updated if it has been changed in the meantime, e.g. by publishing
     * another version, which contains its size already. Versions never change after they've been added.
     *
     * @param File $file File with the stored paths and the size
     * @return bool TRUE if a size has been changed, FALSE if not
     */
    protected function measure( File $file ) : bool
    {
        // the versions of a file share most of its stored files, so each one is requested once
        $known = [];
        $changed = false;
        $kbytes = $file->kbytes;

        if( $file->measure( $known ) !== $kbytes )
        {
            $changed = File::withTrashed()->whereKey( $file->id )
                ->where( 'path', $file->path )->where( 'kbytes', $kbytes )->where( 'updated_at', $file->updated_at )
                ->toBase()->update( ['kbytes' => $file->kbytes] ) > 0;
        }

        $versions = Version::select( 'id', 'data' )
            ->where( 'versionable_id', $file->id )
            ->where( 'versionable_type', File::class )
            ->cursor();

        foreach( $versions as $version )
        {
            $data = $version->data;
            $item = ( new File() )->forceFill( [
                'id' => $file->id,
                'disk' => $file->getAttribute( 'disk' ),
                'path' => $data->path ?? null,
                'previews' => $data->previews ?? [],
            ] );

            if( $item->measure( $known ) !== ( $data->kbytes ?? null ) )
            {
                $data->kbytes = $item->kbytes;
                Version::whereKey( $version->id )->toBase()->update( ['data' => json_encode( $data )] );
                $changed = true;
            }
        }

        return $changed;
    }


    /**
     * Updates the sizes of the files of the current tenant.
     *
     * Errors of single files, e.g. if a stored file is missing, are reported and don't stop the processing.
     *
     * @param string $tenant Tenant ID
     * @return bool TRUE if all files have been processed successfully, FALSE if not
     */
    protected function tenant( string $tenant ) : bool
    {
        $query = File::withTrashed()->select( 'id', 'disk', 'path', 'previews', 'kbytes', 'updated_at' );
        $failed = $updated = 0;

        if( $ids = (array) $this->option( 'id' ) ) {
            $query->whereIn( 'id', $ids );
        }

        foreach( $query->lazyById( 100 ) as $file )
        {
            try
            {
                $updated += (int) $this->measure( $file );
            }
            catch( \Throwable $t )
            {
                $this->error( sprintf( 'File "%s": %s', $file->id, $t->getMessage() ) );
                $failed++;
            }
        }

        $this->info( sprintf( 'Tenant "%s": %d file(s) updated, %d failed', $tenant, $updated, $failed ) );
        return !$failed;
    }
}
