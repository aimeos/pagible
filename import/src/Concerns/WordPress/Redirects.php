<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\WordPress;

use Aimeos\Cms\Concerns\Vanished;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Replace;
use Aimeos\Cms\Import\Tally;
use Aimeos\Cms\Models\PageView;


/**
 * Imports the former slugs and permalinks of the WordPress posts as redirect pages and disables the vanished pages below the blog page.
 */
trait Redirects
{
    use Vanished;

    /** @var array<string, int|string>|null Post IDs by URL path of the redirects to the pages of the posts */
    protected ?array $redirects = null;


    /**
     * Creates redirect pages for the former slugs and the permalinks of the posts like WordPress redirects them to the current URL.
     *
     * Former slugs and permalinks used by another post or page are skipped like WordPress only redirects URLs without post.
     */
    protected function importRedirects( PageView $blogPage ): void
    {
        $paths = $this->paths();
        $used = $this->currentPaths();
        $tally = new Tally();
        $redirects = [];

        foreach( $this->redirects() as $path => $id )
        {
            $path = (string) $path;

            if( !isset( $used[$path] ) ) {
                $used[$path] = true;
                $redirects[$path] = $id;
            }
        }

        foreach( array_chunk( $redirects, static::PREFETCH_SIZE, true ) as $chunk )
        {
            // the pages using the URL paths are fetched at once instead of one query per redirect
            $this->prefetchPages( array_map( 'strval', array_keys( $chunk ) ) );

            foreach( $chunk as $path => $id )
            {
                $path = (string) $path;
                // a leading slash or backslash would redirect to another host
                $data = ['to' => '/' . ltrim( $paths[$id], '/\\' )] + $this->pageData( $path, $path, Pages::STATUS_HIDDEN );
                $this->importRedirectPage( $path, $data, $blogPage, $tally, replace: Replace::Children );
            }
        }

        $this->subtotals( $tally, 'redirects' );
    }


    /**
     * Returns the URL paths of the redirects to the pages of the posts, see Links::redirects().
     *
     * @return array<string, int|string> Post IDs by URL path without slashes
     */
    protected function redirects(): array
    {
        return $this->redirects ??= $this->links()->redirects( $this->reader, $this->names() );
    }


    /**
     * Returns the URL paths of the blog page and the pages of all imported posts.
     *
     * @return array<string, bool> URL paths without slashes as keys
     */
    protected function currentPaths(): array
    {
        $paths = [trim( $this->stringOption( 'blog-path' ), '/' ) => true];

        foreach( $this->paths() as $path ) {
            $paths[trim( $path, '/' )] = true;
        }

        return $paths;
    }


    /**
     * Returns the URL paths of the blog page, the pages of all imported posts and their redirects for disableVanished().
     *
     * The redirects are included because the dry run saves none of them.
     *
     * @return array<string, bool> URL paths without slashes as keys
     */
    protected function importedPaths(): array
    {
        $paths = $this->currentPaths();

        foreach( array_keys( $this->redirects() ) as $path ) {
            $paths[trim( (string) $path, '/' )] = true;
        }

        return $paths;
    }


    /**
     * Limits the vanished pages to the articles and redirects below the blog page, so pages of other blogs aren't disabled.
     *
     * Redirects of former slugs and permalinks are disabled if their post isn't imported any more, WordPress deletes
     * the former slugs together with the post.
     *
     * @param \Illuminate\Database\Eloquent\Builder<\Aimeos\Cms\Models\PageVariant> $query Query for the page variants
     * @return \Illuminate\Database\Eloquent\Builder<\Aimeos\Cms\Models\PageVariant> Limited query
     */
    protected function vanishedScope( \Illuminate\Database\Eloquent\Builder $query ): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where( fn( $query ) => $query->where( 'to', '' )->where( 'tag', Pages::TAG_ARTICLE )->orWhere( 'to', '!=', '' ) )
            ->whereHas( 'page', fn( $query ) => $query->where( 'parent_id', $this->blogId ?? '' ) );
    }
}
