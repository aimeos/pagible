<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Statamic;

use Aimeos\Cms\Import\Statamic\Assets;


/**
 * Converts the redirects and links of the Statamic entries to the URLs of the imported pages.
 */
trait Redirects
{
    /** @var array<string, int|string|null> IDs of the first child entries used by "@child" redirects by ID of the entries in the trees */
    protected array $childIds = [];
    /** ID of the first child entry of the converted entry for "@child" links or FALSE if the entry isn't in a tree */
    protected int|string|null|false $linkChild = false;
    /** Site handle of the converted translation whose links refer to its site or NULL for entries of the default site */
    protected ?string $linkSite = null;


    /**
     * Returns the link target of the redirect entry or NULL if it's no redirect.
     *
     * Redirects can point to URLs, entries like "entry::ID", assets or the first child entry by "@child".
     * Redirects to "404" show the not found page and the entries are disabled by status() instead.
     * Links to entries use the site and child set by entryPage().
     *
     * @param array<string, mixed> $data Decoded entry data
     * @param int|string|null|false $child ID of the first child entry in the tree or FALSE if the entry isn't in a tree
     * @param string $title Title of the entry used in the notice if the target can't be resolved
     * @param string|null $site Site handle of translations whose "@child" redirects point to the localized child entry
     * @return string|null URL of the redirect target or NULL if the entry isn't a redirect or the target is unknown
     */
    protected function redirect( array $data, int|string|null|false $child, string $title, ?string $site = null ): ?string
    {
        if( ( $value = $this->redirectValue( $data ) ) === null || $this->notFound( $data, $child ) !== null ) {
            return null;
        }

        $target = $value === '@child' ? $this->childUrl( $child, $site ) : $this->content->link( $value );

        if( $target === null )
        {
            // taxonomies aren't imported, so their terms have no pages
            $reason = preg_match( '/^(?:statamic:\/\/)?term::/', $value ) ? "taxonomy terms like \"{$value}\" aren't imported" : "the redirect target \"{$value}\" can't be resolved";
            $this->notice( 'Imported as page', $title, $reason );
        }

        return $target;
    }


    /**
     * Tests if the entries which the redirects point to exist and are published at once.
     *
     * @param array<int, array<string, mixed>> $data Decoded data of the entries
     */
    protected function prefetchTargets( array $data ): void
    {
        $ids = [];

        foreach( $data as $entry )
        {
            if( ( $id = $this->entryId( $this->redirectValue( $entry ) ) ) !== null && !isset( $this->paths[$id] ) ) {
                $ids[] = $id;
            }
        }

        $this->reader->prefetchEntries( $ids );
    }


    /**
     * Returns the ID of the entry the redirect value refers to.
     *
     * @param string|null $value Redirect value like "entry::ID" or "statamic://entry::ID"
     * @return string|null Entry ID or NULL if the value doesn't refer to an entry
     */
    protected function entryId( ?string $value ): ?string
    {
        return $value !== null && preg_match( '/^(?:statamic:\/\/)?entry::(.+)$/s', $value, $match ) ? $match[1] : null;
    }


    /**
     * Returns why Statamic shows the not found page instead of redirecting.
     *
     * Statamic shows the not found page for entries redirecting to "404" and if the redirect target doesn't
     * exist, e.g. "@child" redirects of entries without children or links to deleted entries or drafts.
     *
     * @param array<string, mixed> $data Decoded entry data
     * @param int|string|null|false $child ID of the first child entry used by "@child" redirects or FALSE if the entry isn't in a tree
     * @return string|null Reason or NULL if the entry isn't a redirect or Statamic redirects
     */
    protected function notFound( array $data, int|string|null|false $child ): ?string
    {
        $value = $this->redirectValue( $data );

        if( $value === '404' ) {
            return 'it redirects to "404", so Statamic shows the not found page';
        }

        if( $value === '@child' && $child === null ) {
            return 'it redirects to its first child but has none, so Statamic shows the not found page';
        }

        if( $value === '@child' && $child === false ) {
            return 'it redirects to its first child but isn\'t in a page tree, so Statamic can\'t resolve the redirect';
        }

        if( ( $id = $this->entryId( $value ) ) !== null && !isset( $this->paths[$id] ) && !$this->reader->hasEntry( $id ) ) {
            return "its redirect target \"{$value}\" doesn't exist or isn't published, so Statamic shows the not found page";
        }

        return null;
    }


    /**
     * Returns the redirect target of the entry.
     *
     * The redirect field stores the target or the target and the HTTP status like {"url": "...", "status": 301}.
     * Pagible redirects don't have a status, the status is ignored.
     *
     * @param array<string, mixed> $data Decoded entry data
     * @return string|null Redirect target or NULL if the entry isn't a redirect
     */
    protected function redirectValue( array $data ): ?string
    {
        $value = $data['redirect'] ?? null;
        $value = is_array( $value ) ? $value['url'] ?? null : $value;
        $value = is_int( $value ) ? (string) $value : $value;

        return is_string( $value ) && ( $value = trim( $value ) ) !== '' ? $value : null;
    }


    /**
     * Returns the URL of the first child entry used by "@child" redirects and links.
     *
     * @param int|string|null|false $child ID of the first child entry or NULL/FALSE if there's none
     * @param string|null $site Site handle of translations which link to the localized child entry
     * @return string|null URL of the child entry or NULL if it has no URL
     */
    protected function childUrl( int|string|null|false $child, ?string $site = null ): ?string
    {
        if( $child === null || $child === false ) {
            return null;
        }

        $local = $site !== null ? $this->localIds[$site][(string) $child] ?? null : null;

        // the page of the default site is linked absolutely from translations with an own domain
        return ( $local !== null ? $this->localUrl( $local ) : null ) ?? $this->pageUrl( (string) $child );
    }


    /**
     * Returns the URL of a Statamic reference used in links.
     *
     * Links to entries refer to the entries of the site of the converted entry with the same topmost origin
     * entry like in Statamic unless the field selects entries across sites. The "@child" links always refer
     * to the child of the entry. Links in translations with an own domain to the pages of the default site
     * are absolute.
     *
     * @param string $ref Reference like "entry::ID", "asset::container::path" or "@child" for the first child of the converted entry
     * @param bool $localize If links to entries refer to the localized entries of the site of the converted entry
     * @return string|null URL path of the imported entry, URL of the asset or NULL if it's unknown
     */
    protected function reference( string $ref, bool $localize = true ): ?string
    {
        if( $ref === '@child' ) {
            return $this->childUrl( $this->linkChild, $this->linkSite );
        }

        if( preg_match( '/^entry::(.+)$/s', $ref, $match ) )
        {
            $site = $this->linkSite;
            $root = $this->roots[$match[1]] ?? $match[1];
            $local = $localize && $site !== null ? $this->localIds[$site][$root] ?? null : null;
            $url = match( true ) {
                !$localize => null,
                $site === null => $this->pageUrl( $root ),
                $local !== null => $this->localUrl( $local ),
                default => null,
            };

            // links to entries without localized entry in the site refer to the linked entry
            return $url ?? $this->pageUrl( $match[1] ) ?? $this->localUrl( $match[1] );
        }

        $url = $this->assets->url( Assets::asset( $ref, $this->container ) );

        // asset URLs without base URL can't be linked
        return preg_match( '#^(?:https?://|/)#i', $url ) ? $url : null;
    }
}
