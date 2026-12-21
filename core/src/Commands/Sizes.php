<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Concerns\ForTenants;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\FileStorage;
use Aimeos\Cms\Tenancy;
use Illuminate\Console\Command;


/**
 * Updates the KiB of the files stored in the directories of the files.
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
        {--tenant= : Only update the files of this tenant, use --tenant= for the default (empty) tenant}';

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
     * Updates the sizes of the files of the current tenant.
     *
     * @param string $tenant Tenant ID
     * @return bool TRUE if the storage of the tenant has been listed, FALSE if not
     */
    protected function tenant( string $tenant ) : bool
    {
        // timestamps are stored without fractions of seconds
        $start = now()->startOfSecond();
        $updated = 0;
        $sizes = [];

        try {
            // one listing per disk instead of one per file
            foreach( ['public', 'private'] as $disk ) {
                $sizes[$disk] = FileStorage::sizes( $tenant, $disk );
            }
        } catch( \Throwable $t ) {
            $this->error( sprintf( 'Tenant "%s": %s', $tenant, $t->getMessage() ) );
            return false;
        }

        foreach( File::withTrashed()->select( 'id', 'tenant_id', 'disk', 'kbytes', 'updated_at' )->lazyById( 100 ) as $file )
        {
            // files saved while listing may have changed their stored files, so their directories are listed again
            $bytes = $file->updated_at < $start ? $sizes[(string) $file->disk][strtolower( (string) $file->id )] ?? 0 : null;
            $updated += (int) $file->measure( $bytes );
        }

        $this->info( sprintf( 'Tenant "%s": %d file(s) updated', $tenant, $updated ) );
        return true;
    }
}
