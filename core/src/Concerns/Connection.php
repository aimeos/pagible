<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\DB;


/**
 * Uses the configured CMS database connection for the model.
 */
trait Connection
{
    /**
     * Sets the configured connection when the model is created.
     *
     * The configuration is only looked up once per model because the connection
     * name is read several times for each model, e.g. when hydrating and reading the ID.
     */
    public function initializeConnection() : void
    {
        $this->connection ??= DB::name();
    }
}
