<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Joomla;

use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Files;
use Aimeos\Cms\Import\Joomla;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;


/**
 * Fetches the Joomla articles of the next chunk and keeps the pages of the ones which weren't changed since the date of the --since option.
 *
 * Requires the Translations trait used by the same class for the objects of the run (run and wiring).
 */
trait Changes
{
    /** @var array<string, list<string>> IDs of the variants using the domains and URL paths of the missing or moved variants of the current chunk by Joomla\Urls::urlKey() */
    private array $usedTranslationUrls = [];


    /**
     * Fetches the articles and their translations, their texts, the pages of the articles and their variants at once.
     *
     * The fetched rows replace the ones of the previous chunk. The pages are fetched before the texts because
     * only the unchanged articles with a page of a previous import and unchanged names don't need their texts.
     *
     * @param array<int|string> $ids IDs of the articles imported next
     * @param PageView|null $root Root page if the article of the home menu item is imported next, the texts of the
     *  articles of the home menu items of the other languages are fetched too because the variants of the root page show them
     */
    protected function prefetch( array $ids, ?PageView $root = null ): void
    {
        // the texts of kept articles aren't needed
        $rendered = $this->prefetchArticles( $ids );
        $homes = $root ? $this->otherHomeArticles() : [];

        $this->prefetchTexts( array_values( array_unique( [...$this->run->withTranslations( $rendered ), ...$homes] ) ) );
    }


    /**
     * Fetches the pending articles and their translations and pages and decides which of them are kept, see prefetchKept().
     *
     * Used by the import and the dry run, so both make the same decisions. Only the import fetches the texts afterwards.
     * The steps depend on each other and are only done here in this order: run->prefetch() replaces the rows of the
     * previous chunk and forgets its kept articles, prefetchKept() needs the fetched rows for the URL paths and translations
     * of the articles and run->keep() stores its decision for importArticle() and the dry run until the next chunk.
     *
     * @param array<int|string> $ids IDs of the articles imported next
     * @return list<int|string> IDs of the pending articles which are rendered, i.e. not kept
     */
    protected function prefetchArticles( array $ids ): array
    {
        // the translations are needed by saveTranslations() if the article is rendered
        $ids = array_values( array_filter( $ids, $this->pending( ... ) ) );
        $this->run->prefetch( $ids );
        $this->run->keep( $kept = $this->prefetchKept( $ids ) );

        return array_values( array_diff( $ids, $kept ) );
    }


    /**
     * Fetches the pages and variants of the fetched articles and keeps the pages of the unchanged ones, see keepsArticle().
     *
     * Decides once per chunk which articles aren't rendered again, see prefetchArticles(). The pages
     * of the articles, the variants of the pages with translations and the URLs of the missing or moved variants used
     * by other pages are fetched at once before, the variants are needed to compare the names and URL paths of the
     * translations and by saveTranslations() for the rendered articles. The article of the root page is always rendered
     * because the pages don't store which article the root page shows, the root page only gets a new version if its
     * content changed. Its own URL path isn't used then.
     *
     * @param array<int|string> $ids IDs of the fetched articles
     * @return list<int|string> IDs of the kept articles
     */
    protected function prefetchKept( array $ids ): array
    {
        $slugs = $this->articleSlugs( array_filter( $ids, fn( $id ) => !$this->run->home->isArticle( $id ) ) );

        // the variants are compared with the names and URL paths of the translations by keepsArticle() and needed by saveTranslations()
        $this->prefetchPagesWithVariants( $slugs, fn( $id ) => !empty( $this->run->articles->translations[$id] ) );

        $pages = array_filter( array_map( $this->prefetchedPage( ... ), $slugs ) );

        // without --since, all articles are rendered again, so the keep checks and their queries aren't needed
        if( $this->since === null ) {
            return [];
        }

        $this->prefetchTranslationUrls( $pages );
        $kept = [];

        foreach( $pages as $id => $page )
        {
            if( ( $article = $this->run->row( $id ) ) && $this->keepsArticle( $article, $page ) ) {
                $kept[] = $id;
            }
        }

        return $kept;
    }


    /**
     * Returns the IDs of the articles Joomla shows for the home menu items of the other languages.
     *
     * @return list<int> Article IDs
     */
    protected function otherHomeArticles(): array
    {
        $ids = array_map( Joomla\MenuItem::article( ... ), $this->wiring->otherHomes );
        return array_values( array_filter( $ids, fn( $id ) => $id !== null && isset( $this->run->articles->visible[$id] ) ) );
    }


    /**
     * Returns the slugs of the pages of the fetched articles.
     *
     * @param array<int|string> $ids IDs of the articles
     * @return array<int|string, string> Slugs by article ID
     */
    protected function articleSlugs( array $ids ): array
    {
        $slugs = [];

        foreach( $ids as $id )
        {
            if( $article = $this->run->row( $id ) ) {
                $slugs[$id] = $this->run->urls->articlePath( $article );
            }
        }

        return $slugs;
    }


    /**
     * Fetches the texts, tags and field values of the articles and the files of their images at once.
     *
     * @param array<int|string> $ids IDs of the articles and translations
     */
    protected function prefetchTexts( array $ids ): void
    {
        $this->prefetchFiles( array_map( fn( string $path ) => Files::url( $path, $this->fileBase ), $this->run->prefetchTexts( $ids ) ) );
    }


    /**
     * Tests if the article is imported and has no page yet.
     *
     * Articles handled without page, e.g. the article of the root page or other articles whose import failed, aren't pending.
     */
    protected function pending( int|string $id ): bool
    {
        return $this->run->articles->imports( $id ) && !$this->createdPages->has( $id ) && !$this->run->handled( $id );
    }


    /**
     * Returns the fetched article if it's imported and has no page yet.
     *
     * @return \stdClass|null Article or NULL if it isn't imported, has a page already or doesn't exist any more
     * @throws \LogicException If the pending article wasn't prefetched for the current chunk
     */
    protected function pendingArticle( int|string $id ): ?\stdClass
    {
        return $this->pending( $id ) ? $this->run->article( $id ) : null;
    }


    /**
     * Tests if the page of a previous import is kept for the article which wasn't changed since the --since date.
     *
     * Joomla menu items have no modification time, so their changes can't be found by the --since date. The pages
     * of unchanged articles are imported again if the name of the page or of one of its variants from the menu items
     * linking to the article or its translations changed. Disabled pages are always imported again because Joomla doesn't
     * record publishing an article from the article list as modification, so pages disabled because their article wasn't
     * imported any more are enabled again, see disableVanished().
     *
     * @param \stdClass $article Joomla article
     * @param PageView|null $page Page of a previous import or NULL if there's none
     */
    protected function keepsArticle( \stdClass $article, ?PageView $page ): bool
    {
        // disabled pages are rendered again, e.g. pages disabled by disableVanished() whose article was published again from the article list
        return $page !== null && (int) $page->status !== Pages::STATUS_DISABLED && $this->unchangedSince( $article->id )
            && $page->name === $this->run->pages->articleName( $article ) && $this->keepsTranslations( $article, $page );
    }


    /**
     * Tests if the variants of the page of a previous import still have the names and URL paths of the translations of the article.
     *
     * Translations are named by their own menu items, which can be renamed without changing the translations, and their
     * URL paths also change with the paths of their categories. Variants changed in Pagible aren't overwritten, so their
     * names and paths don't matter. Missing or moved variants are saved by rendering the article unless their URL path
     * is used by another page, saveVariant() would skip them in every run then. Variants of the import trashed in
     * Pagible are restored by rendering the article like Variants::save() does if they are imported again.
     *
     * @param \stdClass $article Joomla article
     * @param PageView $page Page of a previous import
     */
    protected function keepsTranslations( \stdClass $article, PageView $page ): bool
    {
        if( ( $rows = $this->run->translations( $article ) ) === [] ) {
            return true;
        }

        // prefetched for the whole chunk by prefetchKept() and only used up by variants() if the article is rendered
        $variants = $this->prefetchedVariants( $page ) ?? $this->variants( $page );

        foreach( $this->run->urls->translationTargets( $rows, (string) $page->domain, $variants ) as ['row' => $row, 'variant' => $variant, 'domain' => $domain, 'path' => $path, 'moved' => $moved] )
        {
            // translations changed in Pagible are skipped by saveTranslation() anyway
            if( $variant && $variant->editor !== $this->editor ) {
                continue;
            }

            // like Variants::save(), only missing and moved variants can't be saved if their URL is used by another page,
            // missing variants are always moved but checking them again tells the static analysis that $variant is set below
            if( $moved || !$variant )
            {
                if( !$this->usedTranslationUrl( $domain, $path, $variant ) ) {
                    return false;
                }

                continue;
            }

            // trashed variants are restored by Variants::save() and renamed variants get the new name
            if( $variant->getAttribute( 'variant_deleted_at' ) !== null || $variant->name !== $this->run->pages->articleName( $row ) ) {
                return false;
            }
        }

        return true;
    }


    /**
     * Fetches which URLs of the missing or moved variants of the pages of the articles are used by other pages at once.
     *
     * The variants of the pages must be prefetched before, the found URLs replace the ones of the previous chunk.
     * The database compares the domains and paths like Variants::save(), e.g. case-insensitive with MySQL collations,
     * so the found rows are assigned to the requested URLs by Joomla\Urls::urlKey() instead of their exact values.
     *
     * @param array<int|string, PageView> $pages Pages of a previous import by article ID
     */
    protected function prefetchTranslationUrls( array $pages ): void
    {
        $this->usedTranslationUrls = [];
        $domains = [];
        $urls = [];
        $keys = [];

        foreach( $pages as $id => $page )
        {
            if( empty( $this->run->articles->translations[$id] ) || !( $article = $this->run->row( $id ) ) ) {
                continue;
            }

            $variants = $this->prefetchedVariants( $page ) ?? [];

            foreach( $this->run->urls->translationTargets( $this->run->translations( $article ), (string) $page->domain, $variants ) as $target )
            {
                if( $target['moved'] )
                {
                    $urls[$target['path']] = true;
                    $domains[$target['domain']] = true;
                    $keys[Joomla\Urls::urlKey( $target['domain'], $target['path'] )] = true;
                }
            }
        }

        if( $keys === [] ) {
            return;
        }

        $used = Database::chunked( array_map( 'strval', array_keys( $urls ) ), fn( $chunk ) => PageVariant::withTrashed()
            ->whereIn( 'path', $chunk )->whereIn( 'domain', array_map( 'strval', array_keys( $domains ) ) )->get( ['id', 'domain', 'path'] ) );

        // paths and domains are matched separately by the database, so only the requested combinations are used
        foreach( $used as $variant )
        {
            if( isset( $keys[$key = Joomla\Urls::urlKey( (string) $variant->domain, (string) $variant->path )] ) ) {
                $this->usedTranslationUrls[$key][] = (string) $variant->id;
            }
        }
    }


    /**
     * Tests if the URL of the missing or moved variant is used by another page, see prefetchTranslationUrls().
     *
     * Like Variants::save(), the variant itself doesn't use the URL, e.g. if only the case of its path changed.
     *
     * @param string $domain Domain of the translation
     * @param string $path URL path of the translation without slashes
     * @param PageView|null $variant Existing variant of the page in the language of the translation or NULL if there's none
     */
    protected function usedTranslationUrl( string $domain, string $path, ?PageView $variant ): bool
    {
        $own = $variant ? (string) $variant->variant_id : null;

        foreach( $this->usedTranslationUrls[Joomla\Urls::urlKey( $domain, $path )] ?? [] as $id )
        {
            if( $id !== $own ) {
                return true;
            }
        }

        return false;
    }
}
