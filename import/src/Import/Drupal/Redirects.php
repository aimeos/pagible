<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Illuminate\Support\Collection;


/**
 * Collects the redirects of the Redirect module, the front page and the node paths.
 */
class Redirects
{
    /**
     * @param Reader $reader Reads the Drupal database
     * @param Schema $schema Reads and caches the configuration of the Drupal database
     * @param Languages $languages Languages and URL path prefixes of the Drupal language codes
     * @param Urls $urls Front page of the imported pages
     * @param Collection<int|string, mixed> $nodes Imported Drupal nodes by node ID
     * @param Site|null $site URLs of the Drupal site for redirects to its files
     */
    public function __construct(
        protected Reader $reader,
        protected Schema $schema,
        protected Languages $languages,
        protected Urls $urls,
        protected Collection $nodes,
        protected ?Site $site = null
    ) {
    }


    /**
     * Returns the redirects one by one instead of all at once.
     *
     * Redirects of languages with their own domain are returned for that domain. Redirects of the Redirect module
     * for the /node/{nid} paths of the imported nodes are skipped if the redirects of the node paths are added.
     *
     * @param \Closure(int): ?string $path Returns the URL path of the page created for the node ID or NULL if there's none
     * @param iterable<int|string> $nids IDs of the nodes pages have been created for
     * @param bool $nodes TRUE to add redirects from the /node/{nid} paths to the imported pages
     * @return \Generator<int, array{domain: string, path: string, to: string, language: array{lang: string, domain: string}|null}> Domain, source path, target and language with its own domain
     */
    public function all( \Closure $path, iterable $nids, bool $nodes ): \Generator
    {
        $created = $nodes ? array_fill_keys( is_array( $nids ) ? $nids : iterator_to_array( $nids, false ), true ) : [];
        // the front page in the default language is available at its language prefix in Drupal, e.g. "/en"
        $prefix = ( $front = $this->urls->rootNode() ) ? $this->languages->prefix( (string) ( $this->nodes->get( $front )->langcode ?? '' ) ) : '';
        $hasPrefix = false;

        if( $this->schema->hasTable( 'redirect' ) )
        {
            foreach( $this->reader->redirects() as $row )
            {
                $langcode = (string) ( $row->language ?? '' );
                $domain = ( $language = $this->languages->language( $langcode ) )['domain'] ?? '';
                $source = trim( $this->languages->prefix( $langcode ) . '/' . trim( (string) ( $row->redirect_source__path ?? '' ), '/' ), '/' );

                // the redirects of the node paths added below are used instead
                if( $domain === '' && preg_match( '/^node\/(\d+)$/', $source, $m ) && isset( $created[$m[1]] ) ) {
                    continue;
                }

                $hasPrefix = $hasPrefix || $domain === '' && $source === $prefix;

                yield ['domain' => $domain, 'path' => $source, 'to' => $this->target( (string) ( $row->redirect_redirect__uri ?? '' ), $path ),
                    'language' => $domain !== '' ? $language : null];
            }
        }

        if( $prefix !== '' && !$hasPrefix ) {
            yield ['domain' => '', 'path' => $prefix, 'to' => '/', 'language' => null];
        }

        foreach( $created as $nid => $flag ) {
            yield ['domain' => '', 'path' => 'node/' . $nid, 'to' => '/' . ltrim( (string) $path( (int) $nid ), '/' ), 'language' => null];
        }
    }


    /**
     * Tests if the redirect points to its own URL path, also with a query string or fragment or as URL of the site.
     *
     * @param string $path Source URL path without leading slash
     * @param string $to Redirect target like returned by target()
     * @param string $domain Domain of the redirect, empty string for the imported pages
     */
    public function loops( string $path, string $to, string $domain = '' ): bool
    {
        $target = (string) preg_replace( '/[?#].*$/s', '', $to );

        if( preg_match( '#^(?:https?:)?//([^/]+)(.*)$#is', $target, $m ) )
        {
            if( !$this->site?->host( (string) preg_replace( '/^.*@/', '', $m[1] ), $domain ) ) {
                return false;
            }

            // URLs of subdirectory installations contain the path of the Drupal root
            $base = rtrim( (string) parse_url( $this->site->base(), PHP_URL_PATH ), '/' );
            $target = $base !== '' && str_starts_with( $m[2] . '/', $base . '/' ) ? substr( $m[2], strlen( $base ) ) : $m[2];
            $target = $target !== '' ? $target : '/';
        }

        // targets consisting of a query string or fragment only are the same page
        return $target === '' || rawurldecode( trim( $target, '/' ) ) === rawurldecode( $path );
    }


    /**
     * Returns the target of a Redirect module URI as Pagible path or external URL.
     *
     * Redirects to files of the Drupal site, e.g. "base:sites/default/files/a.pdf", point to the URLs of the
     * Drupal site because the files aren't available at their paths in Pagible.
     *
     * @param string $uri Redirect URI, e.g. "entity:node/42", "internal:/about" or "https://example.com"
     * @param \Closure(int): ?string $path Returns the URL path of the page created for the node ID or NULL if there's none
     * @return string Target or empty string if it can't be resolved
     */
    public function target( string $uri, \Closure $path ): string
    {
        if( ( $target = Urls::uriTarget( $uri, $path ) ) !== null )
        {
            if( $target !== '' && $this->site?->isFile( (string) strtok( $target, '?#' ) ) ) {
                return ( $base = $this->site->base() ) !== '' ? $base . $target : '';
            }

            return $target;
        }

        return filter_var( $uri, FILTER_VALIDATE_URL ) && preg_match( '/^https?:/i', $uri ) ? $uri : '';
    }
}
