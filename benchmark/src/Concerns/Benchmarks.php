<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Illuminate\Support\Facades\Auth;
use Aimeos\Cms\DB;
use Illuminate\Support\Str;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\Scout;
use Aimeos\Nestedset\NestedSet;
use Database\Seeders\BenchmarkSeeder;
use Closure;


trait Benchmarks
{
    /**
     * Run a benchmark, printing stats when done.
     *
     * @param string $name Benchmark name
     * @param Closure $fn Benchmark closure
     * @param bool $readOnly If true, skip transaction wrapping
     * @param bool $searchSync If true, keep search syncing enabled
     */
    protected function benchmark( string $name, Closure $fn, bool $readOnly = false, int $tries = 100, bool $searchSync = false ): void
    {
        DB::connection()->disableQueryLog();

        $run = function() use ( $fn, $readOnly ) {

            if( $readOnly )
            {
                $start = hrtime( true );
                $fn();
                $elapsed = hrtime( true ) - $start;
            }
            else
            {
                DB::connection()->beginTransaction();

                try {
                    $start = hrtime( true );
                    $fn();
                    $elapsed = hrtime( true ) - $start;
                } finally {
                    DB::connection()->rollBack();
                }
            }

            return $elapsed;
        };

        $execute = fn() => $searchSync ? $run() : Scout::mute( Version::TYPES, $run );

        // Warmup iteration
        $execute();

        $verbose = $this->output->isVerbose();
        $queryTimes = [];
        $durations = [];
        $peaks = [];

        if( $verbose ) {
            DB::connection()->enableQueryLog();
        }

        gc_disable();

        for( $i = 0; $i < $tries; $i++ )
        {
            gc_collect_cycles();
            memory_reset_peak_usage();

            $before = memory_get_peak_usage();
            $durations[] = $execute();
            $peaks[] = memory_get_peak_usage() - $before;

            if( $verbose )
            {
                $log = DB::connection()->getQueryLog();
                DB::connection()->flushQueryLog();

                foreach( $log as $q ) {
                    $queryTimes[$q['query']]['times'][] = $q['time'] * 1_000_000;
                    $queryTimes[$q['query']]['bindings'] = $q['bindings'];
                }
            }
        }

        gc_enable();

        if( $verbose ) {
            DB::connection()->disableQueryLog();
        }

        $readOnly || $this->reanalyze();

        $stats = $this->stats( $durations, $peaks );

        $this->line( sprintf(
            ' %-18s %9s %9s %9s %9s %9s %9s',
            $name,
            $this->format( $stats['min'] ),
            $this->format( $stats['max'] ),
            $this->format( $stats['avg'] ),
            $this->format( $stats['med'] ),
            $this->format( $stats['p90'] ),
            $this->formatMem( $stats['peak'] ),
        ) );

        if( $verbose )
        {
            foreach( $queryTimes as $sql => $entry )
            {
                $type = strtoupper( strtok( ltrim( $sql ), ' ' ) ?: '' );
                $qStats = $this->stats( $entry['times'] );
                $this->line( sprintf(
                    '   %-16s %9s %9s %9s %9s %9s',
                    $type,
                    $this->format( $qStats['min'] ),
                    $this->format( $qStats['max'] ),
                    $this->format( $qStats['avg'] ),
                    $this->format( $qStats['med'] ),
                    $this->format( $qStats['p90'] ),
                ) );

                if( $this->output->isVeryVerbose() ) {
                    $this->line( '     ' . $sql );
                }

                if( $this->output->isDebug() )
                {
                    foreach( $this->explain( $sql, $entry['bindings'] ) as $line ) {
                        $this->line( '       ' . $line );
                    }
                }
            }

            $this->line( '' );
        }
    }


    /**
     * Add an unpublished draft copying the latest version of the item.
     *
     * @param PageView|Element|File $item Item to add the draft to
     */
    protected function draft( PageView|Element|File $item ): void
    {
        $version = $item->versions()->forceCreate( [
            'lang' => 'en',
            'data' => (array) $item->latest?->data,
            'aux' => (array) $item->latest?->aux,
            'published' => false,
            'editor' => 'benchmark',
        ] );
        $item instanceof PageView
            ? PageView::withoutSyncingToSearch( fn() => $item->variant->update( ['latest_id' => $version->id] ) )
            : $item->forceFill( ['latest_id' => $version->id] )->saveQuietly();
        $item->setRelation( 'latest', $version );
    }


    /**
     * Get the query execution plan for a SQL statement.
     *
     * @param string $sql SQL query
     * @param array<mixed> $bindings Query bindings
     * @return array<int, string> Plan lines
     */
    protected function explain( string $sql, array $bindings ): array
    {
        $driver = DB::connection()->getDriverName();

        try
        {
            if( $driver === 'sqlsrv' ) {
                return $this->showplan( $sql, $bindings );
            }

            $prefix = $driver === 'sqlite' ? 'EXPLAIN QUERY PLAN ' : 'EXPLAIN ';
            $rows = DB::connection()->select( $prefix . $sql, $bindings );

            // SQLite returns the plan step in the "detail" column, other drivers in multiple columns
            return array_map( fn( $row ) => ( (array) $row )['detail'] ?? implode( ' | ', (array) $row ), $rows );
        }
        catch( \Throwable $e )
        {
            return ['EXPLAIN failed: ' . $e->getMessage(), $e->getTraceAsString()];
        }
    }


    /**
     * Get the estimated execution plan of a SQL Server statement.
     *
     * SHOWPLAN_TEXT returns the plan instead of executing the statement but only for
     * non-RPC batches, so the bindings are inlined by emulating the prepared statement.
     *
     * @param string $sql SQL query
     * @param array<mixed> $bindings Query bindings
     * @return array<int, string> Plan lines
     */
    protected function showplan( string $sql, array $bindings ): array
    {
        $conn = DB::connection();
        $pdo = $conn->getPdo();
        $lines = [];

        $pdo->exec( 'SET SHOWPLAN_TEXT ON' );

        try
        {
            $stmt = $pdo->prepare( $sql, [\PDO::ATTR_EMULATE_PREPARES => true] );
            $conn->bindValues( $stmt, $conn->prepareBindings( $bindings ) );
            $stmt->execute();

            // the first result set contains the statement, the next ones its plan
            do
            {
                if( $stmt->columnCount() > 0 ) {
                    array_push( $lines, ...$stmt->fetchAll( \PDO::FETCH_COLUMN ) );
                }
            }
            while( $stmt->nextRowset() );
        }
        finally
        {
            $pdo->exec( 'SET SHOWPLAN_TEXT OFF' );
        }

        return array_slice( $lines, 1 );
    }


    /**
     * Load the benchmark items and add unpublished drafts for the publish benchmarks.
     *
     * Each benchmark iteration is rolled back, so the same items can be reused.
     *
     * @param string $domain Domain name
     * @param bool $all TRUE to add drafts for the element and file too, FALSE for the page only
     * @return array{root: PageView, page: PageView, parent: PageView, element: Element, file: File, trashed: array{page: PageView, element: Element, file: File}}
     */
    protected function fixtures( string $domain, bool $all = false ): array
    {
        $root = PageView::where( 'tag', 'root' )->where( 'domain', $domain )->firstOrFail();

        // pages with translations, so the page operations include their language variants
        $pages = PageView::where( 'tag', '!=', 'root' )->whereIn( 'id', PageVariant::where( 'lang', BenchmarkSeeder::TRANSLATION )->select( 'page_id' ) );
        $pages = $pages->exists() ? $pages : PageView::where( 'tag', '!=', 'root' );

        $count = $pages->count();
        $page = $pages->orderBy( NestedSet::LFT )->skip( (int) floor( $count / 2 ) )->firstOrFail();

        $parent = PageView::where( NestedSet::DEPTH, 1 )
            ->whereNotIn( 'id', $page->ancestors()->get()->pluck( 'id' ) )->firstOrFail();

        $element = Element::where( 'editor', 'benchmark' )->firstOrFail();
        $file = File::where( 'editor', 'benchmark' )->firstOrFail();

        foreach( $all ? [$page, $element, $file] : [$page] as $item )
        {
            $this->draft( $item );
        }

        // Pre-seeded soft-deleted items for the restore benchmarks
        $trashed = [
            'page' => PageView::onlyTrashed()->firstOrFail(),
            'element' => Element::onlyTrashed()->where( 'editor', 'benchmark' )->firstOrFail(),
            'file' => File::onlyTrashed()->where( 'editor', 'benchmark' )->firstOrFail(),
        ];

        return compact( 'root', 'page', 'parent', 'element', 'file', 'trashed' );
    }


    /**
     * Compute min/max/avg/median/p90 from nanosecond durations.
     *
     * @param array<int, int|float> $durations Durations in nanoseconds
     * @param array<int, int|float> $peaks Peak memory usages in bytes
     * @return array<string, float> Stats in nanoseconds
     */
    protected function stats( array $durations, array $peaks = [] ): array
    {
        sort( $durations );
        $count = count( $durations );

        return [
            'min' => $durations[0],
            'max' => $durations[$count - 1],
            'avg' => array_sum( $durations ) / $count,
            'med' => ( $durations[intdiv( $count - 1, 2 )] + $durations[intdiv( $count, 2 )] ) / 2,
            'p90' => $durations[(int) ceil( $count * 0.9 ) - 1],
            'peak' => $peaks ? max( $peaks ) : 0,
        ];
    }


    /**
     * Format bytes to human-readable string.
     *
     * @param int|float $num Bytes
     * @return string Formatted string
     */
    protected function formatMem( int|float $num ): string
    {
        return number_format( $num / 1024, 1, '.', '' ) . 'KB';
    }


    /**
     * Format nanoseconds to human-readable string.
     *
     * @param int|float $ns Nanoseconds
     * @return string Formatted string
     */
    protected function format( int|float $ns ): string
    {
        $ms = $ns / 1_000_000;
        return number_format( $ms, 2, '.', '' ) . 'ms';
    }


    /**
     * Create a benchmark user with full CMS permissions.
     *
     * @return \Illuminate\Foundation\Auth\User
     */
    protected function user(): \Illuminate\Foundation\Auth\User
    {
        $userClass = config( 'auth.providers.users.model', 'App\\Models\\User' );
        // users created outside of the rolled back transactions remain for later runs
        $user = $userClass::where( 'email', 'benchmark@example.com' )->first() ?? new $userClass();

        if( !$user instanceof \Illuminate\Foundation\Auth\User ) {
            throw new \RuntimeException( 'User model must extend Illuminate\Foundation\Auth\User' );
        }

        $user->forceFill( [
            'name' => 'Benchmark User',
            'email' => 'benchmark@example.com',
            'password' => bcrypt( Str::random( 64 ) ),
            'cmsperms' => ['*'],
        ] )->save();

        $user->setAttribute( 'tenant_id', \Aimeos\Cms\Tenancy::value() );

        return $user;
    }


    /**
     * Run the closure as logged in benchmark user.
     *
     * No transaction is wrapped around the closure because reanalyze() can't run inside
     * of one, the user and the drafts of fixtures() remain until --unseed removes them.
     *
     * @param Closure $fn Closure receiving the benchmark user
     */
    protected function login( Closure $fn ): void
    {
        $user = $this->user();
        Auth::login( $user );

        try {
            $fn( $user );
        } finally {
            Auth::logout();
            Auth::guard()->forgetUser();
        }
    }


    /**
     * Updates the MySQL and MariaDB table statistics again after rolled back writes.
     *
     * InnoDB lowers its row count estimates after rolled back benchmarks like "Page delete"
     * and doesn't correct them, so later queries get plans for nearly empty tables otherwise.
     * Skipped inside transactions because ANALYZE TABLE commits them implicitly.
     */
    protected function reanalyze(): void
    {
        $db = DB::connection();

        if( $db->transactionLevel() === 0 && in_array( $db->getDriverName(), ['mysql', 'mariadb'], true ) ) {
            ( new BenchmarkSeeder() )->analyze();
        }
    }


    /**
     * Print the benchmark table header.
     */
    protected function header(): void
    {
        $this->line( '' );
        $this->line( sprintf(
            ' %-18s %9s %9s %9s %9s %9s %9s',
            'Benchmark', 'Min', 'Max', 'Avg', 'Med', 'P90', 'Peak'
        ) );
        $this->line( ' ' . str_repeat( "\u{2500}", 78 ) );
    }


    /**
     * Validate common options, set up the tenant and return the options.
     *
     * Existing benchmark data is required unless --unseed is passed.
     *
     * @return array{domain: string, tenant: string, tries: int, unseed: bool}|null Options or NULL if invalid
     */
    protected function settings(): ?array
    {
        $domain = (string) ( $this->option( 'domain' ) ?: '' );
        $tenant = (string) $this->option( 'tenant' );
        $tries = (int) $this->option( 'tries' );
        $unseed = (bool) ( $this->input->getOptions()['unseed'] ?? false ); // not all commands have the option

        if( empty( $tenant ) )
        {
            $this->error( 'The --tenant option must not be empty.' );
            return null;
        }

        if( $tries <= 0 )
        {
            $this->error( 'The --tries option must be greater than 0.' );
            return null;
        }

        if( app()->isProduction() && !$this->option( 'force' ) )
        {
            $this->error( 'Use --force to run in production.' );
            return null;
        }

        \Aimeos\Cms\Tenancy::set( $tenant );

        if( !$unseed && !PageView::where( 'editor', 'benchmark' )->exists() )
        {
            $this->error( 'No benchmark data found. Run `php artisan cms:benchmark --seed` first.' );
            return null;
        }

        return ['domain' => $domain, 'tenant' => $tenant, 'tries' => $tries, 'unseed' => $unseed];
    }
}
