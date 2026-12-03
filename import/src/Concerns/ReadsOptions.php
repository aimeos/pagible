<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\Import\Date;


/**
 * Reads the options of the import commands.
 *
 * The --since option keeps the pages of records which weren't changed since as imported before. Used by Commands.
 */
trait ReadsOptions
{
    /** @var int|null Timestamp of the --since option, records changed before are kept as imported before */
    protected ?int $since = null;
    /** @var array<int|string, int> Last modification timestamps of the source records by ID */
    protected array $changed = [];


    /**
     * Returns the value of a command option as string or an empty string if the command has no such option.
     */
    protected function stringOption( string $name ): string
    {
        $value = $this->hasOption( $name ) ? $this->option( $name ) : null;
        return is_scalar( $value ) ? (string) $value : '';
    }


    /**
     * Returns the comma separated values of the option.
     *
     * @return array<int, string> Non-empty values
     */
    protected function listOption( string $name ): array
    {
        return array_values( array_filter( array_map( 'trim', explode( ',', $this->stringOption( $name ) ) ), fn( $value ) => $value !== '' ) );
    }


    /**
     * Sets the time of the --since option.
     *
     * @param \DateTimeZone|null $timezone Time zone of dates without time zone or NULL for the one of the application
     * @return bool TRUE if the option is valid or not given, FALSE if not
     */
    protected function sinceOption( ?\DateTimeZone $timezone = null ): bool
    {
        $this->since = null;
        $this->changed = [];

        if( ( $since = $this->stringOption( 'since' ) ) === '' ) {
            return true;
        }

        try {
            // the same parser as strtotime(), which only uses the time zone of the application
            $this->since = ( new \DateTimeImmutable( $since, $timezone ) )->getTimestamp();
        } catch( \Exception ) {
            $this->error( "Invalid date for --since: {$since}" );
            return false;
        }

        return true;
    }


    /**
     * Tests if the source record wasn't changed since the date of the --since option.
     *
     * Records without known modification time are changed.
     *
     * @param int|string $id ID of the source record
     * @return bool TRUE if the page of the record is kept as imported before
     */
    protected function unchangedSince( int|string $id ): bool
    {
        return $this->since !== null && ( $this->changed[$id] ?? Date::UNKNOWN_TIME ) < $this->since;
    }


    /**
     * Returns the roles of the source CMS mapped to the Pagible access values from the --role option.
     *
     * @param string $label Name of the source CMS, e.g. "WordPress"
     * @return array<string, string>|null Pagible access values by role or NULL if a value is invalid
     */
    protected function roleOption( string $label ): ?array
    {
        $roles = [];

        foreach( (array) $this->option( 'role' ) as $value )
        {
            // the role and the access value must both contain more than whitespace like in "editor:staff"
            if( !is_string( $value ) || !preg_match( '/^\s*([^:]*[^:\s])\s*:\s*(\S.*?)\s*$/s', $value, $m ) ) {
                $this->error( "Invalid {$label} role: " . ( is_string( $value ) ? $value : '' ) );
                return null;
            }

            $roles[$m[1]] = $m[2];
        }

        return $roles;
    }
}
