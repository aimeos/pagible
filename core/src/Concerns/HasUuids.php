<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUuids as LaravelUuids;


/**
 * Provides portable UUID generation and SQL Server representation.
 */
trait HasUuids
{
    use LaravelUuids {
        newUniqueId as private uuid;
    }

    /** @var array<string, bool> SQL Server usage by model class and connection name */
    private static array $sqlsrv = [];


    /**
     * Returns IDs in the canonical SQL Server UUID representation.
     */
    public function getIdAttribute( ?string $value ) : ?string
    {
        return $value !== null && $this->sqlsrv()
            ? strtoupper( $value )
            : $value;
    }


    /**
     * Tests if the attribute has an accessor, ignoring the one of the ID.
     *
     * Eloquent's pluck() creates a model for each value of attributes with accessors.
     * Plucked IDs are read from the database and SQL Server already returns its
     * uniqueidentifier values in upper case, so they don't need the ID accessor.
     *
     * @param string $key Attribute name
     */
    public function hasAnyGetMutator( $key ) : bool
    {
        if( $key === 'id' ) {
            return false;
        }

        return parent::hasAnyGetMutator( $key );
    }


    /**
     * Generates a UUID using the canonical SQL Server representation.
     */
    public function newUniqueId() : string
    {
        $id = $this->uuid();

        return $this->sqlsrv() ? strtoupper( $id ) : $id;
    }


    /**
     * Assigns missing IDs without reading them through the accessor.
     */
    public function setUniqueIds() : void
    {
        foreach( $this->uniqueIds() as $column ) {
            $this->attributes[$column] ??= $this->newUniqueId();
        }
    }


    /**
     * Tests if the model uses a SQL Server connection.
     *
     * The driver is cached per model class and connection name because the ID accessor is evaluated for each ID read.
     */
    private function sqlsrv() : bool
    {
        $key = static::class . '|' . $this->getConnectionName();
        return self::$sqlsrv[$key] ??= $this->getConnection()->getDriverName() === 'sqlsrv';
    }
}
