<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Typo3;

use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Typo3;
use Illuminate\Support\Collection;


/**
 * Disables the redirects of previous imports below the root page of each domain which aren't in TYPO3 any more.
 *
 * The URL paths of the TYPO3 redirects of the domain and of the imported TYPO3 pages are kept, see \Aimeos\Cms\Concerns\Vanished.
 */
trait Vanished
{
    use \Aimeos\Cms\Concerns\Vanished;

    /** @var array<string, bool> URL paths of the redirects and TYPO3 pages which are kept by disableVanished() */
    protected array $redirectPaths = [];

    /** ID of the root page whose redirects of previous imports are disabled by disableVanished() */
    protected string $redirectRoot = '';


    /**
     * Returns the URL paths of the imported TYPO3 pages and their translations by domain.
     *
     * Translations are added to the domain of their language or to the domain of the page if their language has none.
     *
     * @param Collection<int, mixed> $pages Imported TYPO3 pages
     * @return array<string, array<string, bool>> URL paths without slashes as keys by domain
     */
    protected function pagePaths( Collection $pages ): array
    {
        $paths = [];

        foreach( $pages as $page )
        {
            $domain = $this->site->domainOf( $page );
            $paths[$domain][Typo3\Urls::slug( $page->slug ?? '' )] = true;

            if( !( $slugs = $this->translated[(int) ( $page->uid ?? 0 )] ?? [] ) ) {
                continue;
            }

            $languages = $this->site->translationLanguages( $page, array_keys( $slugs ) );

            foreach( $slugs as $langUid => $slug ) {
                $paths[( $languages[$langUid]['domain'] ?? '' ) ?: $domain][Typo3\Urls::slug( $slug )] = true;
            }
        }

        return $paths;
    }


    /**
     * Returns the URL paths of the redirects and TYPO3 pages of the current import for disableVanished().
     *
     * @return array<string, bool> URL paths without slashes as keys
     */
    protected function importedPaths(): array
    {
        return $this->redirectPaths;
    }


    /**
     * Limits the vanished pages to the redirects of previous imports below the root page.
     *
     * Redirects are hidden link pages whose name is their URL path, so link pages of TYPO3 pages aren't disabled.
     *
     * @param \Illuminate\Database\Eloquent\Builder<\Aimeos\Cms\Models\PageVariant> $query Query for the page variants
     * @return \Illuminate\Database\Eloquent\Builder<\Aimeos\Cms\Models\PageVariant> Limited query
     */
    protected function vanishedScope( \Illuminate\Database\Eloquent\Builder $query ): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where( 'to', '!=', '' )->where( 'status', Pages::STATUS_HIDDEN )->whereColumn( 'name', 'path' )
            ->whereHas( 'page', fn( $query ) => $query->where( 'parent_id', $this->redirectRoot ) );
    }


    /**
     * Returns the warning shown after disabling the redirects of previous imports.
     *
     * @param int $count Number of disabled redirects
     */
    protected function vanishedMessage( int $count ): string
    {
        return "Disabled {$count} redirects of previous imports which aren't in TYPO3 any more.";
    }


    /**
     * Limits disableVanished() and printVanished() to the redirects below the root page of each domain and passes its language to the callback.
     *
     * The URL paths of the TYPO3 redirects of the domain and of the imported TYPO3 pages are kept.
     *
     * @param iterable<int|string, array{0: string, 1: string}> $domains ID of the root page and language code by domain
     * @param array<int|string, array<string, bool>> $seen URL paths of the TYPO3 redirects by domain
     * @param Collection<int, mixed> $pages Imported TYPO3 pages whose URLs are never disabled
     * @param \Closure(array{lang: string, domain: string}): void $fn Disables or prints the vanished redirects of the domain
     */
    protected function vanishedRedirects( iterable $domains, array $seen, Collection $pages, \Closure $fn ): void
    {
        $known = $this->pagePaths( $pages );

        try
        {
            foreach( $domains as $name => [$rootId, $lang] )
            {
                $this->redirectRoot = $rootId;
                $this->redirectPaths = ( $seen[$name] ?? [] ) + ( $known[$name] ?? [] );
                $fn( ['lang' => $lang, 'domain' => (string) $name] );
            }
        }
        finally
        {
            $this->redirectPaths = [];
        }
    }
}
