<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Models;

use Aimeos\Nestedset\NestedSet;


/**
 * Nav model
 *
 * @property bool $access_exists
 * @property bool $access_allowed
 */
class Nav extends PageView
{
    /** @var list<string> Columns required by navigation and ancestor projections */
    public const SELECT_COLUMNS = [
        'id', 'variant_id', 'tenant_id', 'parent_id', 'name', 'title', 'tag', 'path', 'domain', 'lang', 'source', 'to',
        'status', 'config', 'latest_id', NestedSet::LFT, NestedSet::RGT, NestedSet::DEPTH,
    ];


    /**
     * Finds the lightweight published page projection for a frontend route.
     *
     * The returned model is partial and must be treated as read-only.
     *
     * @param string $path Page URL segment
     * @param string $domain Requested domain
     * @return self|null Partial page with access_exists (and access_allowed for access links) or NULL if not found
     */
    public static function lookup( string $path, string $domain ) : ?self
    {
        $query = self::query()
            ->allVariants()
            ->select( 'id', 'variant_id', 'tenant_id', 'domain', 'path', 'to', 'cache', 'status' );

        // without access links, only access_exists is added
        PageAccess::flags( $query, null );

        return $query->whereIn( 'status', [1, 2] )
            ->where( 'domain', $domain )
            ->where( 'path', $path )
            ->first();
    }


    /**
     * Returns the first non-null config value of the published public root pages, in tree order.
     *
     * Used for publicly cacheable files, so restricted root pages are skipped for all users.
     *
     * @param string $domain Requested domain, empty to match all domains
     * @param \Closure(self): mixed $fn Receives each partial, read-only root page and returns its value or NULL
     * @param string|null $lang Language of the root page variants, NULL for the source variants
     * @return mixed First non-null value or NULL if no root page provides one
     */
    public static function rootConfig( string $domain, \Closure $fn, ?string $lang = null ) : mixed
    {
        $query = self::query()
            ->when( (string) $lang !== '', fn( $q ) => $q->visible( (string) $lang ) )
            ->whereNull( 'parent_id' )
            ->whereIn( 'status', [1, 2] )
            ->when( $domain !== '', fn( $q ) => $q->where( 'domain', $domain ) )
            ->wherePublic();

        // sort the IDs only, MySQL fails with "Out of sort memory" if sorted rows contain large configs
        foreach( ( clone $query )->orderBy( NestedSet::LFT )->pluck( 'id' ) as $id )
        {
            if( ( $page = ( clone $query )->select( 'config' )->whereKey( $id )->first() ) && ( $value = $fn( $page ) ) !== null )
            {
                return $value;
            }
        }

        return null;
    }


    /**
     * Returns the text content of the page.
     *
     * @return string Text content
     */
    public function __toString() : string
    {
        return trim( ( $this->name ?? '' ) . "\n" . ( $this->title ?? '' ) );
    }
}
