<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Typo3;

use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Tally;
use Aimeos\Cms\Import\Typo3;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Utils;
use Illuminate\Support\Collection;


/**
 * Imports the redirects of the TYPO3 redirects module as hidden redirect pages and disables the vanished ones.
 */
trait Redirects
{
    use Vanished;

    /**
     * Imports the redirects of the TYPO3 redirects module as hidden pages redirecting to their target.
     *
     * Redirects for all hosts ("*") are imported for each domain, the ones for other hosts are skipped.
     * Like in TYPO3, the target pages are resolved in the language of the host, so redirects of the
     * domain of a translation point to the translated page. Regular expressions, redirects with query parameters and redirects whose URL is used by another
     * page can't be imported and are reported. Redirects of previous imports which aren't imported any
     * more, e.g. because they were deleted or disabled in TYPO3, are disabled.
     *
     * @param array<string, array{page: PageView, lang: string, translation?: array{uid: int, source: string, chain?: array<int, int>}|null}> $roots Root pages,
     *  their languages and the TYPO3 languages of the translation domains by domain
     * @param Collection<int, mixed> $pages Imported TYPO3 pages whose URLs are never disabled
     */
    protected function importRedirects( array $roots, Collection $pages ): void
    {
        $tally = new Tally();
        // links to the current page like "t3://page?uid=current" must not point to the last imported page, redirects have none
        $this->currentPage = null;
        $seen = array_fill_keys( array_keys( $roots ), [] );
        $pending = [];

        // the pages using the URL paths are fetched at once per domain instead of one query per redirect
        $flush = function( array $pending ) use ( $roots, $tally )
        {
            foreach( array_unique( array_column( $pending, 0 ) ) as $name ) {
                $this->prefetchPages( array_column( array_filter( $pending, fn( $item ) => $item[0] === $name ), 1 ), (string) $name );
            }

            foreach( $pending as [$name, $path, $to] )
            {
                $language = ['lang' => $roots[$name]['lang'], 'domain' => (string) $name];
                $data = ['to' => $to] + $this->pageData( $path, $path, Pages::STATUS_HIDDEN, Pages::TAG_PAGE, $language );
                $this->importRedirectPage( $path, $data, $roots[$name]['page'], $tally, (string) $name );
            }
        };

        $translations = array_map( fn( $root ) => $root['translation'] ?? null, $roots );

        foreach( $this->redirectTargets( $translations, $this->rewriter( ... ), $seen ) as [, $name, $path, $to] )
        {
            $pending[] = [$name, $path, $to];

            if( count( $pending ) >= static::PREFETCH_SIZE )
            {
                $flush( $pending );
                $pending = [];
            }
        }

        $flush( $pending );

        // redirects of previous imports which aren't in TYPO3 any more are disabled per domain
        $domains = array_map( fn( $root ) => [(string) $root['page']->id, $root['lang']], $roots );
        $this->vanishedRedirects( $domains, $seen, $pages, $this->disableVanished( ... ) );

        $this->subtotals( $tally, 'redirects' );
    }


    /**
     * Returns the redirects per domain whose targets can be resolved, the first one of each URL path and domain.
     *
     * Like in TYPO3, the target pages are resolved in the language of the host. Redirects whose targets can't be
     * resolved are reported and redirects to themselves are skipped, so the next redirect of the URL path is used.
     *
     * @param array<string, array{uid: int, source: string, chain?: array<int, int>}|null> $translations TYPO3 languages of the translation domains or NULL by domain
     * @param \Closure(array{uid: int, source: string, chain?: array<int, int>}|null): Typo3\Links $rewriter Returns the rewriter for the TYPO3 language
     * @param array<string, array<string, bool>> $seen URL paths of the returned redirects by domain, updated while the redirects are returned
     * @return \Generator<int, array{0: int, 1: string, 2: string, 3: string, 4: string}> UID, domain, URL path, resolved and TYPO3 target of the redirects
     */
    protected function redirectTargets( array $translations, \Closure $rewriter, array &$seen ): \Generator
    {
        $rewriters = [];

        foreach( $this->redirectRecords( array_map( 'strval', array_keys( $translations ) ) ) as [$uid, $path, $domains, $target] )
        {
            $targets = [];
            $warned = false;

            foreach( $domains as $name )
            {
                if( isset( $seen[$name][$path] ) ) {
                    continue;
                }

                // the target is resolved once per language, the hosts of translations use their language
                $translation = $translations[$name] ?? null;
                $key = $translation ? $translation['source'] . ':' . $translation['uid'] : '';
                $links = $rewriters[$key] ??= $rewriter( $translation );

                if( ( $to = $targets[$key] ??= $this->redirectTarget( $links, $target ) ) === '' )
                {
                    if( !$warned ) {
                        $this->warn( "  Skipped redirect [{$uid}]: /{$path} (target \"{$target}\" can't be resolved)" );
                    }

                    $warned = true;
                    continue;
                }

                // the first redirect of the URL is used like by TYPO3, redirects to themselves aren't imported
                if( $this->redirectsToItself( $to, $path, (string) $name ) ) {
                    continue;
                }

                $seen[$name][$path] = true;
                yield [$uid, (string) $name, $path, $to, $target];
            }
        }
    }


    /**
     * Returns the enabled redirects of the TYPO3 redirects module which can be imported.
     *
     * Regular expressions, redirects of the home page, redirects with query parameters and redirects
     * of hosts which aren't imported are skipped and reported. Source hosts with port or a different "www."
     * prefix are redirects of the imported domain with the same host name. The redirects of a host are returned
     * before the ones of all hosts, each ordered by UID.
     *
     * @param array<int, string> $hosts Imported domains
     * @return \Generator<int, array{0: int, 1: string, 2: array<int, string>, 3: string}> UID, URL path, domains and target of the redirects
     */
    protected function redirectRecords( array $hosts ): \Generator
    {
        // like TYPO3, redirects of the host are used before the ones of all hosts ("*") with the same URL
        $all = $this->reader->redirects();
        $wildcard = fn( $redirect ) => $this->redirectsAllHosts( (string) ( $redirect->source_host ?? '' ) );

        foreach( $all->reject( $wildcard )->concat( $all->filter( $wildcard ) ) as $redirect )
        {
            $uid = (int) ( $redirect->uid ?? 0 );
            $source = (string) ( $redirect->source_path ?? '' );
            $host = strtolower( trim( (string) ( $redirect->source_host ?? '' ) ) );

            if( !empty( $redirect->is_regexp ) )
            {
                $this->warn( "  Skipped redirect [{$uid}]: {$source} (regular expressions can't be imported)" );
                continue;
            }

            // TYPO3 stores the paths like entered, encoded like "/%C3%BCber" or not
            if( ( $path = Typo3\Urls::slug( rawurldecode( $source ) ) ) === '' || str_contains( $path, '?' ) )
            {
                $reason = $path === '' ? 'the home page can\'t be redirected' : 'query parameters can\'t be imported';
                $this->warn( "  Skipped redirect [{$uid}]: {$source} ({$reason})" );
                continue;
            }

            $domains = $this->redirectsAllHosts( $host ) ? $hosts : $this->redirectDomain( $host, $hosts );

            if( $domains === [] )
            {
                $this->warn( "  Skipped redirect [{$uid}]: {$host}/{$path} (host isn't imported)" );
                continue;
            }

            yield [$uid, $path, $domains, (string) ( $redirect->target ?? '' )];
        }
    }


    /**
     * Returns the imported domain of the source host of a TYPO3 redirect.
     *
     * TYPO3 matches the host without port and editors often add or omit "www.", e.g. "www.example.com:443".
     * The same host is preferred over the ones with another port and the ones with a different "www." prefix, so
     * the redirect is imported only once if "example.com" and "www.example.com" are both imported.
     *
     * @param string $host Source host of the redirect in lower case
     * @param array<int, string> $hosts Imported domains
     * @return array<int, string> Domain of the redirect or empty if its host isn't imported
     */
    protected function redirectDomain( string $host, array $hosts ): array
    {
        $port = fn( string $value ) => (string) preg_replace( '/:\d+$/', '', strtolower( $value ) );

        foreach( [fn( $domain ) => $domain === $host, fn( $domain ) => $domain === $port( $host ), fn( $domain ) => $port( $domain ) === $port( $host ),
            fn( $domain ) => Typo3\Files::hostname( $domain ) === Typo3\Files::hostname( $host )] as $match
        ) {
            foreach( $hosts as $domain )
            {
                if( $match( $domain ) ) {
                    return [$domain];
                }
            }
        }

        return [];
    }


    /**
     * Tests if the TYPO3 redirect is used for all hosts, i.e. its source host is empty or "*".
     *
     * @param string $host Source host of the redirect
     */
    protected function redirectsAllHosts( string $host ): bool
    {
        return in_array( trim( $host ), ['', '*'], true );
    }


    /**
     * Tests if the redirect target is the URL of the redirect itself, also if it's an absolute URL of the same domain.
     *
     * The query string and the fragment are ignored because the redirect page would redirect to itself again.
     *
     * @param string $to Resolved redirect target like "/path" or "https://example.com/path"
     * @param string $path URL path of the redirect without slashes
     * @param string $domain Domain of the redirect like "example.com"
     */
    protected function redirectsToItself( string $to, string $path, string $domain ): bool
    {
        if( !is_array( $url = parse_url( $to ) ) ) {
            return false;
        }

        $host = isset( $url['host'] ) ? strtolower( $url['host'] ) . ( isset( $url['port'] ) ? ':' . $url['port'] : '' ) : null;

        return ( $host === null || $host === strtolower( $domain ) ) && Typo3\Urls::slug( rawurldecode( (string) ( $url['path'] ?? '' ) ) ) === $path;
    }


    /**
     * Returns the URL of the TYPO3 redirect target like "t3://page?uid=1" or an empty string if it can't be resolved.
     *
     * Only http(s) URLs and paths are allowed, but no paths which browsers open as URLs of other hosts
     * like "//example.com" or "/\example.com".
     */
    protected function redirectTarget( Typo3\Links $rewriter, string $target ): string
    {
        $url = $rewriter->href( $target );
        $valid = str_starts_with( $url, '/' ) ? preg_match( '#^/(?![/\\\\])[^\x00-\x1F]*$#D', $url ) === 1 : Utils::isValidUrl( $url, false );

        return $valid ? $url : '';
    }


    /**
     * Prints the redirects of the TYPO3 redirects module which would be imported or disabled for a dry run.
     *
     * The targets are resolved like by the import, but files aren't imported, so redirects to files are always
     * listed as imported and aren't listed as disabled.
     *
     * @param Collection<int, mixed> $pages Imported TYPO3 pages
     */
    protected function printRedirects( Collection $pages ): void
    {
        $hosts = $rootDomains = $translations = [];

        foreach( $pages->filter( fn( $page ) => $this->site->isRoot( $page ) ) as $t3Root )
        {
            $domain = $this->site->domain( $t3Root );

            foreach( $this->site->hostsOf( $t3Root ) as $host => $lang )
            {
                if( !isset( $hosts[$host] ) )
                {
                    $hosts[$host] = $lang;
                    $rootDomains[$host] = $domain;
                    $translations[$host] = $this->site->hostTranslation( $t3Root, (string) $host );
                }
            }
        }

        $seen = [];
        $this->currentPage = null;
        // the URLs are created for the dry run only, prepare() creates them for the import
        $urls = new Typo3\Urls( $this->tree, $this->translated );
        $rewriter = fn( $translation ) => $this->dryRewriter( $urls, $translation );

        foreach( $this->redirectTargets( $translations, $rewriter, $seen ) as [$uid, $name, $path, , $target] ) {
            $this->line( "Redirect [{$uid}] /{$path} to {$target} ({$name})" );
        }

        // redirects of previous imports below the existing root pages which would be disabled
        // the hosts of the translations share the root page of their domain, so it's fetched once per domain
        $domains = ( function() use ( $hosts, $rootDomains ) {
            $rootIds = [];

            foreach( $hosts as $host => $hostLang )
            {
                $domain = $rootDomains[$host];

                if( !array_key_exists( $domain, $rootIds ) ) {
                    $rootIds[$domain] = PageView::where( 'tag', Pages::TAG_ROOT )->where( 'domain', $domain )->value( 'id' );
                }

                if( $rootIds[$domain] !== null ) {
                    yield $host => [(string) $rootIds[$domain], $hostLang];
                }
            }
        } )();

        $this->vanishedRedirects( $domains, $seen, $pages, $this->printVanished( ... ) );
    }


    /**
     * Returns the rewriter resolving the redirect targets for the dry run without importing files.
     *
     * Files are assumed to be importable, so links to them resolve to the root path, which isn't the URL of a redirect.
     *
     * @param Typo3\Urls $urls URLs of the imported TYPO3 pages
     * @param array{uid: int, source: string, chain?: array<int, int>}|null $translation TYPO3 language of the redirect domain or NULL for the default language
     */
    protected function dryRewriter( Typo3\Urls $urls, ?array $translation ): Typo3\Links
    {
        $file = fn() => ['id' => '', 'url' => '/'];

        return new Typo3\Links(
            fn( string $url ) => ['id' => '', 'url' => $url],
            fn( int $uid, string $fragment, ?int $langUid = null ) => $uid > 0 ? $urls->page( $uid, $fragment, $this->linkTranslation( $uid, $langUid, $translation ) ) : null,
            $file,
            identifier: $file,
            warn: fn( string $message ) => $this->warn( $message )
        );
    }
}
