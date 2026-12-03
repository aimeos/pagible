<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Statamic;

use Aimeos\Cms\Import\Tables;
use Illuminate\Database\Connection;


/**
 * Reads the site defaults of the SEO Pro addon and merges them with the section defaults and the SEO values of the entries.
 */
class Seo
{
    /** @var array<string, array<string, mixed>> SEO Pro site defaults by site handle */
    protected array $defaults = [];
    /** @var array<string, mixed>|null SEO Pro addon settings, empty if they aren't stored in the database */
    protected ?array $settings = null;


    /**
     * @param Connection $db Connection to the Statamic database
     * @param Tables $tables Tables and columns of the Statamic database
     * @param string $site Statamic site handle
     * @param \Closure(string): array<string, mixed> $collection Returns the settings of the collection by handle
     * @param int|null $siteCount Number of the sites stored in the database or NULL to count them if needed
     */
    public function __construct( protected Connection $db, protected Tables $tables, protected string $site, protected \Closure $collection, protected ?int $siteCount = null )
    {
    }


    /**
     * Tests if the SEO Pro settings like its site defaults are stored in the database.
     *
     * Older SEO Pro versions store them in the "content/seo.yaml" file instead.
     */
    public function stored(): bool
    {
        return $this->settings() !== [];
    }


    /**
     * Returns the SEO Pro section and site defaults which SEO Pro uses if a field referenced by the entry is empty.
     *
     * @param object $entry Statamic entry
     * @return array<int, array<string, mixed>> Section and site defaults without inherited values
     */
    public function fallbacks( object $entry ): array
    {
        $inject = Reader::decode( ( $this->collection )( (string) ( $entry->collection ?? '' ) )['inject'] ?? [] );

        return [
            is_array( $inject['seo'] ?? null ) ? $this->filled( $inject['seo'] ) : [],
            $this->filled( $this->defaults( (string) ( $entry->site ?? $this->site ) ) ),
        ];
    }


    /**
     * Returns the SEO values of the entry merged with the section and site defaults like SEO Pro.
     *
     * Collections disabling SEO only disable it for entries without own SEO values, the site defaults are used for the others.
     *
     * @param mixed $own SEO values of the entry, FALSE if SEO is disabled
     * @param mixed $section Section defaults injected by the collection, FALSE if SEO is disabled
     * @param string $site Site handle of the entry
     * @return array<string, mixed> Merged SEO values, empty if there are none or SEO is disabled
     */
    public function values( mixed $own, mixed $section, string $site ): array
    {
        if( $own === false || $section === false && !is_array( $own ) ) {
            return [];
        }

        // inherited values are left out and don't overwrite the defaults
        return array_replace( $this->filled( $this->defaults( $site ) ), is_array( $section ) ? $this->filled( $section ) : [], is_array( $own ) ? $this->filled( $own ) : [] );
    }


    /**
     * Returns the SEO Pro site defaults of the site.
     *
     * SEO Pro stores its site defaults in its addon settings, by site handle if there are several sites.
     * Sites inherit the defaults of their origin site.
     *
     * @param string $site Site handle
     * @return array<string, mixed> Site defaults, empty if they aren't stored in the database
     */
    protected function defaults( string $site ): array
    {
        if( isset( $this->defaults[$site] ) ) {
            return $this->defaults[$site];
        }

        $defaults = Reader::decode( $this->settings()['site_defaults'] ?? [] );
        $origins = Reader::decode( $this->settings()['site_defaults_sites'] ?? [] );
        // the defaults are stored by site handle if multiple sites exist
        if( ( $this->siteCount ??= count( Reader::sites( $this->db ) ?? [] ) ) < 2 && !is_array( $defaults[$site] ?? null ) ) {
            return $this->defaults[$site] = $defaults;
        }

        $chain = [];

        for( $handle = $site; is_string( $handle ) && !isset( $chain[$handle] ) && count( $chain ) <= Reader::ORIGIN_DEPTH; $handle = $origins[$handle] ?? null ) {
            $chain[$handle] = Reader::decode( $defaults[$handle] ?? [] );
        }

        return $this->defaults[$site] = array_replace( ...array_reverse( array_values( $chain ) ) ?: [[]] );
    }


    /**
     * Returns the SEO Pro settings stored in the addon settings.
     *
     * @return array<string, mixed> SEO Pro settings, empty if they aren't stored in the database
     */
    protected function settings(): array
    {
        if( $this->settings === null )
        {
            $this->settings = [];

            if( $this->tables->has( 'addon_settings' ) && ( $row = $this->db->table( 'addon_settings' )->where( 'addon', 'statamic/seo-pro' )->first( ['settings'] ) ) ) {
                $this->settings = Reader::decode( $row->settings );
            }
        }

        return $this->settings;
    }


    /**
     * Returns the values which aren't NULL.
     *
     * @param array<string, mixed> $values Values by key
     * @return array<string, mixed> Values without NULL values
     */
    protected function filled( array $values ): array
    {
        return array_filter( $values, fn( $value ) => $value !== null );
    }
}
