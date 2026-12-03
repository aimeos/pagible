<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;


abstract class ImportTestAbstract extends CmsTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    /**
     * Base64 encoded 1x1 pixel PNG image.
     */
    protected const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';


    /**
     * Name of the in-memory SQLite connection used as source database or empty for none.
     */
    protected string $source = '';


    protected function defineEnvironment( $app )
    {
        parent::defineEnvironment( $app );

        if( $this->source !== '' )
        {
            $app['config']->set( 'database.connections.' . $this->source, [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ] );
        }
    }


    /**
     * Sets the configuration values for the test and restores the current ones afterwards.
     *
     * The configuration isn't reset between the tests, so the values must not leak into the following ones.
     *
     * @param array<string, mixed> $values Configuration values by key
     */
    protected function configure( array $values ): void
    {
        $config = array_combine( array_keys( $values ), array_map( fn( $key ) => config( $key ), array_keys( $values ) ) );
        $this->beforeApplicationDestroyed( fn() => config( $config ) );
        config( $values );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\ImportServiceProvider',
        ] );
    }


    /**
     * Returns the queries executed by the callback with the identifiers quoted like in SQLite and PostgreSQL.
     *
     * @param \Closure $fn Callback executing the queries
     * @return Collection<int, array{query: string, bindings: array<mixed>, time: float|null}>
     */
    protected function logged( Connection $db, \Closure $fn ): Collection
    {
        $db->enableQueryLog();

        try {
            $fn();
            return $this->queries( $db );
        } finally {
            $db->flushQueryLog();
            $db->disableQueryLog();
        }
    }


    /**
     * Returns the logged queries with the identifiers quoted like in SQLite and PostgreSQL.
     *
     * @return Collection<int, array{query: string, bindings: array<mixed>, time: float|null}>
     */
    protected function queries( Connection $db ): Collection
    {
        return Collection::make( $db->getQueryLog() )->map( fn( $query ) => ['query' => $this->sql( $query['query'] )] + $query );
    }


    /**
     * Returns the database rows in the type returned by the readers.
     *
     * @param array<int|string, mixed> $rows Rows by key
     * @return Collection<int|string, mixed>
     */
    protected function rows( array $rows ): Collection
    {
        return Collection::make( $rows );
    }


    /**
     * Returns the SQL statement with the identifiers quoted and the row limit added like in SQLite and PostgreSQL.
     *
     * MariaDB and MySQL quote identifiers with backticks, SQL Server with brackets and uses "top" instead of "limit".
     */
    protected function sql( string $sql ): string
    {
        $sql = strtr( $sql, ['`' => '"', '[' => '"', ']' => '"'] );
        // SQL Server tests if rows exist using "select top 1 1" instead of a subquery like the other databases
        $sql = (string) preg_replace( '/^select top 1 1 "exists" from (.*)$/s', 'select exists(select * from $1) as "exists"', $sql );
        return (string) preg_replace( '/^select top (\d+) (.*)$/s', 'select $2 limit $1', $sql );
    }
}
