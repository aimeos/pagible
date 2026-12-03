<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Statamic;

use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Statamic\Reader;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Utils;
use Illuminate\Support\Collection;


/**
 * Imports the localized Statamic entries of the other sites as page translations.
 */
trait Translations
{
    /** @var array<string, array{site: string, path: string}> Sites and URL paths of the published localized entries by ID */
    protected array $localPaths = [];
    /** @var array<string, array<string, string>> IDs of the localized entries by site handle and ID of their topmost origin */
    protected array $localIds = [];
    /** @var array<string, string> IDs of the topmost origin entries by ID of the localized entries */
    protected array $roots = [];
    /** @var array<string, string> URL paths of the localized entries without URI and slug generated from their titles by ID */
    protected array $localTitles = [];
    /** @var array<string, true> URL paths of the localized entries by domain and path key, see localTitlePath() */
    protected array $localKeys = [];


    /**
     * Forgets the indexed localized entries before the entries are indexed again.
     */
    protected function resetLocalized(): void
    {
        $this->localPaths = $this->localIds = $this->roots = $this->localTitles = $this->localKeys = [];
    }


    /**
     * Creates or updates the variants of the imported pages from the translations of their entries.
     *
     * @param Collection<array-key, \stdClass> $entries Imported entries
     * @param array<string, PageView> $pages Pages of the imported entries by entry ID
     */
    protected function translate( Collection $entries, array $pages ): void
    {
        // the root page which wasn't imported or was changed since doesn't get the translations of the home entry
        if( $this->homeSkipped && $this->homeId !== null ) {
            unset( $pages[(string) $this->homeId] );
        }

        if( $this->languages === [] || $pages === [] ) {
            return;
        }

        $entries = $entries->filter( fn( $entry ) => isset( $pages[(string) $entry->id] ) )->values();
        // without --since, the data of all translations is needed and fetched together with them
        $translations = $this->reader->translations( $entries, array_keys( $this->languages ), $this->since === null );

        foreach( $translations as $id => $rows )
        {
            // translations of entries kept as imported before are only imported if they changed since
            $translations[$id] = array_filter( $rows, fn( $row ) => !$this->unchangedSince( $id ) || $this->modified( $row ) >= $this->since );
        }

        if( ( $translations = array_filter( $translations ) ) === [] ) {
            return;
        }

        $rows = $this->reader->withData( Collection::make( array_merge( ...array_values( array_map( 'array_values', $translations ) ) ) ) )
            ->keyBy( fn( $row ) => (string) $row->id );
        // the assets and files used by the translations are fetched at once
        $data = $rows->map( fn( $row ) => $this->reader->data( $row ) )->all();
        $this->prefetchAssets( array_merge( ...$rows->map( fn( $row, $id ) => $this->entryAssets( $row, $data[$id] ) )->values()->all() ) );
        $this->prefetchTargets( array_values( $data ) );
        $this->prefetchVariants( array_values( array_map( fn( $id ) => (string) $pages[$id]->id, array_map( 'strval', array_keys( $translations ) ) ) ) );

        foreach( $translations as $id => $sites )
        {
            $page = $pages[(string) $id];
            // Statamic resolves "@child" by the localized tree which usually has the same structure as the origin tree
            $child = array_key_exists( (string) $id, $this->childIds ) ? $this->childIds[(string) $id] : false;

            // the variants of all languages including trashed ones are fetched at once
            $this->saveVariants( $this->variants( $page ), $this->localizations( $sites, $rows ), function( array $item, ?PageView $existing ) use ( $page, $id, $child ) {
                $label = "[{$item['row']->id}] {$item['title']} [{$item['language']['lang']}]";
                $variant = $this->transaction( $label, fn() => $this->saveTranslation( $page, $item, $existing, (string) $id, $child ) );

                if( !$variant )
                {
                    // links of the following entries don't point to the URL of the skipped translation, its generated
                    // path stays reserved in localTitles and localKeys, so the paths of the other entries don't change
                    unset( $this->localPaths[(string) $item['row']->id] );

                    if( ( $this->localIds[$item['site']][(string) $id] ?? null ) === (string) $item['row']->id ) {
                        unset( $this->localIds[$item['site']][(string) $id] );
                    }
                }

                return $variant;
            } );
        }
    }


    /**
     * Returns the translations of the entry in the imported languages with their data and title.
     *
     * Translations of collections without route for their site are skipped because Statamic has no URLs for them.
     *
     * @param array<string, \stdClass> $sites Translations of the entry by site handle
     * @param Collection<string, \stdClass> $rows Translations with their data by ID
     * @return \Generator<int, array{site: string, row: \stdClass, data: array<string, mixed>, language: array{lang: string, domain: string}, title: string}>
     */
    protected function localizations( array $sites, Collection $rows ): \Generator
    {
        foreach( $sites as $site => $translation )
        {
            $language = $this->languages[$site] ?? null;
            $row = $rows->get( (string) $translation->id, $translation );

            if( !$language || $language['lang'] === $this->lang ) {
                continue;
            }

            if( !$this->reader->hasUrl( $row, $site ) )
            {
                $collection = (string) ( $row->collection ?? '' );
                $this->warnOnce( "route:{$collection}:{$site}", "  Skipped the translations of the \"{$collection}\" collection in the \"{$site}\" site because the collection has no route for the site, so they have no URLs" );
                continue;
            }

            $data = $this->reader->data( $row );
            yield ['site' => (string) $site, 'row' => $row, 'data' => $data, 'language' => $language, 'title' => $this->reader->title( $row, $data )];
        }
    }


    /**
     * Saves the translation of the entry as variant of its page.
     *
     * @param PageView $page Page of the entry in the default site
     * @param array{site: string, row: \stdClass, data: array<string, mixed>, language: array{lang: string, domain: string}, title: string} $item Translation from localizations()
     * @param PageView|null $existing Variant in the language including trashed ones or NULL if there's none
     * @param string $id ID of the entry in the default site
     * @param int|string|null|false $child ID of the first child entry used by "@child" redirects or FALSE if the entry isn't in a tree
     * @return PageView|null Saved variant or NULL if its URL is already used
     */
    protected function saveTranslation( PageView $page, array $item, ?PageView $existing, string $id, int|string|null|false $child ): ?PageView
    {
        ['site' => $site, 'row' => $row, 'data' => $data, 'language' => $language, 'title' => $title] = $item;

        $home = $this->homeId !== null && $id === (string) $this->homeId;
        $path = $this->localizedPath( $row, $id );
        $slug = $path !== null ? $this->localPath( $site, $path ) : $this->localTitlePath( $site, (string) $row->id, $title );

        $pageData = $this->pageData( $title, $slug, $this->status( $row, $data, $title, $child ), $home ? Pages::TAG_ROOT : Pages::TAG_PAGE );
        // translations inherit the redirects of their origins and can redirect on their own
        [$pageData, $content] = $this->entryPage( $row, $data, $title, $child, $pageData, $site );

        $content ??= ['elements' => [], 'fileIds' => []];

        if( !( $variant = $this->saveVariant( $page, $language, $slug, $pageData, $content, $existing ) ) ) {
            return null;
        }

        // redirects are scheduled too and lose the pending versions of the content imported before
        $this->schedule( $variant, $row, $data, $pageData, $content, $child );

        $this->info( "  Translated: {$title} (/{$slug}" . ( ( $pageData['to'] ?? '' ) !== '' ? " -> {$pageData['to']}" : '' ) . ") [{$language['lang']}]" );
        return $variant;
    }


    /**
     * Fetches the URL paths of the localized entries in the sites of the translations used by links and redirects.
     *
     * Links and redirects in translations refer to the localized entries of their site by the IDs of these entries.
     */
    protected function indexLocalized(): void
    {
        $rows = [];

        foreach( $this->reader->localized( array_keys( $this->languages ) ) as $row )
        {
            // Statamic has no URLs for entries of collections without route for their site
            if( $this->reader->hasUrl( $row, (string) $row->site ) ) {
                $rows[(string) $row->id] = $row;
            }
        }

        // localized entries can originate from localized entries of sites which aren't imported, they are collected by localized() before
        $origins = $this->reader->origins();

        foreach( array_keys( $origins ) as $id )
        {
            // localized entries can be localizations of other localized entries
            $this->roots[(string) $id] = Reader::root( $origins, (string) $id );
        }

        $pending = [];

        // the paths depend on the roots because localizations of the home page are the home pages of their sites
        foreach( $rows as $id => $row )
        {
            if( ( $path = $this->localizedPath( $row, $this->roots[$id] ?? (string) $id ) ) === null )
            {
                $pending[] = $row;
                continue;
            }

            $this->localPaths[$id] = ['site' => (string) $row->site, 'path' => $path = $this->localPath( (string) $row->site, $path )];
            $this->localKeys[$this->localKey( (string) $row->site, $path )] = true;
        }

        // the paths of entries without URI and slug are generated from the titles in their data after all others are known,
        // ordered by ID because the entry whose path gets a suffix must not depend on the order of the database rows
        if( $pending !== [] )
        {
            foreach( $this->reader->withData( Collection::make( $pending ) )->sortBy( fn( $row ) => (string) $row->id, SORT_STRING ) as $row )
            {
                $title = $this->reader->title( $row, $this->reader->data( $row ) );
                $this->localPaths[(string) $row->id] = ['site' => (string) $row->site, 'path' => $this->localTitlePath( (string) $row->site, (string) $row->id, $title )];
            }
        }

        // the roots are ordered by the IDs of the localized entries, so the first one per site is the translation
        // which is imported by importTranslations(), see Reader::translations()
        foreach( $this->roots as $id => $root )
        {
            if( $local = $this->localPaths[(string) $id] ?? null ) {
                $this->localIds[$local['site']][$root] ??= (string) $id;
            }
        }
    }


    /**
     * Returns the URL path of the localized entry like used for its translation.
     *
     * Localizations of the home page without own URI are the home pages of their sites.
     *
     * @param \stdClass $row Localized entry with URI and slug
     * @param string $root ID of the topmost origin entry in the default site
     * @return string|null URL path without slashes and site prefix or NULL if it depends on the title
     */
    protected function localizedPath( \stdClass $row, string $root ): ?string
    {
        if( is_string( $uri = $row->uri ?? null ) && $uri !== '' ) {
            return trim( $uri, '/' );
        }

        return $this->homeId !== null && $root === (string) $this->homeId ? '' : $this->path( $row );
    }


    /**
     * Returns the URL path of the localized entry without URI and slug generated from its title like entryPath().
     *
     * The path is used for the entry afterwards. Generated paths used by another entry of the same domain already
     * get the entry ID as suffix and a number too if the path with the ID is used as well.
     *
     * @param string $site Site handle
     * @param string $id ID of the localized entry
     * @param string $title Title of the localized entry
     * @return string URL path without slashes prefixed by the URL path of the site like "de/ueber-uns"
     */
    protected function localTitlePath( string $site, string $id, string $title ): string
    {
        // titles without letters or digits like "???" would be the path of the home page of the site
        if( ( $path = $this->localTitles[$id] ?? null ) === null )
        {
            $slug = Utils::slugify( $title );
            $base = $path = $this->localPath( $site, $slug !== '' ? $slug : 'entry-' . $id );

            for( $num = 1; isset( $this->localKeys[$this->localKey( $site, $path )] ); $num++ ) {
                $path = $slug !== '' ? $base . '-' . $id . ( $num > 1 ? '-' . $num : '' ) : $base . '-' . ( $num + 1 );
            }

            $this->localKeys[$this->localKey( $site, $this->localTitles[$id] = $path )] = true;
        }

        return $path;
    }


    /**
     * Returns the key of the URL path of the localized entry, which is unique per domain.
     *
     * @param string $site Site handle
     * @param string $path URL path prefixed by the URL path of the site
     * @return string Key like "example.de|ueber-uns", see pathKey()
     */
    protected function localKey( string $site, string $path ): string
    {
        return ( $this->languages[$site]['domain'] ?? '' ) . '|' . $this->pathKey( $path );
    }


    /**
     * Returns the URL of the page of the entry in the default site.
     *
     * The URL is absolute if the converted entry is a translation whose site has an own domain, so the links
     * in the translation refer to the domain of the default site.
     *
     * @param string $id ID of the entry in the default site
     * @return string|null URL of the page or NULL if the entry has no page
     */
    protected function pageUrl( string $id ): ?string
    {
        if( ( $path = $this->titlePath( $id ) ) === null ) {
            return null;
        }

        return $this->siteBase( null ) . '/' . $path;
    }


    /**
     * Returns the URL of the localized entry, absolute if its site is on another domain than the converted entry.
     *
     * @param string $id ID of the localized entry
     * @return string|null URL of the entry or NULL if it's no published localized entry with URL
     */
    protected function localUrl( string $id ): ?string
    {
        if( ( $local = $this->localPaths[$id] ?? null ) === null ) {
            return null;
        }

        return $this->siteBase( $local['site'] ) . '/' . $local['path'];
    }


    /**
     * Returns the scheme and domain of the site if it's on another domain than the site of the converted entry.
     *
     * Sites without an own domain are on the domain of the imported pages or, if --domain isn't set, on the host
     * of the URL of the imported site. Links to them can't be absolute if both are unknown.
     *
     * @param string|null $site Handle of the site the link points to or NULL for the imported site
     * @return string Scheme and domain like "https://example.com" or empty if the link is relative
     */
    protected function siteBase( ?string $site ): string
    {
        $url = $this->sites[$this->site]['url'] ?? '';
        $host = $this->domain !== '' || str_contains( $url, '{{' ) || !preg_match( '#^(?:https?:)?//#i', $url ) ? null : parse_url( $url, PHP_URL_HOST );
        $default = is_string( $host ) && $host !== '' ? $host : $this->domain;

        $own = $site !== null ? $this->languages[$site]['domain'] ?? '' : '';
        $from = $this->linkSite !== null ? $this->languages[$this->linkSite]['domain'] ?? '' : '';
        $to = $own !== '' ? $own : $default;

        if( strtolower( $to ) === strtolower( $from !== '' ? $from : $default ) ) {
            return '';
        }

        if( $to === '' )
        {
            $this->warnOnce( 'site-domain', '  Links from translations on other domains to the pages of the imported site are relative because its domain is unknown, use --domain' );
            return '';
        }

        return $this->scheme( $own !== '' && $site !== null ? $site : $this->site ) . '://' . $to;
    }


    /**
     * Returns the URL scheme of the site used by absolute URLs.
     *
     * @param string $site Site handle
     * @return string Scheme of the site URL like "http" or "https" if the URL contains none
     */
    protected function scheme( string $site ): string
    {
        return $this->schemes[$site] ?? 'https';
    }


    /**
     * Returns the URL path of the localized entry prefixed by the URL path of its site.
     *
     * @param string $site Site handle
     * @param string $path URL path of the entry without slashes, empty for the home page
     * @return string URL path without slashes like "de/ueber-uns" or "de" for the home page
     */
    protected function localPath( string $site, string $path ): string
    {
        $prefix = $this->prefixes[$site] ?? '';
        return $prefix !== '' ? trim( $prefix . '/' . $path, '/' ) : $path;
    }
}
