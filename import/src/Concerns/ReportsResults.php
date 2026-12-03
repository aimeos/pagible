<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\Import\Tally;


/**
 * Reports the progress, warnings and failures of the import on the console.
 *
 * Warnings and failed imports are counted for the summary at the end. Used by Commands.
 */
trait ReportsResults
{
    /** Maximum number of error messages of failed imports kept for the summary */
    protected const FAILURES_SIZE = 100;

    /** Number of failed imports */
    protected int $failed = 0;
    /** Number of shown warnings */
    protected int $warnings = 0;
    /** @var array<int, string> Labels and error messages of the first failed imports */
    protected array $failures = [];
    /** @var array<string, bool> Keys of the warnings which are only shown once */
    protected array $warned = [];


    /**
     * Resets the failures and warnings of a previous run of the command.
     */
    protected function resetReports(): void
    {
        $this->failures = $this->warned = [];
        $this->failed = $this->warnings = 0;
    }


    /**
     * Shows the warning only once.
     *
     * @param string $key Key of the warning, warnings with the same key are only shown once
     * @param string $message Warning message
     */
    protected function warnOnce( string $key, string $message ): void
    {
        if( !isset( $this->warned[$key] ) ) {
            $this->warn( $message );
            $this->warned[$key] = true;
        }
    }


    /**
     * Shows what was done with a page, menu item or redirect and why, like the messages of the base importer.
     *
     * The message has the format "  {what}: {subject} ({reason})", e.g. "  Disabled: About (/about) (it expired on ...)".
     *
     * @param string $what What was done, e.g. "Disabled" or "Skipped menu item"
     * @param string $subject Title, label or URL path of the page, menu item or redirect
     * @param string|null $reason Why it was done or NULL if nothing is shown
     */
    protected function notice( string $what, string $subject, ?string $reason ): void
    {
        if( $reason !== null ) {
            $this->warn( "  {$what}: {$subject} ({$reason})" );
        }
    }


    /**
     * Shows the numbers of imported, updated and unchanged pages.
     *
     * @param int $total Number of source records
     * @param string $label Plural name of the source records
     */
    protected function totals( int $total, string $label ): void
    {
        $this->info( 'Import complete. ' . $this->tally->summary( $label, $total ) );
    }


    /**
     * Shows the numbers of imported, updated and unchanged pages of additional records if there are any.
     *
     * @param Tally $tally Counts of the additional records
     * @param string $label Plural name of the additional records, e.g. "menu links"
     */
    protected function subtotals( Tally $tally, string $label ): void
    {
        if( $tally->total() ) {
            $this->info( ucfirst( $label ) . ': ' . $tally->summary( $label ) );
        }
    }


    /**
     * Shows the failed imports and their number at the end of the import.
     *
     * @return int Exit code of the command, Command::FAILURE if anything failed
     */
    protected function summary(): int
    {
        $this->printFailures();
        $this->info( "Finished with {$this->failed} failures and {$this->warnings} warnings." );

        return $this->failed > 0 ? self::FAILURE : self::SUCCESS;
    }


    /**
     * Shows the warning and counts it for the summary at the end.
     *
     * @param string $string Warning message
     * @param 'v'|'vv'|'vvv'|'quiet'|'normal'|\Symfony\Component\Console\Output\OutputInterface::VERBOSITY_*|null $verbosity Verbosity level
     */
    #[\Override]
    public function warn( $string, $verbosity = null ): void
    {
        $this->warnings++;
        parent::warn( $string, $verbosity );
    }


    /**
     * Lists the failed imports kept for the summary at the end and the number of the ones which aren't kept.
     */
    protected function printFailures(): void
    {
        if( !$this->failures ) {
            return;
        }

        $this->error( $this->failed . ' imports failed:' );

        foreach( $this->failures as $failure ) {
            $this->error( '  ' . $failure );
        }

        if( $this->failed > count( $this->failures ) ) {
            $this->error( '  ... and ' . ( $this->failed - count( $this->failures ) ) . ' more' );
        }
    }


    /**
     * Records the failed import of the record and shows the error.
     *
     * @param string $label Label of the imported record in the error message
     * @param \Exception $e Reason of the failure
     */
    protected function failedImport( string $label, \Exception $e ): void
    {
        $this->error( "  Failed to import {$label}: " . $e->getMessage() );
        $this->failed++;

        if( count( $this->failures ) < static::FAILURES_SIZE ) {
            $this->failures[] = "{$label}: " . $e->getMessage();
        }
    }
}
