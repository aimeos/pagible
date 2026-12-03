<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests\Typo3;

use Aimeos\Cms\Import\Typo3;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\ImportTestAbstract;


/**
 * Base class of the TYPO3 import tests with the helpers creating the TYPO3 records.
 */
abstract class TestAbstract extends ImportTestAbstract
{
    /**
     * Returns a TYPO3 reader which returns the results of the callbacks instead of reading the database.
     *
     * The methods without callback return no records.
     *
     * @param array<string, \Closure> $methods Callbacks by method name which get the arguments of the method
     */
    protected function reader( array $methods = [] ): Typo3\Reader
    {
        return new class( DB::connection(), $methods ) extends Typo3\Reader {
            /** @param array<string, \Closure> $methods */
            public function __construct( Connection $db, protected array $methods )
            {
                parent::__construct( $db );
            }

            public function content( array $pids ): Collection
            {
                return $this->call( __FUNCTION__, func_get_args() );
            }

            public function contentRecords( array $uids ): Collection
            {
                return $this->call( __FUNCTION__, func_get_args() );
            }

            public function contentTranslations( array $uids, int $langUid ): Collection
            {
                return $this->call( __FUNCTION__, func_get_args() );
            }

            public function translatedContent( array $pids, array $langUids ): Collection
            {
                return $this->call( __FUNCTION__, func_get_args() );
            }

            public function shortcuts(): Collection
            {
                return $this->call( __FUNCTION__, func_get_args() );
            }

            public function items( string $table, array $uids, array $columns = [] ): Collection
            {
                return $this->call( __FUNCTION__, func_get_args() );
            }

            public function references( string $table, array $fields, array $uids ): Collection
            {
                return $this->call( __FUNCTION__, func_get_args() );
            }

            public function collectionFiles( array $uids ): array
            {
                return $this->call( __FUNCTION__, func_get_args(), ['refs' => Collection::make(), 'skipped' => []] );
            }

            public function filesByIdentifier( array $identifiers ): Collection
            {
                return $this->call( __FUNCTION__, func_get_args() );
            }

            public function filesByUid( array $uids ): Collection
            {
                return $this->call( __FUNCTION__, func_get_args() );
            }

            public function processedFiles( array $identifiers ): array
            {
                return $this->call( __FUNCTION__, func_get_args(), [] );
            }

            public function storageConfigs(): array
            {
                return $this->call( __FUNCTION__, func_get_args(), [] );
            }

            /** @param array<int, mixed> $args */
            protected function call( string $method, array $args, mixed $default = null ): mixed
            {
                return isset( $this->methods[$method] ) ? ( $this->methods[$method] )( ...$args ) : ( $default ?? Collection::make() );
            }
        };
    }
}
