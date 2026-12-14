<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Scout;
use Database\Seeders\BenchmarkSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;


class Benchmark extends Command
{
    /**
     * Command name
     */
    protected $signature = 'cms:benchmark
        {--tenant=benchmark : Tenant ID}
        {--domain= : Domain name}
        {--pages=10000 : Total number of pages to create}
        {--tries=100 : Number of iterations per benchmark}
        {--chunk=50 : Rows per bulk insert batch}
        {--seed : Seed benchmark data and exit}
        {--unseed : Remove all benchmark data and exit}
        {--force : Force the operation to run in production}';

    /**
     * Command description
     */
    protected $description = 'Seeds benchmark data and runs performance benchmarks across all CMS packages';


    /**
     * Execute command
     */
    public function handle(): int
    {
        if( app()->isProduction() && !$this->option( 'force' ) )
        {
            $this->error( 'Use --force to run in production.' );
            return self::FAILURE;
        }

        $tenant = $this->option( 'tenant' );

        if( empty( $tenant ) || !is_string( $tenant ) )
        {
            $this->error( 'The --tenant option must be a non-empty string.' );
            return self::FAILURE;
        }

        \Aimeos\Cms\Tenancy::set( $tenant );

        $domain = $this->option( 'domain' );

        if( empty( $domain ) || !is_string( $domain ) )
        {
            $this->error( 'The --domain option must be a non-empty string.' );
            return self::FAILURE;
        }

        // Discover sub-package benchmark commands
        $commands = collect( Artisan::all() )
            ->filter( fn( $cmd, $name ) => str_starts_with( $name, 'cms:benchmark:' ) )
            ->keys()
            ->sort();

        // Unseed mode
        if( $this->option( 'unseed' ) )
        {
            foreach( $commands as $command )
            {
                // only the commands storing data can remove it
                if( !Artisan::all()[$command]->getDefinition()->hasOption( 'unseed' ) ) {
                    continue;
                }

                $this->call( $command, [
                    '--unseed' => true,
                    '--tenant' => $tenant,
                    '--domain' => $domain,
                    '--force' => true,
                ] );
            }

            return self::SUCCESS;
        }

        // Seed phase
        if( $this->option( 'seed' ) )
        {
            return $this->seed( $domain );
        }

        // Run sub-package benchmark commands
        $sharedOptions = [
            '--tenant' => $tenant,
            '--domain' => $domain,
            '--tries' => $this->option( 'tries' ),
            '--force' => true,
        ];

        foreach( $commands as $command )
        {
            $this->comment( sprintf( '  Running %s', $command ) );
            $this->call( $command, $sharedOptions );
        }

        $this->info( 'All benchmarks complete.' );

        return self::SUCCESS;
    }


    /**
     * Seed benchmark data.
     */
    protected function seed( string $domain ): int
    {
        $pages = (int) $this->option( 'pages' );
        $chunk = (int) $this->option( 'chunk' );

        $this->info( "Seeding {$pages} benchmark pages" );

        $fileCount = max( 2, intdiv( $pages, 10 ) );
        $totalRows = $pages + $fileCount + 1 + ( $pages + $fileCount ) + ( $pages * 4 ) + intdiv( $pages + 1, 2 ) * 6; // incl. translations of every second page
        $bar = $this->output->createProgressBar( $totalRows );
        $bar->setFormat( ' [%bar%] %percent:3s%% %elapsed%' );

        $seeder = new BenchmarkSeeder();
        $seeder->run( $domain, 'benchmark', $pages, $chunk, function( int $count ) use ( $bar ) {
            $bar->advance( $count );
        } );

        BenchmarkCore::invalidate( $domain );

        // the seeder doesn't index the data
        Scout::rebuild();
        $seeder->analyze( ['cms_index'] );

        $bar->finish();
        $this->newLine();
        $this->info( 'Seeding complete.' );

        return self::SUCCESS;
    }

}
